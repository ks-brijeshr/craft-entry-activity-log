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
use DateTime;
use DateTimeZone;
use Throwable;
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
    public const ACTIONS = [self::ACTION_CREATED, self::ACTION_UPDATED, self::ACTION_DELETED];

    /** "User" filter value for rows with no user (console commands, queue jobs, deleted users). */
    public const USER_SYSTEM = 'system';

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
        } catch (Throwable $e) {
            $transaction->rollBack();
            $error = $e->getMessage();
        }

        Craft::error("Could not save activity log row: $error", __METHOD__);
        return false;
    }

    /**
     * One page of log rows, newest first, with the user's email joined in.
     *
     * Uses Craft's Query builder (plain arrays, not records) because a
     * read-only list page doesn't need full objects.
     *
     * @param array $filters See applyFilters() for the keys.
     */
    public function getLogs(array $filters = [], int $offset = 0, int $limit = 7): array
    {
        $query = (new Query())
            ->select([
                'logs.id',
                'logs.entryId',
                'logs.action',
                'logs.entryTitle',
                'logs.sectionHandle',
                'logs.dateCreated',
                'users.email',
            ])
            ->from(['logs' => Table::LOGS])
            ->leftJoin(['users' => CraftTable::USERS], '[[users.id]] = [[logs.userId]]')
            ->orderBy(['logs.dateCreated' => SORT_DESC, 'logs.id' => SORT_DESC])
            ->offset($offset)
            ->limit($limit);

        $rows = $this->applyFilters($query, $filters)->all();

        // The database returns dates as plain UTC strings. Twig would treat a plain
        // string as local time, so convert to DateTime objects (DateTimeHelper reads
        // them as UTC) and the |datetime filter then shows the viewer's timezone.
        return array_map(function(array $row) {
            $row['dateCreated'] = DateTimeHelper::toDateTime($row['dateCreated']);
            return $row;
        }, $rows);
    }

    /**
     * How many rows match the filters (all rows when there are none). Used for paging.
     */
    public function getLogCount(array $filters = []): int
    {
        $query = (new Query())->from(['logs' => Table::LOGS]);

        return (int)$this->applyFilters($query, $filters)->count('[[logs.id]]');
    }

    /**
     * Section handles that appear in the log, for the filter dropdown.
     * Read from the log itself (not from Craft's sections) so rows of a
     * deleted or renamed section can still be filtered.
     *
     * @return string[]
     */
    public function getLoggedSectionHandles(): array
    {
        return (new Query())
            ->select(['sectionHandle'])
            ->distinct()
            ->from(Table::LOGS)
            ->where(['not', ['sectionHandle' => null]])
            ->orderBy(['sectionHandle' => SORT_ASC])
            ->column();
    }

    /**
     * Users that appear in the log, for the filter dropdown: [id => email].
     */
    public function getLoggedUsers(): array
    {
        return (new Query())
            ->select(['users.email', 'users.id'])
            ->distinct()
            ->from(['logs' => Table::LOGS])
            ->innerJoin(['users' => CraftTable::USERS], '[[users.id]] = [[logs.userId]]')
            ->orderBy(['users.email' => SORT_ASC])
            ->indexBy('id')
            ->column();
    }

    /**
     * Adds a WHERE condition for each filter that has a value. Empty or invalid
     * values are ignored, so a bad URL shows unfiltered rows instead of an error.
     *
     * Keys: logAction, section, user (a user ID, or USER_SYSTEM for rows with no user),
     * from / to (Y-m-d days in the system timezone, both inclusive), search (title text).
     */
    private function applyFilters(Query $query, array $filters): Query
    {
        $action = $filters['logAction'] ?? '';
        if (in_array($action, self::ACTIONS, true)) {
            $query->andWhere(['logs.action' => $action]);
        }

        if (!empty($filters['section'])) {
            $query->andWhere(['logs.sectionHandle' => $filters['section']]);
        }

        $user = $filters['user'] ?? '';
        if ($user === self::USER_SYSTEM) {
            $query->andWhere(['logs.userId' => null]);
        } elseif (ctype_digit((string)$user)) {
            $query->andWhere(['logs.userId' => (int)$user]);
        }

        // Dates are stored in UTC; prepareDateForDb() converts our local midnight to UTC.
        if ($from = $this->parseDay($filters['from'] ?? '')) {
            $query->andWhere(['>=', 'logs.dateCreated', Db::prepareDateForDb($from)]);
        }
        if ($to = $this->parseDay($filters['to'] ?? '')) {
            // "To" includes that whole day, so compare against the next midnight.
            $query->andWhere(['<', 'logs.dateCreated', Db::prepareDateForDb($to->modify('+1 day'))]);
        }

        if (!empty($filters['search'])) {
            // Yii's "like" escapes % and _ in the value and adds the wildcards itself.
            $query->andWhere(['like', 'logs.entryTitle', $filters['search']]);
        }

        return $query;
    }

    /**
     * Turns a "Y-m-d" string (what <input type="date"> sends) into midnight of that
     * day in the system timezone. Returns null for anything else, e.g. "2026-13-45".
     */
    private function parseDay(string $value): ?DateTime
    {
        $date = DateTime::createFromFormat('!Y-m-d', $value, new DateTimeZone(Craft::$app->getTimeZone()));

        return $date && $date->format('Y-m-d') === $value ? $date : null;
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
