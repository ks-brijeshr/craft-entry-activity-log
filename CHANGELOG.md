# Release Notes for Entry Activity Log

## 1.2.0 - 2026-12-22

### Added
- Admins can export the filtered log rows to a CSV file.

### Changed
- Only admins can now clear the log.

### Removed
- Removed the "Clear the activity log" user permission.

## 1.1.0 - 2026-12-22

### Added
- Filter the log by action, section, user and date range.
- Search the log by entry title, with a button to clear the search.
- Page through all log rows, 7 per page. Previously only the newest 100 rows were shown.

### Changed
- The log now shows the date and the time, including seconds.
- The log now shows the user's email instead of their username.


## 1.0.0 - 2026-12-08

### Added
- Initial release.
- Logs entry creates, updates and deletes to the `entryactivitylog_logs` table.
- Control panel section listing the newest 100 log rows.
- "Clear the activity log" user permission and a Clear log button.
- Settings: enable logging, log deletions, retention days (overridable from `config/entry-activity-log.php`).
- `php craft entry-activity-log/logs/prune` console command.
