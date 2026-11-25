# Global Metals CRM v1.0.2 product classification update

## Classification workflow

Open a contact and choose one or more business classifications. Buyer, Supplier, Broker, Machinery Manufacturer and Other each have independent business types and metal, category and grade selections.

**Business Classification → Business Type → Metal Name → Product Category → Product Grade**

For buyers, choose Manufacturer, Trader and Processor. For suppliers, choose Yard Owner and Trader. Existing custom types remain available on their original records. Other classifications accept comma-separated business types. No types are inferred for existing contacts. Selecting a metal narrows available categories and grades. Selecting a category narrows available grades. Existing selections remain visible if you change a parent filter. You can also record an interest at a single level, such as a buyer interested in Aluminium without an identified grade.

The master retains all three levels and existing IDs. Examples include Aluminium → Scrap → UBC, Tense and Twitch, Aluminium → Alloy Ingots → ADC12 and LM24, Aluminium → De-oxidants → De-ox Cubes, Notch Bars and Shots, and Copper → Scrap → Millberry, Berry and Candy.

## Contact permissions and archive

Employees can create and scan contacts and read active records. Only administrators can edit existing contacts or use **Delete contact (archive)**. Deleting a contact this way preserves its images, product associations, follow-ups, mail and history. Archived contacts are omitted from regular contact lists, search, dashboards, new-contact selectors and exports. Existing relationship and meeting history remains intact. Administrators can open **Archived Contacts**, choose a contact and select **Restore contact**.

## Catalogue administration

Product master is administrator-only. Use **Add metal**, **Add product category** and **Add grade** to create records. Open a record and edit its name to rename it without changing its ID. Set it inactive by editing its status. Archive and restore are available independently on each level. Restoring an archived item retains its former active status and does not reactivate an unavailable parent. Use **Manage inactive and archived** to find records excluded from the active master.

Archived and inactive records disappear from new choices and current product searches and reports. An unavailable parent also hides its descendants. Existing linked records retain their historical references and display them on the stored record. A permanent deletion requires confirmation and is blocked when a record has children or historical references. An already referenced grade cannot be moved to a different category.

Search Contacts or Reports by metal, category and grade individually or together. Contacts and filtered CSVs can also be scoped to any classification and to a business type. When combining business type and products, both match within the same role.

## Hostinger update and rollback

1. Confirm the installed version is v1.0.1. Back up the database and both application roots. Use a maintenance window so web requests and cron jobs do not run during the overlay and migration.
2. Extract the incremental ZIP privately. Overlay the included `private/` files in the **existing private application directory outside the web root**. Overlay `public/index.php` and `public/assets/app.js` in the existing document root. Do not upload the ZIP or this documentation into the document root. Keep existing configuration, encryption keys, mail settings, and runtime files.
3. Run the existing private CLI migration from Hostinger SSH with the site's PHP 8.3 CLI. Use the real private directory path.

   ```sh
   php /absolute/path/to/private/bin/migrate-v1.0.2.php
   ```

   The migration adds catalogue and contact archive timestamps, expands the contact classification field to support role combinations, extends the existing product direction enums, and creates the business-type table. Existing classification strings and product-direction values are retained. It does not replace or reseed existing master rows and is safe to retry after an interruption. If the migration fails, keep the site in maintenance and correct the error before reopening it. MySQL schema changes can lock tables and require ALTER privileges.
4. Confirm administrator and employee login, check a known contact's buying and selling products, test all five classifications, a combined product filter, and archive/restore on a sample contact. Check that an employee can create a scanned contact but cannot edit an existing contact or open Archived Contacts. Run the existing OpenAI connection test and verify a sample email as part of Hostinger acceptance. The update requires no reinstall. Leave v1.0.1 scanner and HEIC assets in place.

**Rollback:** If the update has not received v1.0.2 writes, restore the v1.0.1 files and the matching pre-upgrade database backup while the app is in maintenance. If v1.0.2 has received new classifications, business types or lifecycle changes, take a fresh backup first. The older app cannot represent those changes. Review reconciliation before restoring an older database snapshot, since doing so would also discard any other records created after it.
