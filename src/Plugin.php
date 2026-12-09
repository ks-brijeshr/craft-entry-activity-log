<?php

namespace entrytrail\entryactivitylog;

use entrytrail\entryactivitylog\models\Settings;
use entrytrail\entryactivitylog\services\Logs;
use Craft;
use craft\base\Element;
use craft\base\Model;
use craft\base\Plugin as BasePlugin;
use craft\elements\Entry;
use craft\events\ModelEvent;
use craft\events\RegisterUrlRulesEvent;
use craft\events\RegisterUserPermissionsEvent;
use craft\helpers\ElementHelper;
use craft\services\UserPermissions;
use craft\web\UrlManager;
use yii\base\Event;

/**
 * Entry Activity Log plugin.
 *
 * Craft creates ONE instance of this class at the start of every request
 * (web and console) and calls init(). Everything the plugin does is wired up here.
 *
 * The @property line tells your IDE that $this->logs is a Logs service,
 * so you get autocompletion. It has no effect at runtime.
 *
 * @property-read Logs $logs
 * @method Settings getSettings()
 */
class Plugin extends BasePlugin
{
    /**
     * Version of the plugin's DATABASE schema (not the plugin version).
     * Bump it whenever you add a new migration, so Craft knows to look
     * for and run pending migrations when someone updates the plugin.
     */
    public string $schemaVersion = '1.0.0';

    /** Adds Settings -> Plugins -> Entry Activity Log (uses settingsHtml() below). */
    public bool $hasCpSettings = true;

    /** Adds an "Entry Activity Log" item to the control panel's main navigation. */
    public bool $hasCpSection = true;

    /**
     * Registers the plugin's services (Yii "components").
     * Declaring them here (instead of in init()) lets a project change a
     * component's class or properties from config/app.php if it needs to.
     */
    public static function config(): array
    {
        return [
            'components' => [
                // Available as Plugin::getInstance()->logs anywhere in Craft.
                'logs' => Logs::class,
            ],
        ];
    }

    public function init(): void
    {
        // Always call the parent first. (Craft already registered our alias,
        // controller namespace, template folder and components when it
        // constructed the plugin; this runs the base class's own setup.)
        parent::init();

        // Event handlers are attached right away (not inside onInit()),
        // because some events can fire before Craft finishes initializing.
        $this->registerEntryEvents();
        $this->registerCpRoutes();
        $this->registerPermissions();
    }

    /**
     * Typed getter for the service, so IDEs know the return type.
     * Same object as $this->logs.
     */
    public function getLogs(): Logs
    {
        return $this->get('logs');
    }

    /**
     * Tells Craft which class holds this plugin's settings and their defaults.
     * Craft fills it with the saved values (from project config) and any
     * overrides in config/entry-activity-log.php.
     */
    protected function createSettingsModel(): ?Model
    {
        return new Settings();
    }

    /**
     * HTML for the plugin's settings page. Craft wraps it in its own
     * layout and adds the Save button and form handling for us.
     */
    protected function settingsHtml(): ?string
    {
        // Values set in config/entry-activity-log.php win over the settings page,
        // so the template uses this list to warn which fields are locked.
        $fileConfig = Craft::$app->getConfig()->getConfigFromFile($this->handle);

        return Craft::$app->getView()->renderTemplate('entry-activity-log/_settings', [
            'settings' => $this->getSettings(),
            'overrides' => is_array($fileConfig) ? array_keys($fileConfig) : [],
        ]);
    }

    /**
     * Listens to entry saves and deletes and writes a log row for each.
     */
    private function registerEntryEvents(): void
    {
        // Class-level event: runs after ANY entry is saved, anywhere in Craft
        // (control panel, front-end forms, console, GraphQL, other plugins).
        Event::on(
            Entry::class,
            Element::EVENT_AFTER_SAVE,
            function(ModelEvent $event) {
                /** @var Entry $entry */
                $entry = $event->sender;

                // Skip saves we don't want to log:
                // - drafts/revisions: editing creates many of these; only the real ("canonical") entry matters
                // - propagating: the same save repeats once per extra site; log it once
                // - resaving: bulk re-saves (e.g. after a section setting change) aren't user activity
                if (
                    ElementHelper::isDraftOrRevision($entry) ||
                    $entry->propagating ||
                    $entry->resaving
                ) {
                    return;
                }

                // Read the setting at the moment of the event, so changes apply immediately.
                if (!$this->getSettings()->enabled) {
                    return;
                }

                // firstSave is true the first time an entry is saved as a real (non-draft) entry.
                $action = $entry->firstSave ? Logs::ACTION_CREATED : Logs::ACTION_UPDATED;
                $this->getLogs()->logEntryAction($entry, $action);
            }
        );

        Event::on(
            Entry::class,
            Element::EVENT_AFTER_DELETE,
            function(Event $event) {
                /** @var Entry $entry */
                $entry = $event->sender;

                // trashed = it was already soft-deleted (and logged then); this is
                // the "Delete permanently" from the trash, so don't log it twice.
                if (ElementHelper::isDraftOrRevision($entry) || $entry->trashed) {
                    return;
                }

                $settings = $this->getSettings();
                if (!$settings->enabled || !$settings->logDeletes) {
                    return;
                }

                $this->getLogs()->logEntryAction($entry, Logs::ACTION_DELETED);
            }
        );
    }

    /**
     * Control panel URL rules. Without this, /admin/entry-activity-log would
     * render templates/index.twig directly with no data. With it, the URL runs
     * LogsController::actionIndex(), which loads the logs and renders _index.twig.
     */
    private function registerCpRoutes(): void
    {
        Event::on(
            UrlManager::class,
            UrlManager::EVENT_REGISTER_CP_URL_RULES,
            function(RegisterUrlRulesEvent $event) {
                // key = URL path after /admin/, value = plugin-handle/controller/action
                $event->rules['entry-activity-log'] = 'entry-activity-log/logs/index';
            }
        );
    }

    /**
     * Adds a "Clear the activity log" checkbox under Settings -> Users -> (group/user) -> Permissions.
     * Requires Craft Pro (user groups/permissions are a Pro feature).
     */
    private function registerPermissions(): void
    {
        Event::on(
            UserPermissions::class,
            UserPermissions::EVENT_REGISTER_PERMISSIONS,
            function(RegisterUserPermissionsEvent $event) {
                $event->permissions[] = [
                    'heading' => Craft::t('entry-activity-log', 'Entry Activity Log'),
                    'permissions' => [
                        Logs::PERMISSION_CLEAR => [
                            'label' => Craft::t('entry-activity-log', 'Clear the activity log'),
                        ],
                    ],
                ];
            }
        );
    }
}
