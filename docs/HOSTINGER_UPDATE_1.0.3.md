# Global Metals CRM v1.0.3 Hostinger update

## Apply the incremental update

1. Confirm the installed version is v1.0.2 and verify administrator login. Back up the production database and both application roots. Keep the private configuration and encryption key in protected backup storage. Pause CRM traffic and scheduled jobs for the update.
2. Extract the v1.0.3 ZIP privately. Overlay its `private/` files in the actual private application directory outside every web root. Overlay `public/index.php` in the existing document root. Keep the archive and docs outside the web root. Preserve your `config.php`, encryption key, SMTP and OpenAI settings, existing scanner assets, and runtime files.
3. From Hostinger SSH, run the included migration with the site's PHP 8.3 CLI. Use the actual private directory path.

   ```sh
   php /absolute/path/to/private/bin/migrate-v1.0.3.php
   ```

   The versioned entry point uses the existing private migration runner and the updated schema. Run it in place as part of the overlay. The command extends the employee-role enum, adds nullable individual overrides, and creates the contact change-history table. It preserves existing employee roles and passwords, is safe to retry, and requires schema-alter privileges. If it fails, keep the site in maintenance while investigating.
4. Verify administrator login, then create a separate test employee with role **Data Entry Executive**. Change its temporary password through **Change password**. Test dashboard, contact search, scan, creation and editing. Verify denied menus and direct URL responses for reports, exports, integration settings, archived contacts and backups. Check **Contact change history** from the administrator account.
5. In **Employees**, open an account and choose **Use role default**, **Enable** or **Disable** for each individual permission. Test a permission change in an already signed-in session. Confirm the live OpenAI and SMTP paths using test data as needed before reopening the site and resuming cron.

## Role and audit behavior

- Data Entry Executives have dashboard, contact search/view, contact creation/editing, and card scanning by default. An administrator can turn each allowed capability off or on. Removing view permission also removes access to editing existing contacts.
- The normal **Employee** role keeps its prior defaults. An individual employee may receive contact editing without gaining archive, delete or restore authority. Reports and export overrides are available for the normal Employee role. Data Entry Executives cannot receive those privileges through overrides.
- Contact archive, delete-by-archive, restore, master administration, managing accounts, system integrations, and database backup remain administrator-only. A password-change page remains available to signed-in staff.
- **Contact change history** is administrator-only and starts recording after this upgrade. It records employee ID and name, time in IST, and prior and updated contact data, classification, business types and associations. It records card metadata and checksums without duplicating the image. Historical edits from before v1.0.3 cannot be reconstructed.

## Rollback

Before rollback, pause the CRM and take a fresh backup. If the update has received no new writes, restore the pre-upgrade v1.0.2 application files and matching database backup. Restore private config/key data from their pre-upgrade backups only if necessary. Remove the two added private files, `access.php` and `bin/migrate-v1.0.3.php`, after restoring v1.0.2. Verify administrator login and core functions before resuming traffic.

If v1.0.3 has received writes, keep the current backup and plan reconciliation first. The older application does not enforce v1.0.3 permission overrides or read its new role and change history. Reverting to an older snapshot would also discard post-upgrade contact and account changes.
