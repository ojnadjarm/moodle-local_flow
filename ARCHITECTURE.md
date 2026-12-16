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
