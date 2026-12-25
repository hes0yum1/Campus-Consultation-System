CAMPUS CONSULTATION SYSTEM - FRS COMPLETION PATCH

This package contains the complete project with these FRS completion updates:
- FR-15: checks active appointments for the selected instructor in overlapping different consultation slots. Multiple students may still book the same slot up to its capacity. Booking checks are serialized per instructor.
- BR-06 / FR-19 / FR-20: instructor approval and decline actions are permitted only while administrator approval setting is enabled.
- FR-32: stores the date/time when a pending appointment is cancelled.
- FR-33: records the initial Waiting queue status and every subsequent queue status transition in consultation_queue_status_history.
- FR-34: shows an overlap-conflict review indicator in Admin > Appointments.
- FR-36: exports consultation availability schedules for the selected date range.
- FR-37: exports appointment and queue counts for the selected date range.
- BR-09: prevents an outcome note from being saved unless the queue status is Completed.

IMPORTANT INSTALLATION
1. Back up your current campus_consultation_db database in phpMyAdmin (Export).
2. Back up your current C:\xampp\htdocs\campus_consultation folder.
3. Extract this ZIP and copy the contents of the included project folder into your existing project folder, replacing matching files.
4. In phpMyAdmin, select campus_consultation_db, open the SQL tab, and run database/frs_completion_migration.sql ONCE.
5. Do not re-import the full database dump; the migration only adds the missing column and history table and preserves existing records.
6. Test a new booking, instructor approve/decline with the setting both ON and OFF, queue status changes, student cancellation, Admin conflict review, and each report export.

NOTES
- Existing cancelled appointments are left with cancelled_at = NULL because their exact cancellation time cannot be reconstructed from the old database. New cancellations will be timestamped.
- Existing queue records are not given fabricated status-history entries. The new history table records transitions made after this migration is installed.
- PHP syntax was checked. Full browser/database functional testing still needs to be performed in your local XAMPP environment.
