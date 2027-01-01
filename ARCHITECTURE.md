# Path flow: architecture

Spec: T2635 SPEC (§2-§7), built on the T1310 flow editor plan (look C). One engine (step, gate, edge) serves two levels:
a course's own flow (sections and activities) and a path of courses.

## Rules

1. **Core is the truth** for everything core can say: restrictions (availability JSON), completion, enrolments, course dates.
   Flow tables hold only the path itself and editor data.
2. **Never destroy hand-made rules.** What the reader cannot express is a `custom` gate, written back byte-equal.
3. **Honest locks.** "Locked" shows only where Moodle enforces it (the path's lock enrolment exists in the course);
   with the Open policy, order is guidance: "Up next", "Later". Completion is read from Moodle, never written.
4. **Dependency rule.** Nothing in this plugin names the Mooblox plugin; `model\` and `template\` touch no Moodle state.
   `tests/rule_test.php` enforces both.

## What it does

- **Course flow** (`flow.php`, course tab "Path flow", `local/flow:edit`): step list, Svelte Flow canvas and inspector over a
  course's sections and activities, editable at once (no mode pick, T2679). The stored mode follows what is set
  (`model/mode.ts`): nothing = `free` (any order), any After / Opens / Closes / Only for / in order = `guided`, compiled to
  core availability JSON; a one-line status says which. The right pane always holds Course settings; a step's settings open in a **card modal**
  (T2690, below); **Help** (top bar,
  `?`) is a modal with the shortcuts (sections in order, everything in order, weekly) and the how-to (T2680). Hand-made rules are kept and shown as "Custom Moodle rule"; broken links and drift are
  flagged; an activity nobody can finish links to its own settings; one hidden from learners that others wait for is named above
  the list with what it holds back (`model/held.ts`). The tab sits before Settings so it never falls into More.
- **Section links**: "after section X" = one activity-completion condition per activity in X with completion tracking
  (untracked ignored, none = no condition). Per link "Until then": greyed (`showc` true) or hidden (`showc` false). Apply
  stores `sectionlinks` (the tracked cms written, show) in step settings: a later read drops leaves of cms that left the
  section's tracked set, restores links to empty sections, and flags drift so the next apply follows the activities.
- **Paths** (`paths.php`, `path.php`, category or site, `local/flow:managepaths`): a 4-screen wizard (name and shape, courses,
  finished when, who and when) or the editor; **New path** stores nothing: the wizard opens on `path.php?contextid=` (id 0,
  `get_flow`/`preview_flow`/`apply_flow`/`search_people` take `contextid`) and its first Save creates the path in the same
  transaction as its writes, then the page moves to `?id=` (T2702); writes its own enrolment per course (a lock, or open from the start) and course dates. Who is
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
  course is finished; Not enrolled = no enrolment until then. Every course of a path, locked or open, has one closed
  `enrol_self` instance per path (`lock_enrolment`, marked `customchar1=local_flow`); unlock on `course_completed` / activity completion events
  (with a "course opened" notification), cohort changes and the hourly `sync_locks` task.
- **My paths** (`mypaths.php`, primary nav only for users in a path): courses in order with Done / Up next / Later chips,
  progress, one Continue; a course Moodle keeps the student out of shows **Locked** and why, with Open it is **Later**.
- **Several paths**: a path with a cohort is taken by that cohort only, one without by who learns in all of its courses. Moodle's
  answer on access decides: a course open through any path or enrolment is open on every path (**Open**) and is told once;
  a lock never closes a course a learner can enter, also when it is switched on for a path in use, and who leaves the cohort is taken out of the lock the way
  the site's cohort enrolment does it (`enrol_cohort/unenrolaction`). Two
  paths may write to one course: each takes back only its own part (`shared_target`), and a cohort enrolment another path
  lives on is handed over to it (`enrol_instance::other_user`).
- **Suspended by a teacher** (Participants page): out until the teacher makes them Active. Suspensions the path makes are listed
  in `local_flow_waiting`; any other is a teacher's: the path leaves it, also after leaving the cohort and coming back, and opens no
  second way in beside one in another enrolment. Who waits for their turn is suspended already, so the Edit enrolment dialog
  gets a tick, "Keep this learner out when their turn comes" (`waiting_dialog`); the bulk edit to Suspended does the same.
  What the learner sees is about that course only (`path_reader::without_held`): in a locked order (under the lock, or waited for by a
  course that is, so the first one too) it keeps its place, **Locked** with "Ask your teacher" once its turn has come (`blocked` in the
  `api`); anywhere else it is left out, with its count, and the courses around it join up.
- **Uninstall** (`leftovers`): locks and path cohorts become plain Moodle ones; everybody stays in as they are.
- Every write goes through **Save** (top bar, Ctrl+S; enabled with unsaved edits or drift and no issues,
  otherwise greyed with the reason; `model/save.ts`): a preview, Moodle's confirm modal (with learners who lose access, or that they keep what a new lock would close),
  a revision with before/after per target, "Undo last save" and History. "See what changes" opens the review list
  (Now / After saving) one click away, not as a gate; the wizard's last screen saves the same way. Unsaved edits warn on
  leave (beforeunload). Sheets trap focus and return it to their opener. Deleting a path removes what it wrote (`local_flow_owned`).
- `\local_flow\api`: `student_graph`, `path_graph`, `paths_for_user` for other plugins (Mooblox later); never the reverse
  (rule test in `tests/rule_test.php`).

## Modules

| Namespace | Role |
|---|---|
| `model\` | `flow`, `step`, `gate`, `source`, `edge`: immutable value objects, scope course or path; no DB, no Moodle globals |
| `template\` | Pure starting shapes: `linear_path`, `any_order`, `sections_in_order`, `all_in_order`, `weekly` |
| `availability\` | `condition_mapper` per core condition, `reader` (JSON → gates + custom), `writer` (gates → JSON via core builders), `compiler` (section done, in order, relative dates) |
| `course\` | `course_port` (targets, current JSON + hash), `moodle_course_adapter` (modinfo) |
| `path\` | `completion_port` + adapter, `finished_when`, `enrolment_port` + cohort adapter, `course_gate` (`open_gate`, `lock_gate`, `gates`), `lock_enrolment`, `path_state` |
| `write\` | `planned_write`, `target_writer` + one writer per kind, `writer_registry` |
| `store\` | `flow_repository`, `revision_repository`, `owned_ledger` |
| `service\` | `planner` (model vs Moodle → planned writes, conflicts, impact), `applier`, `undo`, `drift` |
| `external\` | `get_flow`, `preview_flow`, `apply_flow`, `undo_flow`, `save_path`, `delete_path`, `search_courses`, `get_my_paths` |
| `api` | Facade for other plugins: `student_graph`, `path_graph`, `paths_for_user` |
| `editor/` | TS + Svelte Flow source of the editor, built into one lazy AMD module |

## Data flow

- **Course flow.** `flow.php` → `local_flow/boot` → `get_flow` → reader + store → model → edits or a quick start →
  `preview_flow` → planner → `apply_flow` → applier → writers → core → modinfo.
- **Path.** `paths.php` → wizard → template → model → `save_path` (flow tables only) → `preview_flow` → planner (per course:
  lock, dates, enrolment) → `apply_flow` → applier → writers → core. Reading: `path_state` joins the path with
  core course completion → "My paths" and `api::path_graph`.

## Patterns

Strategy + Registry (mappers, target writers, templates, course gates) · Ports and Adapters (course, completion, enrolment) ·
Repository · Command (editor edits, server undo) · Unit of Work (applier) · Facade (`api`) · Observer (drift).

## Consumer API (additive changes only)

```php
\local_flow\api::student_graph(int $courseid, int $userid): ?array; // null = free course
\local_flow\api::path_graph(int $pathid, int $userid): array;
\local_flow\api::paths_for_user(int $userid): array;             // [{id, name, done, total}]
```

Callers check `class_exists(\local_flow\api::class)`; no plugin declares a dependency.

## Editor library decision (P2 spike, 2026-12-16)

**Svelte Flow** (@xyflow/svelte 2.1, Svelte 5.61, dagre 3.1): 40 dagre-laid nodes, minified ES bundle 94 KB gz (+3 KB CSS)
vs React Flow 13.1 + React 19.3 at 168 KB gz for the same page. Headless, keyboard only: Tab focuses cards, Enter selects,
arrows move (10 px per press), and "C" on a card, Tab to another, Enter connects (aria-live announces it); 0 page errors.
Loaded by an AMD boot module that injects the ES module bundle (Vite app build with `preserveEntrySignatures`, not lib mode,
which skips whitespace minification). React Flow stays the fallback; nothing in the spike needed it.
