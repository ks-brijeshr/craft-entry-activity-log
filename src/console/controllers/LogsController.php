<?php

namespace entrytrail\entryactivitylog\console\controllers;

use entrytrail\entryactivitylog\Plugin;
use craft\console\Controller;
use yii\console\ExitCode;

/**
 * Console commands for the log.
 *
 * Craft picks up console controllers from src/console/controllers/ automatically
 * for plugins, so this becomes: php craft entry-activity-log/logs/<action>
 */
class LogsController extends Controller
{
    /** Overrides the retentionDays setting for one run, e.g. --days=30 */
    public ?int $days = null;

    /** Tells Yii which public properties can be passed as --options to which action. */
    public function options($actionID): array
    {
        $options = parent::options($actionID);
        if ($actionID === 'prune') {
            $options[] = 'days';
        }
        return $options;
    }

    /**
     * Deletes log rows older than the retention period.
     *
     * php craft entry-activity-log/logs/prune
     * php craft entry-activity-log/logs/prune --days=30
     */
    public function actionPrune(): int
    {
        $plugin = Plugin::getInstance();
        $days = $this->days ?? $plugin->getSettings()->retentionDays;

        if ($days <= 0) {
            $this->stdout("Retention is 0 (keep forever); nothing to prune.\n");
            return ExitCode::OK;
        }

        $deleted = $plugin->getLogs()->pruneLogs($days);
        $this->stdout("Deleted $deleted log rows older than $days days.\n");

        // Exit codes let cron jobs and CI scripts tell success from failure.
        return ExitCode::OK;
    }
}
