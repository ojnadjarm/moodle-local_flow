# Testing Path flow

Path flow lets a teacher put a course's sections and activities in order, and a manager put courses in order for a
cohort. Everything it writes is plain Moodle (restrictions, completion, cohort enrolments, course dates), shown first in a review.

## 1. Set up the demo (2 minutes)

On a Moodle 5.x site with the plugin installed, as the web server user:

```
php local/flow/cli/fixture.php
```

It creates a "Path flow demo" category with 6 courses, 8 users and the cohort "New starters", and prints the URLs to
start from. It never touches other courses and is safe to run again. Every demo user has the password `Flowdemo-2026!`.

| User | Who | What they test |
|---|---|---|
| `lf_teacher` | Editing teacher of every demo course | A course's own flow |
| `lf_manager` | Manager of the demo category | Paths of courses |
| `lf_learner1` … `lf_learner6` | Members of "New starters" | What learners see |

The courses start in the states a real site has:

| Course | Starting state |
|---|---|
| Welcome week | 5 sections, a quiz, an assignment; one hand-made rule on "Deep dive", one activity nobody can mark done ("Team photos"), one rule pointing at a deleted activity ("Wrap-up notes") |
| Onboarding 1 | Completion tracking off |
| Onboarding 2 | Activities have completion conditions, no course completion criteria |
| Onboarding 3 | No activity has completion conditions |
| Onboarding 4 | Its own course completion criteria (a date) |
| Onboarding 5 | Course completion criteria, and a learner already has progress |

## 2. A course's own flow (teacher, 5 minutes)

1. Log in as `lf_teacher`, open **Welcome week**, then the **Path flow** tab.
2. The step list shows what Moodle has now: the hand-made rule on "Deep dive" is kept as it is, "Team photos" links to
   **Set completion** in its own settings (Path flow never changes it), "Wrap-up notes" says what is broken.
3. The editor is ready at once: the line under the header reads "No order set". Pick **Check-in**, add **Start here** under
   "After" (or pick a shortcut under **Help**, `?`). The line turns to "Order set". "Until then" chooses greyed (default) or hidden.
   On the canvas, drag from one card to another to link them, or press `C` on a card and `Enter` on another.
   A section link waits for every activity in that section with completion tracking; one with none holds nothing back.
4. **Save** (top bar, or Ctrl+S) writes the edits after one confirm; it is greyed, with the reason as a tooltip, when
   nothing is unsaved or something needs fixing. **See what changes** lists every change in Moodle words first.
5. Log in as `lf_learner1` in another browser: the course page shows the restrictions core shows.
6. Back as the teacher, **Undo last save** puts every restriction back exactly as it was.

## 3. A path of courses (manager, 5 minutes)

1. Log in as `lf_manager` and open **Paths** (the fixture prints the URL; it is also a tab of the category's page).
2. **New path** opens the wizard:
   - name it and keep **One after another**;
   - search "Onboarding" and add the 5 Onboarding courses; drag or use the arrows to order them;
   - **Finished when**, per course: **Course completion** where the course has criteria (Onboarding 4 and 5), else
     **These activities**, listing only activities with completion conditions, each with its condition in words; the
     others are greyed with a **Set completion** link. Path flow never changes completion settings, so Onboarding 1 and 3
     are flagged: nothing in Moodle can finish them yet. **Back**, and take Onboarding 1 and 3 out;
   - **Who**: **Pick a cohort**, "New starters" (or **Create a cohort** from people you add); **Next course**: Open, **Hidden until the previous course is finished** (default) or
     **Not enrolled until the previous course is finished**, with a preview of what a learner sees; dates are optional.
3. **Save** writes the path after one confirm; **See what changes** shows, course by course, the enrolment of
   "New starters" and the lock first.
4. The editor opens on the path: courses in order, each "After" the previous one.

## 4. What learners see (learner, 3 minutes)

1. Log in as `lf_learner1`: **My paths** is in the top navigation (users in no path do not get it).
2. The first course is **Up next** with a **Continue** button; the others are **Locked**, with the course they come after.
   They are not in the learner's My courses and their links do not open (with **Open**, they are **Later** and open).
3. Finish the first course as Moodle defines it. At once, it is **Done**, the next one is **Up next**, opens and appears in
   My courses, and the learner gets a "course opened" notification.

## 5. Keyboard only

Every screen works without a mouse: `Tab` through the step list, the inspector and the wizard; on the canvas, focus a card and
use the arrow keys to move it (`Shift` for bigger steps), `C` then `Enter` on another card to link them, `Escape` to cancel.
Changes are announced to screen readers.

## 6. Start again

```
php local/flow/cli/reset.php
```

Deletes the demo's paths and courses (only inside the demo category, with their recycle bin copies) and builds them again.
Users and "New starters" stay.
