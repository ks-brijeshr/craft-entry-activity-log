# Release Notes for Entry Activity Log

## 1.0.0 - 2026-12-08

### Added
- Initial release.
- Logs entry creates, updates and deletes to the `entryactivitylog_logs` table.
- Control panel section listing the newest 100 log rows.
- "Clear the activity log" user permission and a Clear log button.
- Settings: enable logging, log deletions, retention days (overridable from `config/entry-activity-log.php`).
- `php craft entry-activity-log/logs/prune` console command.
