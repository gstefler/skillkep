# ADR-0011: Certificates of completed courses

- Status: Accepted
- Date: 2026-12-23

## Context

A learner who completes a course needs a certificate to keep and to show: who completed which course, when, with what final exam result, and which distributor provided it.

## Decision

- **Who gets one.** An enrolled learner who has passed every test of the course (`CourseProgress::isCompleted()`) downloads the own certificate at `/courses/{slug}/certificate`, PDF only. The button is on the course page and on the test results page. Admins previewing a course get none.
- **Nothing is stored.** `Certificate::for()` reads the attempts on every download. The completion date is the Budapest day on which the last missing test was first passed. The result is the best passed score of the final exam, which is the last test of the course; modules without a test are skipped. The distributor is the one of the learner's company.
- **Rendering.** `CertificatePdf` uses dompdf, as the billing exports do (ADR-0010). The layout is a Blade view in mm over an SVG background, chosen by the owner out of five drafts. IBM Plex Sans is in `resources/fonts` under the OFL as TTF, because dompdf cannot read WOFF2. Its Latin and Latin Extended characters are in two files, and dompdf breaks words where it switches font (at ő and ű), so `CertificatePdf` measures and breaks the lines itself.

## Consequences

- A certificate downloaded later reflects the current names, course title and tests. Adding a test to a course withdraws the certificate until the learner passes it, as it does the "Teljesítve" badge.
- A learner who loses access to the course can no longer download it.
- There is no serial number and no way to verify a certificate online. Either one would need stored certificates.
