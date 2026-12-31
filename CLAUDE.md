# Path flow (`local_flow`)

Moodle 5.x local plugin, GPL-3, own repo. It lets a teacher draw the order of a course (`flow.php`) and a manager the order of several courses
(`paths.php`); students see My paths (`mypaths.php`). One engine serves both. Design and what each screen does: `ARCHITECTURE.md`. How to
try it by hand: `testing-instructions.md`.

## What must stay true
- Core holds the truth: the plugin writes restrictions, enrolments and course dates through core, and **never writes completion** (his word:
  no `COMPLETION_TRACKING_MANUAL`, no criteria).
- A rule somebody made by hand is kept and written back as it was ("Custom Moodle rule").
- "Locked" shows only where Moodle really keeps the student out; with the Open lock the word is "Later".
- Nothing here names Mooblox; Mooblox reads `\local_flow\api`. `tests/rule_test.php` checks it.
- Every write goes through Save, with a preview, a confirmation and an undo. Deleting a path removes what it wrote, never a cohort it did not make.
- The screen says "cohort", never "group of people" (`editor/test/wording.test.ts`).

## Layout
- PHP: `classes/` (availability compiler/reader/writer, planner + applier + writer registry, path reader/state, repositories,
  external functions, output). Paths list rows have an Edit button; the path inspector links each course's own flow. Pages are thin shells; `amd/src/boot.js` loads `dist/editor.js` + `dist/editor.css`.
- Activity icons: `course\module_icon` exports core's `activity_icon` (url, purpose, classes) for targets and path
  activities; `ui/ActivityIcon.svelte` draws it in core's `activityiconcontainer` markup everywhere an activity shows.
- Editor: `editor/` (Svelte 5 runes, @xyflow/svelte 2, dagre, Vite). `npm run build` = svelte-check + vite into `dist/`
  (committed). Look C tokens in `editor/src/ui/tokens.css`.
- Demo: `cli/fixture.php` (idempotent, own category `local_flow_demo`, 6 courses, 8 users, cohort "New starters"),
  `cli/reset.php` (deletes only demo-category courses and paths, plus their recycle bin copies). Completion criteria go
  through `completion_criteria::factory()`, which loads the class file (a bare `new completion_criteria_activity()` crashed
  fresh sites); `tests/demo/fixture_test.php` builds and resets in a separate process. Onboarding 1 and 3 stay unfinishable
  on purpose (the wizard flags them; the instructions take them out).

## Tests
- PHP: `tests/` (PHPUnit) and `tests/behat/` (generator entity `local_flow > paths`). Editor: from `editor/`, `npx vitest run test/<name>.test.ts`.
- Browser: `npm run e2e -- <name>` in `editor/` (env `LF_BASE_URL`, `LF_RESET`, `LF_CHROMIUM`), on a fresh site: path tests build and delete their
  own demo path, the page check sets the course index open and closed.
- Run the file of the part you touched, and look at the screen at a phone width too. The nightly runs the PHP and editor suites, not the
  browser ones.

## Gotchas
- xyflow: rebuilt node objects must keep `measured`, or handles and edges vanish. A wide map opens at 0.75 from its left
  edge, zoomed out to 0.6 at most so no card is cut at the right edge (`layout.startZoom`). fitView padding takes
  px strings: a bare number is pixels (`0.15` was 0 px and cut the outer cards).
- Never name a Svelte variable `state` (clashes with `$state`).
- Core's `cohort_get_available_cohorts()` reads only parent contexts: a site-level path saw no cohorts. Use `path_cohort::available()`.
- moodlecheck rejects generic `@param` types (`array<int, bool>`): use `bool[]` or `array`.
- Never write completion: no `COMPLETION_TRACKING_MANUAL`, no criteria (owner, T2677). Upgrade 2026121620 migrated old
  all/these/keep rules and released the old completion writes from the ledger without undoing them.
- `enrol_manual` allows one instance per course; `enrol_cohort` sync reactivates suspended users and the Participants page cannot edit
  its enrolments: every course of a path gets the path's own `enrol_self` instance (the cohort's only where self enrolment is off).
- Moodle queues events raised inside an observer: they arrive after the caller has gone on (`lock_enrolment::suspending`).
- Names leave PHP as plain text (`'escape' => false`), also from `api`: the templates, Svelte and Mooblox escape them themselves.
- Core calls `db/hooks.php` as soon as the files are there: a hook that reads tables asks `installed()` first.
- Strings change only with a version bump and an upgrade (string cache).
- A count string (`{$a} learners`) has a `…one` sibling and every caller picks it (`wording.test.ts`); learner counts go
  through `losing()` / `gaining()` in `viewmodel.ts`.
- The editor lays out by its own width (container queries on `.local-flow-root`), never the viewport: Moodle's drawers
  take 285 px. 900-1199 px: list over inspector on the left, canvas right. The breadcrumb and title follow the saved
  path name (`gateway/page.ts`).
