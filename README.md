# Global Metals CRM

A mobile-first PHP and MySQL CRM for the Global Metals conference and trading team. Intended address is `https://crm.globemet.com`. The application uses Asia/Kolkata for dates and times. The card reader runs locally in the signed-in user's browser with bundled Tesseract.js and English language data.

## Start here

1. Read [Hostinger deployment](docs/HOSTINGER.md) to set up a dedicated subdomain and database.
2. Run the installation wizard to create the catalogue and first administrator.
3. Use the [administrator guide](docs/ADMIN.md) to create employee accounts.
4. Share the [employee guide](docs/EMPLOYEE.md) with your team.
5. Review [backup and restoration](docs/BACKUP.md) and the [verification record](docs/TESTING.md).

`public/` contains the web entry point and browser assets. `private/` contains backend modules, the schema and seed catalogue. Keep private files and runtime configuration outside every public document root. `tests/` contains local verification scripts. See [module checklist](docs/DEVELOPMENT_CHECKLIST.md) and [implementation plan](docs/IMPLEMENTATION.md) for architecture and access decisions.
