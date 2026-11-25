# Global Metals CRM v1.0.2 testing

25 November 2026

- PHP 8.3 syntax and JavaScript syntax checks passed.
- The smoke and regression suites passed on MySQL 8.4 and MariaDB 11.8, including contact/scan workflows, calendars, notes, mail approval, backup/restore, and mocked AI and SMTP.
- Product-specific tests verified the Buyer, Supplier, Broker, Machinery Manufacturer and Other classifications, all allowed buyer and supplier business types, independent product links, combined product filters, role-specific CSV, and administrator-only lifecycle permissions. Archiving and restoring were tested on all three levels. Deletion blocked linked records and removed unused records in child-first order. An inactive grade disappeared from new selections while remaining attached to its existing contact.
- Contact lifecycle tests verified employee read/create access, admin-only editing, archive and restore through forged requests to both contact and scanner routes, active-only lists and exports, archived image access control and preservation of card/product links after restore.
- The migration ran twice on each engine against a populated pre-upgrade schema. A data fingerprint confirmed that the original catalogue IDs, names, hierarchy, active status, contact classifications, product links, employee/password records, mailbox settings, and encrypted OpenAI settings were preserved. Existing configuration and encryption-key files kept the same hashes.
- Chromium and WebKit passed the existing scanner and responsive browser suite, including narrow iPhone emulation down to 320 CSS pixels. Physical phones and Hostinger were outside this run. Live OpenAI and SMTP were not called with production keys or credentials. Source comparison confirmed that v1.0.1 OpenAI transport, vision/OCR assets and email delivery implementation were carried forward byte for byte.
