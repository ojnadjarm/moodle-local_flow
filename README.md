# Path flow (`local_flow`)

A Moodle plugin that lets a course creator draw how learners move:

- **Inside a course**: what unlocks what, and when. Path flow writes real Moodle restrictions from the drawing.
- **Across courses**: a path of courses in order, "after this course is finished", start and end dates. Path flow sets up
  course completion, enrolment of a group of people and course dates, and shows learners a "My paths" page.

It hides the Moodle settings behind a 4-screen wizard and a visual editor, shows a review of every change before it is
applied, keeps an undo history, and never removes rules made by hand.

In this version the order of courses in a path is guidance ("Up next", "Later"): a learner can still open any course.

- Moodle 5.0 or later. Type `local`, installs to `local/flow`.
- Other plugins can read paths and course flows through `\local_flow\api` (see ARCHITECTURE.md).

## Install

Copy this folder to `local/flow` in your Moodle and visit Site administration, Notifications.

## Try it

`php local/flow/cli/fixture.php` builds a demo category with courses, users and a group of people; `cli/reset.php` starts it
again. What to try, as which user, and how to do it all with the keyboard: [testing-instructions.md](testing-instructions.md).

## Develop

- Editor source: `editor/` (TypeScript, Svelte 5, Svelte Flow). `npm ci && npm run build` writes `dist/editor.js` and
  `dist/editor.css`.
- Tests: PHPUnit (`tests/`), Behat (`tests/behat/`), vitest (`editor/`), and two end-to-end journeys in `editor/e2e/`
  (`npm run e2e` against a site with the demo; `LF_BASE_URL`, and `LF_RESET` set to the reset command to start clean).

## License

GNU GPL v3 or later. Third-party libraries bundled in the editor: see `thirdpartylibs.xml`.
