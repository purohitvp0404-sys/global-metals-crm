# Roll back v1.0.2 on Hostinger

1. Put the CRM in maintenance and pause its cron job. Take a current backup of the files and database before attempting rollback.
2. Check whether v1.0.2 has received writes. If it has, preserve the current backup and reconcile those changes before restoring the v1.0.1 database. Restoring a pre-update database discards later contacts, notes, meetings, messages and other writes. v1.0.1 cannot represent the new role combinations, types and lifecycle state.
3. For a rollback before any v1.0.2 writes, restore the pre-update private and public application files and the matching database snapshot, together. Remove the added `private/bin/migrate-v1.0.2.php` entry point. Preserve the original private config and encryption keys. Use the v1.0.1 backup format and schema when restoring a database backup.
4. Verify administrator login, contact search, scanning, email account settings and the dashboard. Re-enable cron and reopen the site once verification passes.
