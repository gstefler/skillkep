# ADR-0008: Distributors – a reseller level above companies

- Status: Accepted
- Date: 2026-12-03

## Context

Courses are not only sold directly: resellers (distributors) bring in their own customer companies. A distributor must be able to onboard and run its customers on its own, and it must never see another distributor or that distributor's customers. A distributor is not a learning organisation: it has no learners and does not take courses.

## Decision

- **Four roles** (`App\Enums\UserRole`):
    - `superadmin`: everything, as before.
    - `distributor_admin`: belongs to one distributor (`users.distributor_id`). Creates, edits and deletes the distributor's companies, creates their company admins and learners, adds fellow distributor admins, makes catalogue courses available to its companies and enrols their learners.
    - `company_admin` (was `admin`): belongs to one company. Manages its learners and their enrolments, as before. It does not create other admins.
    - `learner`: belongs to one company. Takes the courses it is enrolled in.
- **Every company belongs to exactly one distributor** (`companies.distributor_id`, required). A distributor admin's new companies always join the own distributor. Only a superadmin may move a company to another distributor.
- **Catalogue.** A superadmin puts a course in a distributor's catalogue (`course_distributor`). Only companies of those distributors can get the course (`company_course`), and learners are still enrolled one by one (ADR-0007). The chain is kept consistent by `CourseAccessService`: removing a course from a catalogue removes it from that distributor's companies and their learners' enrolments; moving a company drops the courses outside the new catalogue. Attempts and scores are kept.
- **No course content for distributors.** Distributor admins see the catalogue in the management screens (title, modules, materials list) but cannot open the learner view, materials or videos (`CoursePolicy::view`). Upload, editing, publishing and deleting stay with the superadmin.
- **Where it is enforced:** the `companies.manage` middleware (superadmin or distributor admin), `CompanyPolicy::manage`, `UserPolicy::manage`, `CoursePolicy` (`view`, `manage`, `assignCompanies`, `administer`) and the scopes `Company::manageableBy`, `User::manageableLearnersFor`, `User::visibleAdminsFor`, `Course::manageableBy`, `Course::assignableCompaniesFor`.
- The schema was rebuilt from scratch (the migrations were edited in place), as there is no production data to keep yet.

## Consequences

- A distributor must exist before any company can be created, so the superadmin's first step is creating a distributor.
- A distributor admin's reach is always derived from `users.distributor_id` → `companies.distributor_id`, so a company never leaks across distributors as long as the scopes above are used for listing.
- Learners and company admins are untouched by the new level, apart from the role rename.
- Per-distributor branding, subdomains (ADR-0006) and login methods (ADR-0005) can later hang off the distributor as well as the company.
