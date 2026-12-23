# ADR-0010: Distributor billing and reports

- Status: Accepted
- Date: 2026-12-23

## Context

The operator invoices distributors, not companies or learners, for every learner's participation in every course. It needs to know per period what each distributor owes, broken down by company and course, with distributor discounts, and must never invoice the same participation twice. Enrolments (`course_user`) cannot carry this: they disappear when a learner, a company's course access or a course is removed, and they know nothing of prices.

## Decision

- **A ledger of its own.** `billing_items` has one row per learner and course. Model observers write it (`EnrollmentObserver`, `AttemptObserver`, and the deleting hooks of `User` and `Course`, all through `BillingLedger`), so every way of enrolling is covered. Enrolling again reopens the same item. Items outlive the learner, company and course through name snapshots; the distributor is the one at enrolment, even if the company moves later.
- **Billable condition.** `billing_settings.billable_on`: enrolment (default), start or successful completion. Start is the first test attempt, because opening materials is not recorded. Completion is every test of the course passed.
- **Prices.** `courses.price_net` in whole forints, `distributors.discount_percent`, and `distributor_course_discounts`, which replaces the general discount rather than adding to it. Open items always use today's values. Prices are not seeded; the superadmin enters them.
- **Settlements.** Closing a distributor's period creates a `billing_settlements` row (`ELSZ-YYYY-NNNN`) and freezes list price, discount, net price, names and VAT rate on its items. An item belongs to at most one settlement, which rules out double billing. Closing locks the items, is refused when a course has no price, when the period ends in the future, or when count or total differ from the preview. It can be reopened until an invoice number is recorded.
- **Exclusion.** An unenrolled or deleted learner's open item stays billable. The superadmin can exclude it with a reason, and restore it.
- **Test companies.** `companies.is_test` keeps a company's items out of every report, total and closing, while everything else works as usual (there is no separate test system). Only a superadmin may set it, because it takes the company out of billing. The items are still recorded: switching it off makes the unsettled ones billable. Settled items stay in their settlement. Deleting a test company deletes its unsettled items.
- **VAT.** Amounts are net; VAT (27%, editable) is rounded once per invoice line (course and unit price).
- **Access.** Everything under `/billing` is behind `companies.manage`. Distributor admins read and export their own data only (`BillingItem::visibleTo`, `BillingSettlement::visibleTo`); prices, discounts, settings, exclusion and closing are superadmin-only. Company admins and learners have no access.
- **Exports.** Excel with `openspout/openspout`, PDF with `dompdf/dompdf`. Neither needs `gd`, which the production image lacks.

## Consequences

- The migration turns existing enrolments into open items, test ones included. Mark the test companies before the first closing.
- Periods are Budapest calendar days; timestamps stay UTC.
- Gross subtotals per company can differ from the invoice total by a few forints, because VAT is rounded per invoice line. The settlement's invoice summary is authoritative.
- Changing the billable condition moves open items in or out of "billable"; settled items stay as they were.
- There is no invoicing integration and no credit note: the invoice is issued elsewhere and its number recorded here, after which the settlement is final.
- A distributor with billing items cannot be deleted.
