# InvoiceAI · Laravel + React demo

The existing Laravel 12 backend remains in place. The refresh includes Greek/English landing pages and synthetic demo, React overview and upload usability, and a responsive side-by-side Blade review that uses the existing invoice authorization. API, extraction, billing, WhatsApp and database migrations are unchanged.

## Present on the Mac mini

- Landing: http://127.0.0.1:8124/
- Direct demo: http://127.0.0.1:8124/demo (English: /en/demo).
- Click «Εξαγωγή δείγματος», select «JSON», download the result, then show «Ανάγνωση QR» and «Προεπισκόπηση SoftOne».
- This is loopback-only. A phone QR targeting localhost would point back to the phone, not to the Mac. For a phone link, use a separately authorized HTTPS preview containing the synthetic-only demo, never a public tunnel to this app.
- If the local server is down, use the exported offline HTML file. It is the synthetic demo, not the authenticated product.

For a fresh local checkout, copy .env.example to .env only if .env does not already exist. Use an isolated SQLite file. Install dependencies, generate the app key, run the existing migrations, seed PlanSeeder, and build. Then start:

```sh
php -d upload_max_filesize=12M -d post_max_size=64M artisan serve --host=127.0.0.1 --port=8124 --no-reload
python3 scripts/export-demo.py /tmp/InvoiceAI-Offline-Demo.html
```

## QR, OCR and SoftOne

- Browser QR: actual on-device decode of a synthetic QR or an image. It only displays the decoded string. No network request, automatic link opening or tax validation.
- Native Mac proof of concept: `swift scripts/invoiceai-local-scan.swift FILE.pdf` (also PNG/JPG, 10 MB limit, up to 8 PDF pages). Returns per-page raw OCR and QR strings, not validated invoice fields. Greek text capability/quality and diverse real layouts have not been tested; keep review before ERP input. Codex is for building and validating the workflow, not a runtime backend dependency.
- SoftOne section: illustrates an internal purchase-document draft. It is not a request payload and sends nothing. Confirm first whether the target is Soft1 (and the specific deployment), whether the flow is purchasing or sales, and obtain sandbox Web Services access. Inspect the permitted objects/fields and map company, branch, series, supplier by VAT, item/service IDs and tax. Validate totals and unknown mappings, implement duplicate detection (e.g. verified MARK or supplier/series/number/date), and run a test write in an explicitly authorized sandbox only. Do not fetch arbitrary URLs from QR codes.
- Sources: Soft1 Web Services https://www.softone.gr/ws/ ; AADE myDATA ERP spec https://www.aade.gr/sites/default/files/2026-03/myDATA%20API%20Documentation%20v2.0.1_official_erp.pdf .

No push to main or deploy. Confirm actual Forge release baseline before promotion, as the existing project notes flag drift.

## Authenticated purchase workflow

The workspace also includes a searchable invoice list and a SoftOne settings screen. Run the new migration on the isolated preview. Owners/admins enable the connection per company and run a login-only check. At invoice review they enter the supplier TRDR and each item/service MTRL, confirm that they reviewed the document, then request the transfer.

For a real Soft1 sandbox:
- Set INVOICEAI_SOFTONE_ENDPOINT to the exact approved HTTPS oncloud.gr endpoint. No user-supplied URLs, redirects or retrying writes.
- Set Web Account credentials in the protected UI, plus ERP company/branch/module/ref, designated purchase series, EUR ID and warehouse for items. Confirm with the ERP administrator that the series creates the intended purchase record and has no undesired downstream automation.
- If real writes are enabled for the authorized sandbox, the server verifies the supplier VAT using getData, verifies totals through calculate, then performs one PURDOC insert. No edits to existing ERP records, myDATA submission, or catalog writes.
- Scope: ordinary positive EUR purchase invoices with explicit VAT rates and without discounts/charges. Sales, credit notes and non-EUR invoices are not supported. Client mappings and exact ERP permissions/response format still need validation on that client's sandbox.
- The local outbox refuses duplicate company/supplier/number/date sends even across repeated uploads. After an ambiguous response, reconcile in SoftOne by supplier, date and source number in remarks; the UI blocks resending. No automatic retries. To resolve a confirmed failed insert, use an audited administrative reconciliation before releasing the record.
- Local demo only: INVOICEAI_SOFTONE_DEMO_COMPANY_ID enables a labelled simulation for the specified synthetic company. The simulator makes no network requests to ERP and returns a fake receipt only.

## Real local document reading

Compile the native scanner with `swiftc scripts/invoiceai-local-scan.swift -o storage/app/bin/invoiceai-local-scan`.
In the local preview set INVOICEAI_LOCAL_SCAN_BINARY to the absolute binary path and INVOICEAI_LOCAL_PDFTOTEXT to an installed Poppler pdftotext executable for text with preserved layout. The workspace upload for the designated local SoftOne preview tenant accepts one PDF (at most eight pages), JPEG or PNG up to 10 MB per run. It reads embedded PDF text when available, otherwise Vision OCR, and independently decodes visible QR codes. It does not open or resolve the decoded value. Invoice files remain on private storage and raw scan data is encrypted. Only supported labels/table layouts populate structured fields; partial reads remain review-only and the SoftOne preview never sends real requests.
