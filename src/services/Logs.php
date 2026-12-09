<?php

namespace entrytrail\entryactivitylog\services;

use entrytrail\entryactivitylog\db\Table;
use entrytrail\entryactivitylog\records\LogRecord;
use Craft;
use craft\db\Query;
use craft\db\Table as CraftTable;
use craft\elements\Entry;
use craft\helpers\DateTimeHelper;
use craft\helpers\Db;
use yii\base\Component;

/**
 * Logs service: all reading and writing of the log table goes through here.
 *
 * Keeping database code in a service (not in Plugin.php, controllers or templates)
 * means the event handler, the CP controller and the console command all share
 * one tested piece of logic. Reach it with Plugin::getInstance()->logs.
 */
class Logs extends Component
{
    public const ACTION_CREATED = 'created';
    public const ACTION_UPDATED = 'updated';
    public const ACTION_DELETED = 'deleted';

    /** Permission name registered in Plugin::registerPermissions(). */
    public const PERMISSION_CLEAR = 'entryActivityLog-clearLogs';

    /**
     * Writes one log row for the given entry.
     */
    public function logEntryAction(Entry $entry, string $action): bool
    {
        // Craft calls our event handlers INSIDE its own save/delete transaction, so an
        // exception here would roll back (or silently fail) the user's entry save.
        // A nested transaction (a database savepoint) lets us undo only our insert if
        // it fails, and the try/catch records the problem in storage/logs instead.
        $transaction = Craft::$app->getDb()->beginTransaction();
        try {
            $record = new LogRecord();
            // On a permanent ("hard") delete the elements row is already gone, so the
            // foreign key would reject this ID. Keep the row, just without the link.
            $record->entryId = $entry->hardDelete ? null : $entry->id;
            $record->siteId = $entry->siteId;
            // The logged-in user, or null for console commands, queue jobs and guests.
            $record->userId = Craft::$app->getUser()->getId();
            $record->action = $action;
            $record->entryTitle = $entry->title;
            $record->sectionHandle = $entry->getSection()?->handle;

            if ($record->save()) {
                $transaction->commit();
                return true;
            }
            $error = implode(', ', $record->getFirstErrors());
            $transaction->rollBack();
        } catch (\Throwable $e) {
            $transaction->rollBack();
            $error = $e->getMessage();
        }

        Craft::error("Could not save activity log row: $error", __METHOD__);
        return false;
    }

    /**
     * Newest log rows first, with the username joined in.
     *
     * Uses Craft's Query builder (plain arrays, not records) because a
     * read-only list page doesn't need full objects.
     */
    public function getRecentLogs(int $limit = 100): array
    {
        $rows = (new Query())
            ->select([
                'logs.id',
                'logs.entryId',
                'logs.action',
                'logs.entryTitle',
                'logs.sectionHandle',
                'logs.dateCreated',
                'users.username',
            ])
            ->from(['logs' => Table::LOGS])
            ->leftJoin(['users' => CraftTable::USERS], '[[users.id]] = [[logs.userId]]')
            ->orderBy(['logs.dateCreated' => SORT_DESC, 'logs.id' => SORT_DESC])
            ->limit($limit)
            ->all();

        // The database returns dates as plain UTC strings. Twig would treat a plain
        // string as local time, so convert to DateTime objects (DateTimeHelper reads
        // them as UTC) and the |datetime filter then shows the viewer's timezone.
        return array_map(function(array $row) {
            $row['dateCreated'] = DateTimeHelper::toDateTime($row['dateCreated']);
            return $row;
        }, $rows);
    }

    public function getTotalLogs(): int
    {
        return (int)(new Query())->from(Table::LOGS)->count();
    }

    /**
     * Deletes every log row. Returns how many were deleted.
     */
    public function clearLogs(): int
    {
        return Db::delete(Table::LOGS);
    }

    /**
     * Deletes rows older than $days days. Returns how many were deleted.
     */
    public function pruneLogs(int $days): int
    {
        if ($days <= 0) {
            return 0;
        }

        $cutoff = DateTimeHelper::currentUTCDateTime()->modify("-$days days");

        // Craft stores dates in UTC; Db::prepareDateForDb() formats the value for the database.
        return Db::delete(Table::LOGS, ['<', 'dateCreated', Db::prepareDateForDb($cutoff)]);
    }
}
