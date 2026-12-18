# Customer document generation

`SimplePdf` emits bounded PDF 1.4 documents using escaped/transliterated text and a branded colour header, generated from server records rather than client totals. The header colour follows the organisation's fixed accessible website palette, while provider and quotation/booking references are printed in the document body. Quotation documents select an authorized issued revision (latest by default, or an explicit revision number) and read provider identity, customer/route summary, inventory, public capacity/route summary, issued line items, taxes, total, validity and customer terms from the immutable revision snapshot and related records. Later revisions do not mutate old revisions.

Customer quotation downloads require ownership of the request; guest downloads require the active request-scoped verified credential. Booking summaries require customer ownership or the same request-scoped guest access. Receipts require a confirmed payment entry belonging to that booking/provider. Responses are `private, no-store`, have attachment filenames and `X-Content-Type-Options: nosniff`; public predictable document URLs do not exist.

These are operational MVP documents, not an accounting, tax advice or payment processing system. Manual payments are external records and never cause online charges or payouts.
