# PDF batch analysis release notes

## Scope

- Review the private PDF one proposed document at a time; each document has an independent page preview.
- Confirm and analyse starts a queue: split first, then enqueue eligible, recognized invoices. Agreements and unidentified documents are not submitted automatically. Previously split batches expose an explicit selection on the result page.
- Existing invoice ingestion and batch analysis use the same record writer. The batch links each import to its destination client and records per-part status. Repeating the same action for the same batch does not create duplicate jobs/records; deduplication across different batches or against a prior manual upload is out of scope.
- Nothing is sent to ERP or myDATA. A PDF extracted from a signed document is not the signed original.
- No production configuration changes are included. The feature remains off unless its existing demo gates pass.

## Gate before enabling production

1. The splitter is explicitly demo-only today, and the analysis job uses a macOS-only local scanner. Do not remove the demo guard or reuse the private worker as a production service. Ship and validate an approved Linux-compatible extractor (or the approved existing OCR provider), and leave it off for accounts outside the pilot.
2. On isolated production-like staging, verify Poppler, including `pdftoppm` for preview, private file storage and request size limits, the schema migration, and a dedicated `invoice-pdf-batches` database worker using the same database as the application. Queue dispatch inside the batch transaction assumes that shared database.
3. Test a scanned packet, a digitally signed non-invoice among invoice pages, quota boundaries, partial failures, hard worker termination/reservation cleanup, and retry/reimport behavior. Add explicit approval and deployment smoke tests before exposing this feature to a pilot customer.
4. Production has independent transactional-email changes. Reconcile that overlay with its release branch before any application deploy; this PR does not include unrelated mail or myDATA changes.

## Rehearsal

Use synthetic files only: a mixed packet with two invoices plus an agreement, and a large packet with multi-page invoices. Confirm page groups, verify only invoices enter the selected client's review list, run the action twice, and confirm the record count does not change on the second attempt.
