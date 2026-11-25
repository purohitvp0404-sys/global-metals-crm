# Global Metals CRM v1.0.2 testing

25 November 2026

- PHP 8.3 syntax and JavaScript syntax checks passed.
- The smoke and regression suites passed on MySQL 8.4 and MariaDB 11.8, including contact/scan workflows, calendars, notes, mail approval, backup/restore, and mocked AI and SMTP.
- Product-specific tests verified the Buyer, Supplier and Broker classification, multiple business types, independent product links, combined product filters, role-specific CSV, and administrator-only lifecycle permissions. Archiving and restoring were tested on all three levels. Deletion blocked linked records and removed unused records in child-first order. An inactive grade disappeared from new selections while remaining attached to its existing contact.
- The migration ran twice on each engine against a populated pre-upgrade schema. A data fingerprint confirmed that the original catalogue IDs, names, hierarchy, active status, contact classifications and product links were preserved.
- Chromium and WebKit passed the existing scanner and responsive browser suite, including narrow iPhone emulation down to 320 CSS pixels. Physical phones and Hostinger were outside this run.
