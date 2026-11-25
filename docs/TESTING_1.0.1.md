# Global Metals CRM v1.0.1 testing report

25 November 2026 · Local release validation

| Area | Test result |
|---|---|
| PHP runtime and database | PHP 8.3 syntax passed. Full smoke and module suites passed on MySQL 8.4 and MariaDB 11.8, including contacts, search, product hierarchy, conferences, calendars, relationship history, role boundaries, reminders, email approval, mocked SMTP, export and DB backup restore. |
| Upgrade preservation | The file overlay was applied to a restored v1.0.0 instance. Existing administrator login still worked. Configuration and encryption-key hashes were unchanged, as were employee/password, contact, meeting, OpenAI, and encrypted mailbox records. No schema or settings changes are required. |
| OpenAI API and diagnostics | Mock tests covered a successful Responses API result, token tracking, daily caps, strict JSON Schema request formatting with two images, authentication error sanitization and transport/model classification. A cloud PHP cURL probe with a deliberately invalid test token reached OpenAI and returned HTTP 401. The cloud PHP HTTPS stream probe returned HTTP 0 and exercised the transport-failure handling. Hostinger network access, the production key and the configured project's model permissions require the new in-app test. |
| Scanner | Automated Chromium and WebKit tests covered separate front/back inputs, local HEIC decode, preview, crop, rotation, consent blocking, two-photo multipart payload with a mocked response, collapsed raw OCR, individual suggestion application, and saving/reopening both photos. Conventional OCR recognized fields on controlled sample cards. A real vision response and varied physical cards were not evaluated. |
| Mobile | Chromium and WebKit layout checks passed on iPhone profiles including 320, 375/390-class and 430 CSS pixel widths, plus Chromium Pixel 7 and desktop. The checks covered expanded menus and selectors, scanner/forms, search, dashboard and major lists. Wide tables can scroll within the table region. |
| Release scope | No Hostinger deployment or live CRM configuration change. Physical iPhone camera/Photos behavior and production OpenAI extraction remain live acceptance checks. |

The original v1.0.0 integration silently skipped requests when PHP cURL or a usable key was unavailable and omitted HTTP, cURL and API failure categories in its diagnostics. The specific cause of the production failure has yet to be measured. The new admin test reports results without exposing key values, raw errors, CRM photos or other record content.

The browser only sends prepared photos to OpenAI after the operator gives consent. The scanner does not insert suggestions automatically. The model prompt instructs the model to leave uncertain fields empty. Review remains necessary because OCR and vision can both make transcription errors.
