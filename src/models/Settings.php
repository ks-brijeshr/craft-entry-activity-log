<?php

namespace entrytrail\entryactivitylog\models;

use craft\base\Model;

/**
 * The plugin's settings.
 *
 * Each public property is one setting; its value here is the default.
 * Craft saves the values to project config (plugins.entry-activity-log.settings),
 * so they travel with the rest of the site's config between environments.
 */
class Settings extends Model
{
    /** Master switch: when false, nothing is logged. */
    public bool $enabled = true;

    /** Whether deleting an entry also writes a log row. */
    public bool $logDeletes = true;

    /** `craft entry-activity-log/logs/prune` deletes rows older than this many days. 0 = keep forever. */
    public int $retentionDays = 90;

    /**
     * Validation rules. Craft runs them when the settings form is saved
     * and shows the errors next to the fields if they fail.
     */
    protected function defineRules(): array
    {
        return [
            [['enabled', 'logDeletes'], 'boolean'],
            [['retentionDays'], 'integer', 'min' => 0],
            [['retentionDays'], 'required'],
        ];
    }
}
