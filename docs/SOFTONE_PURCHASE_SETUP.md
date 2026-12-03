# InvoiceAI → SoftOne purchases

This checklist applies to incoming purchase invoices, not sales, reservations or order confirmations. Simulation uses local fixture values only and never calls an ERP. No approved InvoiceAI sandbox profile is configured in the demo; never borrow a customer tenant or choose a series from the sample values.

## What to obtain from the SoftOne administrator

- Exact approved HTTPS Web Services URL, for example `https://<tenant>.oncloud.gr/s1services`. InvoiceAI only uses the server-configured endpoint, not a URL supplied by an uploaded file or browser form.
- A dedicated authorized Web Services account, its AppID, company, branch, module and RefID. Store the account secret in the integration without sending it in chat.
- The purchase series ID (SERIES), optional internal form name (FORM), EUR currency ID and approved warehouse for goods. Verify the supported quantity field (QTY or QTY1) in the selected object/form; the existing default stays QTY, and the isolated demo uses QTY1.
- Supplier record ID (TRDR), internal goods/service mappings (MTRL), payment terms and applicable VAT codes. Payment and VAT codes are optional explicit confirmations per document and line, respectively. If omitted, the payload does not override ERP defaults. Never derive them from OCR or use the VAT percentage as an internal code.
- Confirm the original supplier document reference field (including whether FINCODE is suitable or reserved for ERP numbering), whether header or line warehouse is required, and which reference lookup is supported to detect purchases posted outside InvoiceAI. Verify mixed goods/service documents and any custom mandatory fields separately.

## Verification sequence

1. Confirm login using the selected company/branch/module/RefID. The documented direct login flow accepts the full selection; the alternative is login followed by authenticate.
2. In an authorized sandbox, compare the supplier VAT number and map each incoming line. Use ITELINES for goods and SRVLINES for services. Use the same configured purchase FORM and data for calculate and setData (empty KEY for an insert). LOCATEINFO requests totals only on calculate. Validate any installation-specific LINENUM convention with form/table metadata before adopting it.
3. Check calculate without persistence against the original. The current connector compares net, VAT and gross totals and only supports simple positive EUR purchases without discounts/charges. The connection test verifies login only, not the purchase series, accounting treatment or eligibility for myDATA.
4. Before activating real writes, validate the purchase reference, VAT/payment/warehouse rules, supplier mappings and ERP-side duplicate lookup with the administrator. InvoiceAI’s existing duplicate protection covers its own attempts; it does not search for purchases manually entered into the ERP.
5. Verify the persisted ERP record ID. After an ambiguous response, inspect the ERP before taking any action; never auto-retry.

The accounting firm’s per-client posting remains disabled until there is an isolated, approved connection per client. No live posting was used to verify these settings.

[Soft1 Web Services reference](https://www.softone.gr/ws/) · [Soft1 purchase operations reference](https://learn.microsoft.com/en-us/connectors/soft1/#get-purchases-document)
