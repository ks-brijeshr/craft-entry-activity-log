# Entry Activity Log for Craft CMS

Keeps a log of who created, updated or deleted entries, with a control panel page to browse it.

Built as a learning exercise (ticket KD-7910). It touches every core plugin feature:
settings, events, an install migration with a custom table, a service, a CP section,
a CP controller, a user permission and a console command.

## Requirements

- Craft CMS 4.0.0 or later (tested on 4.17.8)
- PHP 8.0.2 or later

## Installation

From your Craft project's folder:

```bash
composer require entrytrail/craft-entry-activity-log
php craft plugin/install entry-activity-log
```

Or install it from **Settings → Plugins** in the control panel.

### Local development install

Put the plugin next to your project (for example `~/dev/entry-activity-log`), then add this to the
project's `composer.json`:

```json
{
  "minimum-stability": "dev",
  "prefer-stable": true,
  "repositories": [
    { "type": "path", "url": "../entry-activity-log" }
  ]
}
```

Then run `composer require entrytrail/craft-entry-activity-log` and `php craft plugin/install entry-activity-log`.

## Usage

- Save, create or delete an entry, then open **Entry Activity Log** in the control panel's main nav.
- Settings live at **Settings → Plugins → Entry Activity Log**.
- Users who aren't admins need the **Access Entry Activity Log** permission to see the page,
  and **Clear the activity log** to see the Clear log button.

### Config file

Copy this to `config/entry-activity-log.php` in your project to lock settings per environment:

```php
<?php
return [
    '*' => [
        'enabled' => true,
        'logDeletes' => true,
        'retentionDays' => 90,
    ],
    'dev' => [
        'retentionDays' => 7,
    ],
];
```

### Console

```bash
php craft entry-activity-log/logs/prune            # uses the retentionDays setting
php craft entry-activity-log/logs/prune --days=30  # one-off override
```

## Uninstalling

Uninstalling drops the `entryactivitylog_logs` table and all logged rows.
