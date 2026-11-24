# Administrator guide

- Open **Employees** to create an individual account. Assign the employee role unless the person is responsible for administration. Share a unique temporary password through an approved secure channel. The employee must replace it on first sign-in.
- Reset a password by editing the employee and entering a new temporary password. Resetting, changing role or deactivating invalidates old sessions on their next request. Deactivate former employees to retain historical attribution. Use **Settings** to change your own password. For recovery when every administrator is locked out, use the documented private database recovery procedure below.
- Use **Metal and Grade Master** to add or edit metals and grades. Deactivation prevents new selections while keeping historical associations visible.
- Use **Reports** to inspect breakdowns, navigate to matching contacts, download CSVs, review audit activity and download an SQL backup. Reports and the dashboard count each distinct contact once per metal or grade. Both classifications appear on the buyers and suppliers lists.
- Administrators may edit all pending follow-ups and reassign work from a deactivated employee.

## Last administrator recovery

From a trusted workstation, generate a password hash using PHP's `password_hash` with `PASSWORD_DEFAULT`. Read the new password from a protected input and avoid including it in a command line, shell history or logs. In the site's dedicated database, update only the confirmed administrator's `password_hash` with that hash, set `must_change=1`, and increment `session_version`. Use a parameterized private script or hPanel's database console. Sign in and change the temporary password under **Settings**. Record the manual recovery in your internal records.

The **Product master** manages metals, categories and grades. A grade can move between categories under its current metal while preserving its ID. Deactivation blocks new associations while retaining historical records. **Integrations** manages the approved company introduction, mail approval mode and optional OpenAI configuration. Management approval requires a different administrator, including for test emails. Ordinary employees cannot approve another sender's email, read private meetings they are not invited to, change integrations, or download database backups.
