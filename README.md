# Path flow (`local_flow`)

A Moodle plugin that lets a course creator draw how learners move:

- **Inside a course**: what unlocks what, and when. Path flow writes real Moodle restrictions from the drawing.
- **Across courses**: a path of courses in order, "after this course is finished", start and end dates. Path flow enrols a
  cohort, holds the next course back, and shows learners a "My paths" page.

It hides the Moodle settings behind a 4-screen wizard and a visual editor, shows a review of every change before it is
applied, keeps an undo history, and never removes rules made by hand.

A course on a path stays hidden from the learner until the one before it is finished; **Next course: Open** makes the order
a suggestion instead. Path flow never changes completion settings: it reads what Moodle already has.

- Moodle 5.0 or later. Type `local`, installs to `local/flow`.
- Other plugins can read paths and course flows through `\local_flow\api` (see ARCHITECTURE.md).

## Install

Site administration, Plugins, Install plugins: drop the zip there. Or copy the folder to `local/flow` (`public/local/flow` from
Moodle 5.1) and visit Site administration, Notifications.

## Your first path

1. Have two courses where something can be finished: course completion criteria, or activities with completion conditions.
2. **Site administration, Courses, Path flow: paths of courses**, then **New path**. A category has the same page under **Paths**.
3. Name it, add the courses in order, keep what finishes each one, pick or create the cohort that takes it, **Save**.
4. A member of the cohort now has **My paths** in the top menu, with the first course **Up next** and the rest **Locked**.

Inside one course, the order of sections and activities is in the course's **Path flow** tab.

## Try it

`php local/flow/cli/fixture.php` (from `public/` since Moodle 5.1) builds a demo category with courses, users and a cohort; `cli/reset.php` starts it
again. What to try, as which user, and how to do it all with the keyboard: `testing-instructions.md` in the source repository.

## Develop

- Editor source: `editor/` (TypeScript, Svelte 5, Svelte Flow). `npm ci && npm run build` writes `dist/editor.js` and
  `dist/editor.css`.
- Tests: PHPUnit (`tests/`), Behat (`tests/behat/`), vitest (`editor/`), and two end-to-end journeys in `editor/e2e/`
  (`npm run e2e` against a site with the demo; `LF_BASE_URL`, and `LF_RESET` set to the reset command to start clean).

## License

GNU GPL v3 or later. Third-party libraries bundled in the editor: see `thirdpartylibs.xml`.
