<?php

namespace entrytrail\entryactivitylog\controllers;

use entrytrail\entryactivitylog\Plugin;
use entrytrail\entryactivitylog\services\Logs;
use Craft;
use craft\web\Controller;
use yii\web\Response;

/**
 * Control panel controller.
 *
 * Craft routes "entry-activity-log/logs/<action>" here automatically:
 * plugin handle / controller name without "Controller" / action name without "action".
 */
class LogsController extends Controller
{
    /**
     * Runs before every action in this controller. One place to lock the whole
     * controller down to control panel requests from users who can see the plugin.
     */
    public function beforeAction($action): bool
    {
        if (!parent::beforeAction($action)) {
            return false;
        }

        $this->requireCpRequest();
        // Craft adds this permission automatically for plugins with a CP section.
        $this->requirePermission('accessPlugin-entry-activity-log');

        return true;
    }

    /**
     * GET /admin/entry-activity-log (mapped in Plugin::registerCpRoutes()).
     */
    public function actionIndex(): Response
    {
        $logs = Plugin::getInstance()->getLogs();

        return $this->renderTemplate('entry-activity-log/_index', [
            'logs' => $logs->getRecentLogs(),
            'totalLogs' => $logs->getTotalLogs(),
            'canClear' => Craft::$app->getUser()->checkPermission(Logs::PERMISSION_CLEAR),
        ]);
    }

    /**
     * POST action=entry-activity-log/logs/clear — deletes all rows.
     */
    public function actionClear(): ?Response
    {
        // Destructive actions must be POST (so a link or image tag can't trigger them)
        // and Craft checks the CSRF token on every POST automatically.
        $this->requirePostRequest();
        $this->requirePermission(Logs::PERMISSION_CLEAR);

        $deleted = Plugin::getInstance()->getLogs()->clearLogs();

        // asSuccess() returns JSON for Ajax requests, or sets a flash message and
        // redirects back (to the form's "redirect" param) for normal form posts.
        return $this->asSuccess(Craft::t('entry-activity-log', '{count} log rows deleted.', [
            'count' => $deleted,
        ]));
    }
}
