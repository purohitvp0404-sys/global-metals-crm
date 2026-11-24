# Backup and restore

## Download a backup

1. Sign in as an administrator over HTTPS, go to **Reports**, and select **Download SQL backup**.
2. Store the download in encrypted, access-controlled storage. It contains confidential contacts, original visiting-card images and account password hashes. The application sends the download directly after creating a consistent InnoDB snapshot in a private temporary stream.
3. Preserve the matching application release and the private configuration separately. The dump contains data rows. The versioned `private/schema.sql` defines the tables. Temporary sessions and login rate-limit counters are excluded.
4. For large databases, use a compatible hosting backup or `mysqldump --single-transaction --hex-blob --no-tablespaces` with the account's private connection settings. Set up ongoing backups according to your retention policy.

## Restore into an empty database

1. Create a fresh private database and user. Keep the original database intact during verification.
2. Import the corresponding release's `private/schema.sql`, then import the downloaded backup. On the command line use `mysql -h HOST -u USER -p DATABASE < schema.sql` and repeat for the downloaded SQL. In hPanel, use phpMyAdmin if the download fits its import limits. Use a MySQL client with sufficient packet size for large images and hex literals.
3. Point an isolated copy of the application at the new database using its private configuration with the new connection settings. Preserve the primary configuration before changing it. Verify account sign-in, reports, contacts, original images, follow-ups and audit records.
4. After verification and during an authorized maintenance window, repoint the live private configuration. Clear only the application's session files to force reauthentication. Check restored accounts for changes since the snapshot, including recent password resets or deactivations. Keep the old database available for rollback.

For this release, import both `private/schema.sql` and `private/schema-modules.sql` before importing a CRM SQL backup. Import into empty tables because the data download supplies IDs explicitly. For an older release backup, restore using its matching schema first, then run the new migration. The current backup includes meeting data, interactions and revisions, communication records, attachments, encrypted mailbox credentials and integration settings. Preserve `encryption.key` or the equivalent private environment secret separately. Browser subscriptions are deliberately excluded. Re-enroll devices after a restore. Preserve `push-config.php` separately if you need the same VAPID identity.
