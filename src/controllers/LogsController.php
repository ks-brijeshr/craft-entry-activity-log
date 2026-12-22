<?php

namespace entrytrail\entryactivitylog\controllers;

use entrytrail\entryactivitylog\Plugin;
use entrytrail\entryactivitylog\services\Logs;
use Craft;
use craft\web\Controller;
use craft\web\Response as CraftResponse;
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
        $filters = $this->getFilters();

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
            // Only admins can clear and export the log.
            'isAdmin' => Craft::$app->getUser()->getIsAdmin(),
        ]);
    }

    /**
     * GET /admin/entry-activity-log/export (mapped in Plugin::registerCpRoutes()).
     *
     * Downloads every row that matches the filters (not just one page) as a CSV file.
     * Takes the same query string as actionIndex(). Admins only.
     */
    public function actionExport(): Response
    {
        // false = still allowed where allowAdminChanges is off (usual on production).
        $this->requireAdmin(false);

        // The dates below are in this timezone, so name it in the column heading.
        $dateHeading = Craft::t('entry-activity-log', 'Date & time') . ' (' . Craft::$app->getTimeZone() . ')';

        $rows = [];
        foreach (Plugin::getInstance()->getLogs()->getLogs($this->getFilters(), 0, null) as $log) {
            $rows[] = [
                $dateHeading => $log['dateCreated']->format('Y-m-d H:i:s'),
                Craft::t('entry-activity-log', 'Action') => $log['action'],
                Craft::t('app', 'Entry') => $log['entryTitle'],
                Craft::t('entry-activity-log', 'Entry ID') => $log['entryId'] ?? '',
                Craft::t('app', 'Section') => $log['sectionHandle'],
                Craft::t('app', 'Email') => $log['email'] ?? Craft::t('entry-activity-log', 'System / console'),
            ];
        }

        // Craft's CSV formatter uses the array keys as the heading row. It also makes the file
        // open correctly in Excel and stops titles like "=1+1" from running as formulas.
        $this->response->format = CraftResponse::FORMAT_CSV;
        $this->response->data = $rows;
        $this->response->setDownloadHeaders('entry-activity-log-' . date('Y-m-d-His') . '.csv');

        return $this->response;
    }

    /**
     * POST action=entry-activity-log/logs/clear — deletes all rows. Admins only.
     */
    public function actionClear(): ?Response
    {
        // Destructive actions must be POST (so a link or image tag can't trigger them)
        // and Craft checks the CSRF token on every POST automatically.
        $this->requirePostRequest();
        // false = still allowed where allowAdminChanges is off (usual on production),
        // because clearing the log doesn't change any site configuration.
        $this->requireAdmin(false);

        $deleted = Plugin::getInstance()->getLogs()->clearLogs();

        // asSuccess() returns JSON for Ajax requests, or sets a flash message and
        // redirects back (to the form's "redirect" param) for normal form posts.
        return $this->asSuccess(Craft::t('entry-activity-log', '{count} log rows deleted.', [
            'count' => $deleted,
        ]));
    }

    /**
     * Reads the filters from the query string. Unused filters are empty strings.
     */
    private function getFilters(): array
    {
        $filters = [];
        foreach (self::FILTER_KEYS as $key) {
            // Anything that isn't a plain string (e.g. ?user[]=1) is treated as empty.
            $value = Craft::$app->getRequest()->getQueryParam($key);
            $filters[$key] = is_string($value) ? trim($value) : '';
        }

        return $filters;
    }
}
