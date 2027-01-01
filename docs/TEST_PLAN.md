# Test plan

Tester: ______  Date: ______  Plugin version: ______  Moodle: ______  PHP: ______  Database: ______  Browser: ______

Copy this file before you tick anything. The numbers of the cases stay the same; new cases get new numbers.

## Setup

- A test site with Moodle 4.5 to 5.3 on PostgreSQL, MariaDB or MySQL. Never use a production site: the script below creates accounts.
- *Site administration > Development > Debugging*: level DEVELOPER, messages displayed.
- Course completion and the filter MathJax switched on.

```bash
php mod/hotspot/tests/fixtures/real_course.php --learners=60 --password='choose one'
```

In Moodle 5.1 and later the path starts with `public/`. The script prints the addresses and names. It is only in the
repository, not in the ZIP file of a release. Each run creates another course: SPOT1, SPOT2 and so on.

## Test data

`N` stands for the number of the course, for example `spot1teacher` in the course SPOT1.

| What | Details |
|---|---|
| "Power plant" | Image of 6000 x 4000 pixels, 40 rectangles in 5 layers, one of them with an Arabic name; completion at 60 % |
| "Lecture notes" | PDF file with 120 pages and 240 pins, two on each page |
| "Control program" | Python file with 3000 lines and 30 pins |
| "At the limit" | 500 pins on one drawing |
| "Seminar question" | Seminar with separate groups |
| `spotNteacher` | Teacher who edits |
| `spotNtutor` | Teacher who does not edit, member of Group 1 |
| `spotNnogroup` | Teacher who does not edit, in no group |
| `spotN1` to `spotN60` | Learners, ten in each of the groups 1 to 6, with progress and some private pins |

Files for new activities are in `tests/fixtures`:

| File | Use |
|---|---|
| `cycle.svg`, `cycle_after.svg` | Drawing of a steam cycle before and after a change |
| `contract.pdf`, `contract_draft.pdf` | Contract with 3 pages and its draft with 2 pages, clause 2 differs |
| `buffer.py`, `buffer_fixed.py` | Program with an unprotected write and its correction |
| `heart.wav`, `talk.vtt` | Recording and captions |
| `hotspots.h5p`, `other.h5p` | Package with image hotspots, and a package of another type |

## Automatic tests

From the Moodle root, after setting up PHPUnit and Behat:

```bash
vendor/bin/phpunit --testsuite mod_hotspot_testsuite
vendor/bin/phpunit --testsuite mod_hotspot_testsuite --filter test_locked_pin
php admin/tool/behat/cli/run.php --tags=@mod_hotspot
php admin/tool/behat/cli/run.php --tags=@mod_hotspot --name="A decision path leads to different ends"
```

The JavaScript tests run in the folder of the plugin with Node 22.15 or newer, without Moodle:

```bash
node --test 'tests/js/*.test.mjs'
```

| Tests | What they cover |
|---|---|
| `tests/*_test.php` | Services, rights, groups, completion, import, export, backup of edited files |
| `tests/js` | Viewer, editor, seminar and export when the server refuses, hangs or is down, and when the login has ended |
| `tests/behat` | Pages in a browser. `login.feature` ends the session on the page |

All tests pass without skipped tests. On Moodle 5.3, PHPUnit reports deprecations about annotations in comments. Moodle 4.5 still
needs these annotations. Style checks run with `moodle-plugin-ci`, as in `.github/workflows/ci.yml`.

## Short round (about 15 minutes)

- [ ] TP-01 Add an activity with `cycle.svg`. The editor opens the drawing without an error.
- [ ] TP-02 Draw a rectangle on the boiler, enter title and text, save. The pin is on the drawing and in the list.
- [ ] TP-03 Add a pin with the question "Which part turns?" and the word `turbine`. As a learner, the text opens only after the
      right word.
- [ ] TP-04 As a learner, open *Guided tour* and go through all steps.
- [ ] TP-05 Open *Test me*, choose a wrong place, then the right one. The result lists both.
- [ ] TP-06 Add a private pin, reload the page, delete it.
- [ ] TP-07 Open the study sheet. Each pin has a picture of its place.
- [ ] TP-08 Open "Lecture notes", enter page 120, search for `line 7 of page 88` and open the result.
- [ ] TP-09 As teacher, open the report of "Power plant". Figures are on the drawing and in the table.
- [ ] TP-10 Export five pins to the question bank and preview one question.
- [ ] TP-11 Import `hotspots.h5p`. The new activity has the picture and its pins.
- [ ] TP-12 Open "Power plant" on a phone, or with a window 390 pixels wide. Nothing is cut off, two fingers zoom.

## Files

- [ ] TP-20 PDF file: next page, previous page, page number, zoom to 200 % and back. Pins stay on their place. *Automatic: files.feature*
- [ ] TP-21 A PDF file opens at the top of page 1 at widths of 390, 768, 1366 and 1920 pixels.
- [ ] TP-22 `contract.pdf` with `contract_draft.pdf`: side by side, slider, overlay. With *Move both files together* the second file
      follows. Page 3 has no partner in the draft and shows no error.
- [ ] TP-23 Linked pins: *Show on the other file* opens the partner.
- [ ] TP-24 Video with a pin from second 1 to 3: the pin appears only then. The list jumps to the second. Captions can be switched on.
- [ ] TP-25 `heart.wav` next to `buffer.py`: a tour moves through both.
- [ ] TP-26 `buffer.py`: lines 8 to 10 are marked, and the text `<script>` in line 18 is shown as text.
- [ ] TP-27 Save the settings without a file. The page says that a file is missing, and there is no error.
- [ ] TP-28 Upload a file of a kind that cannot be used, such as `.zip`. The form refuses it with a reason.
- [ ] TP-29 Replace the file of an activity with pins. The pins stay and can be moved.
- [ ] TP-30 A narrow rectangle around one line of text: the number stands beside the line and does not cover it. On squares it stands
      in the middle.
- [ ] TP-31 Give "Power plant" the file `buffer.py` instead of its image, open it as a learner, then put the image back. The page opens
      with all pins each time, and every pin can be moved in the editor. (Automatic: `changes_test.php`)
- [ ] TP-32 Delete the video file of an activity on the server. The page says that the file cannot be shown, and the texts of the pins
      can be read. (Automatic: `viewer.test.mjs`)
- [ ] TP-33 Slow the network down so much that a video needs 20 seconds. The page opens after 15 seconds, and pins appear at their time
      once the video is there. (Automatic: `viewer.test.mjs`)

## Learner

- [ ] TP-40 Switch layers off and on. Pins, list and tour follow.
- [ ] TP-41 Search for `conden`: only the condenser is left. Search for a word that does not exist: "Nothing found."
- [ ] TP-42 Page source and answers of the server contain neither the text nor the solution of a pin with an open question.
      *Automatic: test_locked_pin*
- [ ] TP-43 Number with tolerance: 0.42 plus or minus 0.01 accepts `0.42`, `0,43` and refuses `0.44`.
- [ ] TP-44 Three wrong places in *Test me*: the right place is shown and the pin is listed under "Look at these again".
- [ ] TP-45 *Test me* close to the area: "Very close. Try again."
- [ ] TP-46 Decision path: each choice leads to its pin, *Start again* leads to the first one. *Automatic: learner.feature*
- [ ] TP-47 Private pin only with the keyboard: Enter on the button, arrow keys, Enter, text, Save. *Automatic: learner.feature*
- [ ] TP-48 A private pin with the title `My <b>zebra</b> & more` shows exactly these characters, also in the question before it is
      deleted.
- [ ] TP-49 Another learner and the teacher do not find this pin, not even in the page source.
- [ ] TP-50 *Copy link* on page 88 with zoom. The link opens the same page, pin and zoom for somebody else.
- [ ] TP-51 The activity is completed when 60 % of the pins were opened, not before.
- [ ] TP-52 Study sheet: a pin with an open question shows the request to answer it, not its text. Print preview shows no buttons.
- [ ] TP-53 *Test me*, double click on *Next* after each answer. Every pin is asked once. (Automatic: `viewer.test.mjs`)
- [ ] TP-54 Names `i<n`, `List<String>`, `A & B` and `<img src=x>` for pins: complete in the list, in the text, on the study sheet and in
      the report. (Automatic: `changes_test.php`)
- [ ] TP-55 Seminar in two windows. The teacher starts a new round: the learner's old point is gone after *Refresh*, and a new one can be
      placed. (Automatic: `viewer.test.mjs`)

## Teacher who edits

- [ ] TP-60 Draw a point, a rectangle and a polygon with the mouse, then with the keyboard.
- [ ] TP-61 Move a pin and a corner. Undo and redo bring both states back.
- [ ] TP-62 Change a text and open another pin without saving. The page asks before the text is discarded.
- [ ] TP-63 Delete a layer. Its pins stay. *Automatic: teacher.feature*
- [ ] TP-64 Delete a pin that is linked, part of a decision and answered by learners. Nothing points to it afterwards.
- [ ] TP-65 Change the order of the tour with the buttons in the list. The numbers on the file follow.
- [ ] TP-66 Seminar: learners do not see pins of others. After *Show results* all see the heatmap. *New round* asks first.
- [ ] TP-67 Present: full screen, pointer, spotlight, Escape.
- [ ] TP-68 Export all 40 pins of "Power plant" and all 240 of "Lecture notes". The number of questions is shown, and a quiz can use
      them.
- [ ] TP-69 Import `other.h5p`. The page names the package and says why it was left out.
- [ ] TP-70 Duplicate the activity, back it up and restore it in another course. Pins, links, choices, layers and files are there.
      Without user data, no private pins are.
- [ ] TP-71 Reset the course with the option for this activity. Progress and private pins are gone, the teacher's pins stay.
- [ ] TP-72 Completion at 100 %, a learner has opened all pins but one. Delete this one: the activity is complete for the learner.
      (Automatic: `changes_test.php`)
- [ ] TP-73 Import an H5P package whose image is a `.bmp` file. It is refused with a reason, and the course has no new activity.
      (Automatic: `exchange_test.php`)
- [ ] TP-74 Export a pin with the title `p<0.05` and a text of three lines from the plain text area. The question has the whole name and
      three lines. (Automatic: `exchange_test.php`)
- [ ] TP-75 Unpack a backup, write words instead of numbers into `hotspot.xml`, pack and restore it. The copy opens. (Automatic:
      `restore_test.php`)

## Roles and access

- [ ] TP-80 `spotNtutor` sees 10 learners in the report of "Seminar question", `spotNnogroup` sees 0, `spotNteacher` sees 60.
- [ ] TP-81 `spotNtutor` opens `workspace.php`, `questions.php` and `importer.php` by address: refused.
- [ ] TP-82 A learner opens `report.php` and `workspace.php` by address: refused.
- [ ] TP-83 A guest reads the pins if the course allows guests. There are no buttons for private pins, and nothing is recorded.
      *Automatic: test_guest*
- [ ] TP-84 Somebody without access to the course is sent to the enrolment page.
- [ ] TP-85 Hide the activity. Learners cannot open it, its files or its services.
- [ ] TP-86 Export and delete the data of a learner under *Privacy and policies*. *Automatic: module_test.php*

## Failures

Use the developer tools of the browser to block requests or to switch the network off.

- [ ] TP-90 Write a private pin, switch the network off, save. "No connection" appears and the text stays. Switch it on and save: there
      is exactly one pin. *Automatic: learner.feature*
- [ ] TP-91 The server accepts the request but does not answer. After 30 seconds the same message appears, and *Save* can be pressed again.
      *Automatic: viewer.test.mjs*
- [ ] TP-92 Write a private pin, log out in another tab, save. "Your login has ended" appears at the top of the
      window, also when the page is scrolled, and the text stays. Log in again in the other tab and save: there is exactly one pin. The
      same with a pin in the editor. *Automatic: login.feature*
- [ ] TP-93 Open pins without a network. The texts that are already loaded can be read, and a note says that progress is not saved.
- [ ] TP-105 Empty the browser cache, open the activity and switch the network off while the page is still loading. "No connection" appears.
  Switch it on and load the page again: pins, private pins and "Test me" work. Case of version 1.0.2.
- [ ] TP-94 A PDF file that is damaged: the page says that the file cannot be shown, and the texts of the pins can be read.
- [ ] TP-95 The same as TP-92, but somebody else logs in in the other tab. The pin is not saved in the name of this person.
      (Automatic: `viewer.test.mjs`)
- [ ] TP-96 Two teachers have the editor open. One deletes a pin, the other then deletes it as well: no error. (Automatic:
      `studio.test.mjs`)
- [ ] TP-97 Switch the network off, press *Undo*. A message appears. Switch it on and press *Undo* again: the step is undone.
- [ ] TP-98 Log out in another tab, then press *Cancel* on the pages for import and export and log in. The same page of the same course
      or activity opens. *Automatic: login.feature*

- [ ] TP-106 Change the title of a pin in the editor, switch the network off and press *Save changes*. "No connection" appears and the
      title stays in the form. Switch the network on and press *Save changes* again: the pin has the new title. Case of version 1.0.3.
      *Automatic: teacher.feature*

## Display

- [ ] TP-100 All pages at 390, 768, 1366 and 1920 pixels: no text is cut off, no page scrolls sideways.
- [ ] TP-107 At 390 pixels, choose "Part 40" at the end of the list: its text is in view without scrolling. The same in the editor with
      its form, and with *Add private pin* after the place is chosen. Case of version 1.0.3. *Automatic: learner.feature*
- [ ] TP-108 At 390 pixels, choose a wrong place in *Test me*: "Not here. Try again." is in view together with the file. After *Next*,
      the new task above the file is in view. Case of version 1.0.3. *Automatic: learner.feature*
- [ ] TP-101 Dark mode in Moodle 5.3: texts, buttons and numbers are readable.
- [ ] TP-102 Tab through the whole page. The focus is always visible and never stuck in the file.
- [ ] TP-103 Reduced motion in the operating system: the tour jumps instead of gliding.
- [ ] TP-104 A screen reader reads the number, title and state of each pin, and tells the result of an answer.

## Trial with a full course

Create the course as described above with 60 learners. Go through these steps as each role and look at the browser console and
the log of the web server at the same time. There must be no error.

1. Learner: open all five activities, follow a tour on "Lecture notes", search in the file, open ten pins, use *Test me*.
2. Teacher: open the editor and the report of each activity, create the study sheets for 40 and 240 pins, export both.
3. Tutor with and without a group: open the seminar and its report.
4. Repeat step 1 at a width of 390 pixels.

Limits: a page is ready within 3 seconds, a study sheet with 240 pictures within 20 seconds, and the number of database queries does
not grow with the number of pins or learners.

| Measured with version 1.0.0 on 2026-12-30 | Moodle 4.5 | Moodle 5.3 |
|---|---|---|
| Learner opens an activity (30 to 500 pins) | 0.6 to 1.1 s | 0.6 to 1.3 s |
| The same at 390 pixels | 0.4 to 1.2 s | 0.4 to 1.4 s |
| Teacher opens an editor | 0.5 to 1.2 s | 0.6 to 1.1 s |
| Study sheet with 240 pictures | 5.5 s | 5.8 s |
| Search in 120 pages | 0.7 s | 0.7 s |
| Database reads for all pins of a page (30 to 500 pins) | 13 to 23 | 13 to 23 |
| Database reads for the report (60 learners) | 7 to 9 | 7 to 9 |
| Data for a page with 500 pins | 158 KB | 158 KB |

Measured in Chrome 156 on a laptop with the web server and PostgreSQL in containers.

## Tracing a problem

| What you see | Where to look |
|---|---|
| The page stays empty or says "not ready" | Browser console. After an update, purge the caches of Moodle. |
| A PDF file is not shown | Network tab: `pdf.worker.min.js` has to arrive with status 200. Try the file in another PDF viewer. |
| A pin is missing for learners | Is its layer switched off, is the seminar still closed, or does the pin belong to another file? |
| Progress is missing | Only enrolled people with `mod/hotspot:participate` are counted. Teachers and guests are not. |
| Wrong figures in the report | Table `hotspot_telemetry`: one row for each pin, person and `status` |
| A place looks wrong | Table `hotspot_pins`, column `geometry`: numbers from 0 to 1, measured from the top left corner |

A bug report needs the versions of plugin, Moodle, PHP, database and browser, the kind of file, the steps, and the text of the
console. Attach the file only if it holds no personal data.
