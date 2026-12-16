# Path flow (`local_flow`): what was built

Phase 1, 2026-12-16. Moodle 5.x local plugin, GPL-3. Design and module map: ARCHITECTURE.md; how to try it: testing-instructions.md.

## What it does
- **Course flow** (`flow.php`, course tab "Path flow", `local/flow:edit`): step list, Svelte Flow canvas and inspector over a
  course's sections and activities. Free = Moodle as it is; Guided = After / Opens / Closes / Only for gates compiled to core
  availability JSON. Quick starts (sections in order, everything in order, weekly, blank). Hand-made rules are kept and shown
  as "Custom Moodle rule"; broken links and drift are flagged; "Let learners mark it done" turns tracking on.
- **Paths** (`paths.php`, `path.php`, category or site, `local/flow:managepaths`): a 4-screen wizard (name and shape, courses,
  finished when, who and when) or the editor; writes course completion criteria, activity tracking, one cohort enrolment per
  course and course dates. Who is always a cohort; "These activities" pre-selects the ones learners can mark done.
- **My paths** (`mypaths.php`, primary nav only for users in a path): courses in order with Done / Up next / Later chips,
  progress, one Continue. Order is guidance only (`open_gate`, `enforced=false`); the lock is the §5 seam (`course_gate`).
- Every write goes through Review (Now / After Apply, learners who lose access), Moodle's confirm modal, a revision with
  before/after per target, "Undo last apply" and History. Deleting a path removes what it wrote (`local_flow_owned`).
- `\local_flow\api`: `student_graph`, `path_graph`, `paths_for_user` for other plugins (Mooblox later); never the reverse
  (rule test in `tests/rule_test.php`).

## Layout
- PHP: `classes/` (availability compiler/reader/writer, planner + applier + writer registry, path reader/state, repositories,
  external functions, output). Pages are thin shells; `amd/src/boot.js` loads `dist/editor.js` + `dist/editor.css`.
- Activity icons: `course\module_icon` exports core's `activity_icon` (url, purpose, classes) for targets and path
  activities; `ui/ActivityIcon.svelte` draws it in core's `activityiconcontainer` markup everywhere an activity shows.
- Editor: `editor/` (Svelte 5 runes, @xyflow/svelte 2, dagre, Vite). `npm run build` = svelte-check + vite into `dist/`
  (committed). Bundle 340.7 KB, 112.9 KB gz; css 6.6 KB gz. Look C tokens in `editor/src/ui/tokens.css`.
- Demo: `cli/fixture.php` (idempotent, own category `local_flow_demo`, 6 courses, 8 users, cohort "New starters"),
  `cli/reset.php` (deletes only demo-category courses and paths, plus their recycle bin copies).

## Tests
- PHPUnit 109 (`tests/`), Behat 7 scenarios (`tests/behat/`, generator entity `local_flow > paths`), vitest 34
  (`editor/test/`), Playwright 2 journeys + 2 page checks (`editor/e2e/`, `npm run e2e`; env `LF_BASE_URL`, `LF_RESET`, `LF_CHROMIUM`).
- Responsive 400/768/1366/1920/2560 and axe (wcag2a/aa) on editor, wizard and My paths: 25/25, 0 violations in the plugin's
  regions (core's user menu and course index have their own).

## Gotchas
- xyflow: rebuilt node objects must keep `measured`, or handles and edges vanish.
- Never name a Svelte variable `state` (clashes with `$state`).
- moodlecheck rejects generic `@param` types (`array<int, bool>`): use `bool[]` or `array`.
- Turning completion on also sets `showcompletionconditions` when the course has none, or learners get no "Mark as done".
- Strings change only with a version bump and an upgrade (string cache).
- The editor lays out by its own width (container queries on `.local-flow-root`), never the viewport: Moodle's drawers
  take 285 px. 900-1199 px: list over inspector on the left, canvas right. The breadcrumb and title follow the saved
  path name (`gateway/page.ts`).

## Open (next phases)
- Access lock (`availability_flow` / `enrol_flow`), moving paths between sites, Mooblox consuming `api`.
