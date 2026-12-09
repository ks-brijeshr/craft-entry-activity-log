<?php

namespace entrytrail\entryactivitylog\db;

/**
 * Table names used by the plugin, in one place.
 *
 * {{% }} is Yii's table-name syntax: the % is replaced with the project's
 * table prefix (if it has one), so the plugin works on any install.
 * Prefixing with the plugin name avoids clashing with Craft's or another plugin's tables.
 */
abstract class Table
{
    public const LOGS = '{{%entryactivitylog_logs}}';
}
