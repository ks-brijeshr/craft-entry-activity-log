<?php

namespace entrytrail\entryactivitylog\records;

use entrytrail\entryactivitylog\db\Table;
use craft\db\ActiveRecord;

/**
 * One row of the log table, as an object.
 *
 * Extending craft\db\ActiveRecord (not Yii's) means Craft fills in
 * dateCreated, dateUpdated and uid for us when a row is saved.
 *
 * @property int $id
 * @property int|null $entryId
 * @property int|null $siteId
 * @property int|null $userId
 * @property string $action
 * @property string|null $entryTitle
 * @property string|null $sectionHandle
 * @property string $dateCreated
 * @property string $dateUpdated
 * @property string $uid
 */
class LogRecord extends ActiveRecord
{
    public static function tableName(): string
    {
        return Table::LOGS;
    }
}
