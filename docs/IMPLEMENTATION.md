# Implementation plan

1. Define the relational schema and seed the metals catalogue.
2. Implement one-time setup, session authentication, authorization and auditing.
3. Build contacts, card capture, duplicate review, conference links and product interests.
4. Add opportunities, follow-up workflow, dashboard, reports and administrative tools.
5. Verify locally with an isolated database, review security and package for Hostinger.

`public/` is the document root. `private/` holds application modules, schema, configuration and runtime data. `docs/` holds operator guides. `tests/` holds local checks. Each employee can browse the shared business directory. Follow-up changes are restricted to the assigned employee or an administrator. Administration and backups are admin-only.
