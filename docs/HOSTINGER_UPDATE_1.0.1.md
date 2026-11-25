# Hostinger update from v1.0.0 to v1.0.1

Use `Global_Metals_CRM_v1.0.1_Update.zip`. This is a file overlay for an existing v1.0.0 installation. There is no database migration or reinstall.

## Before you change production

1. Confirm that the current installation is v1.0.0 and that you can still sign in as an administrator. Identify the actual document root of `crm.globemet.com` and the private application directory using the existing File Manager layout or `GM_PRIVATE_DIR`. The default is a sibling directory named `private`. Confirm the private directory sits outside every site's web root.
2. In hPanel, take a filesystem backup and a database backup. Keep the original SQL backup and the private key/configuration backup in separate, access-controlled storage. Keep a copy of the current private `assist.php`, `contacts.php`, `ui.php` and public `assets/app.css` and `assets/app.js` for quick rollback.
3. Extract the update ZIP on your computer or in a private scratch directory. Use a quiet maintenance window. The ZIP's folders correspond to the two existing roots. Keep the archive and the docs out of the public web root.

## Apply the five replacements and the new assets

1. In hPanel **Files → File Manager**, open the document root for `crm.globemet.com`. Copy `public/assets/app.css` and `public/assets/app.js` from the package over the matching files in the site's existing `assets/` directory. Add `public/assets/card-scanner.js` and the complete `public/assets/heic/` directory under the same public `assets/` directory. Preserve the existing `assets/ocr/` directory.
2. In the actual private application directory, replace `assist.php`, then `contacts.php`, then `ui.php` from the package's `private/` directory. Preserve file permissions and ownership. The package includes no `config.php`, encryption key, runtime data, database scripts, or secrets. Leave those files and the existing PHP, SMTP, IMAP, and database settings in place.
3. If the previous interface is still served, reload the page and check that local CSS and JS requests use `?v=1.0.1`. Clear only the site's cache if needed. Confirm that the HEIC module and `card-scanner.js` are served as JavaScript. If private PHP still reflects old code after the host's normal OPcache revalidation period, ask Hostinger to refresh PHP for this site.
4. Sign in with the existing administrator. Confirm existing contacts, employees and the email account settings are visible.
5. In **Integrations**, review the API key status and saved model, then select **Test OpenAI Connection**. The test sends a synthetic image and exercises the saved model's Responses API, image input and strict structured outputs. It uses the saved or environment key, takes one slot in the CRM daily cap and may incur a small API charge. A configured environment key takes precedence over the encrypted CRM setting.
6. If the test shows no HTTP response and a transport failure, check that PHP cURL is enabled in hPanel and that the PHP runtime can reach `api.openai.com:443` using trusted CA certificates. If it shows HTTP 401 or 403, check the key and project permissions. For an unavailable model or HTTP 400, verify the project can use a model with Responses, image input and structured outputs, such as the default `gpt-4.1-mini`. For 429, distinguish rate limit from insufficient quota using the diagnostic. Never paste a key or raw request in a support ticket.
7. On a physical iPhone, open **Scan Card** and take the front photo, select a back photo, and check the preview, crop, rotate and retake controls. Test a HEIC from the Photos app as well as JPEG or PNG. Use a sample card. Consent before using OpenAI, review suggestions and apply them individually. Also test device OCR and save a test contact to confirm both sides are stored. Verify the menu, search, product filters, contact form and dashboard fit at the phone's normal zoom.

## Roll back

1. Restore the five original files from the pre-update filesystem backup, or extract just those paths from the v1.0.0 deployment ZIP. They are `private/assist.php`, `private/contacts.php`, `private/ui.php`, `public/assets/app.css` and `public/assets/app.js`.
2. After restoring the original UI, remove the new `assets/card-scanner.js` file and `assets/heic/` directory if desired. Clear the site's cache when needed and sign in again.
3. Verify contacts, original scanner, email settings and the dashboard. The rollback is a file replacement. Leave database records created since the update in place and retain the existing configuration and key.

OpenAI request schema and default model references. [Responses API](https://developers.openai.com/api/reference/resources/responses/methods/create) · [GPT-4.1 mini](https://developers.openai.com/api/docs/models/gpt-4.1-mini)
