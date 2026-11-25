# Global Metals CRM v1.0.3

- Adds the predefined Data Entry Executive role with dashboard, card scanning, and contact view, create, and edit permissions by default.
- Adds individual permission overrides and allows an administrator to grant contact editing to an ordinary employee. Contact delete-by-archive and restoration remain administrator-only.
- Hides restricted navigation and enforces access checks on the server, including all bulk-export sources and direct contact edit and scan requests.
- Adds administrator-only contact change history with employee name, timestamp, and before-and-after values.
- Requires an additive schema migration from v1.0.2. The incremental ZIP excludes private configuration, secrets, runtime files and production data.
