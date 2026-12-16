# Path flow (`local_flow`): what was built

Phase 1, 2026-12-16. Moodle 5.x local plugin, GPL-3. Design and module map: ARCHITECTURE.md; how to try it: testing-instructions.md.

## What it does
- **Course flow** (`flow.php`, course tab "Path flow", `local/flow:edit`): step list, Svelte Flow canvas and inspector over a
  course's sections and activities, editable at once (no mode pick, T2679). The stored mode follows what is set
  (`model/mode.ts`): nothing = `free` (any order), any After / Opens / Closes / Only for / in order = `guided`, compiled to
  core availability JSON; a one-line status says which. The right pane always holds Course settings; a step's settings open in a **card modal**
  (T2690, below); **Help** (top bar,
  `?`) is a modal with the shortcuts (sections in order, everything in order, weekly) and the how-to (T2680). Hand-made rules are kept and shown as "Custom Moodle rule"; broken links and drift are
  flagged; an activity nobody can finish links to its own settings. The tab sits before Settings so it never falls into More.
- **Section links**: "after section X" = one activity-completion condition per activity in X with completion tracking
  (untracked ignored, none = no condition). Per link "Until then": greyed (`showc` true) or hidden (`showc` false). Apply
  stores `sectionlinks` (the tracked cms written, show) in step settings: a later read drops leaves of cms that left the
  section's tracked set, restores links to empty sections, and flags drift so the next apply follows the activities.
- **Paths** (`paths.php`, `path.php`, category or site, `local/flow:managepaths`): a 4-screen wizard (name and shape, courses,
  finished when, who and when) or the editor; **New path** stores nothing: the wizard opens on `path.php?contextid=` (id 0,
  `get_flow`/`preview_flow`/`apply_flow`/`search_people` take `contextid`) and its first Save creates the path in the same
  transaction as its writes, then the page moves to `?id=` (T2702); writes one cohort enrolment per course, the lock and course dates. Who is
  always a cohort: **Create a cohort** (user search, "Add everyone learning in" a course) makes the path's own cohort on Save
  (`path\path_cohort`: system context, idnumber `local_flow_path_<id>`, component `local_flow`, name = path name), keeps its
  members and name in step, and deletes it with the path (never a cohort it did not make); needs `moodle/cohort:manage` +
  `assign` at site level, else only **Pick a cohort** (cohorts of the path's context and its parents). The UI says "cohort", never "group of people" (T2688, `editor/test/wording.test.ts`).
- **Card modal** (T2690): a still click (or Enter) on a card or list row selects it and opens its settings in a centered
  modal (`Sheet card`; kicker Course/Section/Activity, icon and name as title; full-screen under 600 px); the right pane
  keeps Path settings / Course settings. Esc, backdrop, × or Done close it (Esc blurs the field first, so edits commit);
  the card stays selected and gets focus back. A drag (> 4 px, `keys.moved`) never opens it.
- **Path editor keys**: Del/Backspace takes the selected course out, also from inside its modal (Undo in the notice,
  Ctrl+Z); "Edit this course's flow" and "Take out of the path" are buttons at the top of the course modal. **Click away**
  (T2687): a still click on empty map or step-list space, Esc, or the "Path settings" / "Course settings" list row clears the
  selection; a pan, marquee, zoom or inspector click does not. **Finished when** reads Moodle and never writes it (T2677): "Course completion" (the course's own
  criteria) or picked activities that have completion conditions; the others show greyed with a link to their settings.
- **Next course lock** (path setting, default Hidden): Open = order only; Hidden = enrolled but suspended until the previous
  course is finished; Not enrolled = no enrolment until then. Both use one closed `enrol_self` instance per path and
  course (`lock_enrolment`, marked `customchar1=local_flow`); unlock on `course_completed` / activity completion events
  (with a "course opened" notification), cohort changes and the hourly `sync_locks` task.
- **My paths** (`mypaths.php`, primary nav only for users in a path): courses in order with Done / Up next / Later chips,
  progress, one Continue; a course behind the lock shows **Locked** (`lock_gate::enforced`), with Open it is **Later**.
- Every write goes through **Save** (top bar, Ctrl+S; enabled with unsaved edits or drift and no issues,
  otherwise greyed with the reason; `model/save.ts`): a preview, Moodle's confirm modal (with learners who lose access),
  a revision with before/after per target, "Undo last save" and History. "See what changes" opens the review list
  (Now / After saving) one click away, not as a gate; the wizard's last screen saves the same way. Unsaved edits warn on
  leave (beforeunload). Sheets trap focus and return it to their opener. Deleting a path removes what it wrote (`local_flow_owned`).
- `\local_flow\api`: `student_graph`, `path_graph`, `paths_for_user` for other plugins (Mooblox later); never the reverse
  (rule test in `tests/rule_test.php`).

## Layout
- PHP: `classes/` (availability compiler/reader/writer, planner + applier + writer registry, path reader/state, repositories,
  external functions, output). Paths list rows have an Edit button; the path inspector links each course's own flow. Pages are thin shells; `amd/src/boot.js` loads `dist/editor.js` + `dist/editor.css`.
- Activity icons: `course\module_icon` exports core's `activity_icon` (url, purpose, classes) for targets and path
  activities; `ui/ActivityIcon.svelte` draws it in core's `activityiconcontainer` markup everywhere an activity shows.
- Editor: `editor/` (Svelte 5 runes, @xyflow/svelte 2, dagre, Vite). `npm run build` = svelte-check + vite into `dist/`
  (committed). Bundle 359.5 KB, 118.3 KB gz; css 7.3 KB gz. Look C tokens in `editor/src/ui/tokens.css`.
- Demo: `cli/fixture.php` (idempotent, own category `local_flow_demo`, 6 courses, 8 users, cohort "New starters"),
  `cli/reset.php` (deletes only demo-category courses and paths, plus their recycle bin copies). Completion criteria go
  through `completion_criteria::factory()`, which loads the class file (a bare `new completion_criteria_activity()` crashed
  fresh sites); `tests/demo/fixture_test.php` builds and resets in a separate process. Onboarding 1 and 3 stay unfinishable
  on purpose (the wizard flags them; the instructions take them out).

## Tests
- PHPUnit 129 (`tests/`), Behat 19 scenarios (`tests/behat/`, generator entity `local_flow > paths`), vitest 67
  (`editor/test/`), Playwright 2 journeys + 2 page checks + 2 click-away + 3 modal (`editor/e2e/`, `npm run e2e`; env `LF_BASE_URL`, `LF_RESET`, `LF_CHROMIUM`).
  e2e runs on a fresh site: path tests build and delete their own demo path, the page check sets the course index open and closed.
- Responsive 400/768/1366/1920/2560 and axe (wcag2a/aa) on editor, wizard and My paths: 25/25, 0 violations in the plugin's
  regions (core's user menu and course index have their own).

## Gotchas
- xyflow: rebuilt node objects must keep `measured`, or handles and edges vanish. A wide map opens at 0.75 from its left
  edge, zoomed out to 0.6 at most so no card is cut at the right edge (`layout.startZoom`). fitView padding takes
  px strings: a bare number is pixels (`0.15` was 0 px and cut the outer cards).
- Never name a Svelte variable `state` (clashes with `$state`).
- Core's `cohort_get_available_cohorts()` reads only parent contexts: a site-level path saw no cohorts. Use `path_cohort::available()`.
- moodlecheck rejects generic `@param` types (`array<int, bool>`): use `bool[]` or `array`.
- Never write completion: no `COMPLETION_TRACKING_MANUAL`, no criteria (owner, T2677). Upgrade 2026121620 migrated old
  all/these/keep rules and released the old completion writes from the ledger without undoing them.
- `enrol_manual` allows one instance per course and `enrol_cohort` sync reactivates suspended users: the lock is `enrol_self`.
- Strings change only with a version bump and an upgrade (string cache).
- A count string (`{$a} learners`) has a `…one` sibling and every caller picks it (`wording.test.ts`); learner counts go
  through `losing()` / `gaining()` in `viewmodel.ts`.
- The editor lays out by its own width (container queries on `.local-flow-root`), never the viewport: Moodle's drawers
  take 285 px. 900-1199 px: list over inspector on the left, canvas right. The breadcrumb and title follow the saved
  path name (`gateway/page.ts`).

## Open (next phases)
- Moving paths between sites, Mooblox consuming `api`.
