# Global Metals CRM v1.0.3 verification

25 November 2026

| Area | Verification |
|---|---|
| Separate employee account | The Data Entry Executive completed the temporary-password flow, opened the dashboard, searched, scanned and added a contact, and edited saved business types and products. |
| Denied access | HTTP tests checked navigation, hidden export and delete controls, direct report/export/backup/settings/integrations/employee routes, archive and restore, and crafted writes. Meeting, email and related non-data-entry routes were also denied. Direct photo extraction honored the scanner permission. |
| Individual grants | A normal employee gained contact editing and later lost it in the same signed-in session. An administrator disabled the restricted role's capabilities and restored defaults. Those changes applied to the next request. Attempted reports and export overrides could not grant either capability to the restricted role. |
| Audit history | An administrator verified the employee name, IST timestamp, creation, edit, original and updated contact fields, and changed product/business types. Data-entry access to audit history was denied. |
| Browser regression | The PHP 8.3 test site passed the existing Chromium and WebKit mobile/layout and card scanner suites. A separate data-entry account also passed the restricted iPhone navigation and device OCR checks. |
| Database regression | MySQL 8.4 and MariaDB 11.8 passed installer, auth, contacts, role controls, archive, CRM workflow and backup/restore tests. The v1.0.3 migration ran twice on populated v1.0.2 fixtures without changing the checked existing data, password hashes, OpenAI options, mailbox settings, configuration or encryption key. |
| Integrations | HTTP consent and permission gates and mocked OpenAI/SMTP passed locally. No production OpenAI or SMTP credentials were used. Physical devices and live Hostinger acceptance were outside this release validation. |

The initial browser run encountered the shared-IP login throttle after the HTTP fixture suite. The final run cleared only the disposable fixture's login counters between suites. The application throttle remains enabled and is covered by the HTTP tests. The CLI migration was verified independently of the web UI.
