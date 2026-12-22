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

    /** Rows shown on one page of the log. */
    public const PAGE_SIZE = 7;

    /**
     * Query-string keys the filter form sends.
     * It is "logAction" because Craft reserves "action": it would run the value as a controller action.
     */
    private const FILTER_KEYS = ['search', 'logAction', 'section', 'user', 'from', 'to'];

    /**
     * GET /admin/entry-activity-log (mapped in Plugin::registerCpRoutes()).
     *
     * Filters and the page number come from the query string, e.g.
     * ?logAction=deleted&from=2026-12-01&page=2, so a filtered page can be bookmarked or shared.
     */
    public function actionIndex(): Response
    {
        $request = Craft::$app->getRequest();
        $logs = Plugin::getInstance()->getLogs();

        $filters = [];
        foreach (self::FILTER_KEYS as $key) {
            // Anything that isn't a plain string (e.g. ?user[]=1) is treated as empty.
            $value = $request->getQueryParam($key);
            $filters[$key] = is_string($value) ? trim($value) : '';
        }

        $total = $logs->getLogCount($filters);
        $totalPages = max(1, (int)ceil($total / self::PAGE_SIZE));
        // Keep the page inside 1..$totalPages, so ?page=999 shows the last page.
        $page = min(max(1, (int)$request->getQueryParam('page', 1)), $totalPages);
        $offset = ($page - 1) * self::PAGE_SIZE;

        $sectionOptions = [];
        foreach ($logs->getLoggedSectionHandles() as $handle) {
            // Show the section's name when it still exists, otherwise its old handle.
            $sectionOptions[$handle] = Craft::$app->getSections()->getSectionByHandle($handle)?->name ?? $handle;
        }

        return $this->renderTemplate('entry-activity-log/_index', [
            'logs' => $logs->getLogs($filters, $offset, self::PAGE_SIZE),
            'filters' => $filters,
            // Only the filters in use, so page links stay short.
            'activeFilters' => array_filter($filters, fn($value) => $value !== ''),
            'total' => $total,
            'totalLogs' => $logs->getTotalLogs(),
            'page' => $page,
            'totalPages' => $totalPages,
            'offset' => $offset,
            'actionOptions' => Logs::ACTIONS,
            'sectionOptions' => $sectionOptions,
            'userOptions' => $logs->getLoggedUsers(),
            'userSystem' => Logs::USER_SYSTEM,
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
