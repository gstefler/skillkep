# ADR-0009: Course authoring in the app

- Status: Accepted
- Date: 2026-12-08

## Context

Courses could only be created by uploading a ZIP of numbered folders (`CourseImportService`). Afterwards only the title, the description and the sequential-modules switch could be changed. Fixing a typo in a question, adding a video or reordering modules meant rebuilding and re-uploading the whole course, which also lost the learners' results. Superadmins need to build a course from scratch and edit any course, and other admins may get the same later.

## Decision

- **Two ways in, one editor.** A course is created empty ("Kurzus létrehozása": title, description, sequential modules) or imported from a ZIP as before. Both end up in the same editor: `/manage/courses/{course}/edit` (course data and module outline) and `/manage/modules/{module}/edit` (module data, materials, test and questions). New courses start as drafts; an empty course cannot be published.
- **Separate abilities.** `CoursePolicy::create` and `CoursePolicy::edit` guard authoring; `administer` keeps publishing, deletion and catalogue placement. Both are superadmin-only now. Opening authoring to other admins later means widening `create`/`edit` (e.g. a distributor admin for courses it owns) and moving the routes out of the `superadmin` middleware group, without handing out publishing or deletion.
- **Materials reuse the chunked upload.** A `course_uploads` row with a `module_id` is a single PDF or video for that module. It shares the chunk, status and discard endpoints with the ZIP import; completing it checks the file signature (`%PDF-`, MP4/MOV `ftyp` box), moves the file into place and queues `TranscodeVideo` for a video. This keeps multi-gigabyte videos resumable and well clear of the 32 MB PHP upload limit.
- **Structure stays consistent** (`CourseStructure`): modules, materials and questions are numbered 1..n after every change. With sequential modules every module requires the previous one; otherwise a module's prerequisite must be an earlier module of the course, and a reorder drops one that would come later. Deleting a module hands its prerequisite on to the modules that required it. Reorders must list exactly the parent's children, so a stale page cannot drop or steal one.
- **Editing does not rewrite history.** Submitted attempts keep their stored score and pass state; a changed question counts only for attempts started afterwards. `QuestionWriter` keeps the ids of the options it keeps, so earlier answers (which store option ids) still read correctly on the results page. Deleting a test or a module deletes its attempts, and the editor says so before it happens.
- Reordering uses move-up/move-down buttons rather than drag and drop: they work with keyboard, screen readers and touch (WCAG 2.1 AA).

## Consequences

- The ZIP format is now only an import format; nothing depends on it after the import.
- Edits to a published course are live at once. The editor warns about this; there is no draft/version layer. If one is needed later (e.g. for certified courses), it will be a new decision.
- A question changed after learners have answered it may make old results pages show a different correct answer than the one they were graded against. Accepted: the stored score is what counts.
- `course_uploads.pass_score` is nullable, because material uploads have none.
