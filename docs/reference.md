# Interactive Hotspot: reference

## Features

**Files**

- Images with zoom, PDF files with all pages, videos, recordings, and source files with coloured syntax
- Two files side by side, with a slider or as an overlay for images and PDF files, and with pins that belong together
- A video or recording next to an image, a PDF file or a source file

![Two versions of a contract side by side with linked pins on the clause about liability](screenshots/compare.png)

**For learners**

- Explore in any order, a guided tour that moves the file along, or a decision path with choices
- "Test me": find a place on the file, with three attempts, hints and a list of what to repeat
- Search in pins and in the text of PDF and source files; layers that can be switched on and off
- Private pins with notes and a mark such as *Exam key*
- Study sheet with a picture of each place, to print or save as PDF
- Everything works with the keyboard, and every pin is also in a list for screen readers

![Self-test in which the learner looks for the steam turbine](screenshots/test-me.png)

**For teachers**

- Editor with points, rectangles, polygons and line ranges, layers, grid, undo, and numbers for exact places
- Questions before the text: one or several right answers, number with tolerance, word, or word with a pattern
- Seminar: everybody places a pin without seeing the others, then all pins appear as a heatmap
- Presentation in full screen with pointer and spotlight, and links that open one pin, page and zoom
- Report that shows on the file which pins were opened, skipped, answered wrongly or not found
- Export to the question bank as multiple choice, numerical, short answer, and drag and drop questions
- Import of H5P image hotspots from the course or from a file
- Completion by share of opened pins, groups, global search, course reset, backup and restore

![Editor with the diagram and the properties of the selected pin](screenshots/editor.png)

## Compatibility

| | |
| --- | --- |
| Component | `mod_hotspot` |
| Install path | `mod/hotspot` |
| Moodle | 4.5 LTS to 5.3 LTS |
| PHP | 8.1 or later, as required by the Moodle release |
| Databases | PostgreSQL, MariaDB and MySQL 8.4 (tested) |
| Release | 1.0.3 (stable) |
| Dependencies | None. PDF.js is included. |

## Usage

1. Add the activity *Interactive Hotspot* to a course and upload a file. The kind of file is recognised automatically.
2. Open *Edit pins*, choose a shape and draw it on the file. Enter title and text, and a question if you want one.
3. Put the pins in the order of the tour and group them in layers.
4. Choose *Preview* to see what learners see.
5. Later, open *Report* for the figures, or *Export to question bank* to use the pins in a quiz.

To move H5P image hotspots, open *Import H5P image hotspots* in the navigation of the course. The H5P activities are not
changed.

![Report with a heatmap on the diagram and a table with figures for each pin](screenshots/report.png)

## Capabilities

| Capability | Default roles | Purpose |
| --- | --- | --- |
| `mod/hotspot:addinstance` | Editing teacher, manager | Add the activity and import H5P packages |
| `mod/hotspot:view` | Everybody, guests included | Open the activity |
| `mod/hotspot:participate` | Student | Private pins, seminar, own progress |
| `mod/hotspot:managepins` | Editing teacher, manager | Edit pins, layers and tours, lead seminars |
| `mod/hotspot:viewanalytics` | Teacher, editing teacher, manager | View the report |

The export also needs the right to add questions in the chosen category.

## Security and privacy

- Answers are checked on the server. The text and the right answer of a pin with a question reach the browser only after the
  question was answered.
- "Test me" is for practice. Pins that are visible in the other modes can be looked up there, so do not use it as an exam.
- Private pins are visible to their owner only. The report has no names. Seminar pins are shown without names and only after
  the teacher opens the results.
- With separate groups, tutors without access to all groups see the figures of their own groups.
- The Privacy API is implemented with export and deletion for private pins, seminar pins and progress.
- The plugin sends no data to other servers.

## Known limitations

- The activity is a resource and has no grade. For grades, export the pins to the question bank.
- Up to 500 pins, 30 layers, and 200 private pins for each learner. Source files can have up to 500 KB and show up to 5000
  lines.
- The search in the file needs PDF files with real text. Scanned pages without text recognition cannot be searched.
- Videos have to be uploaded. Videos of other platforms cannot be used.
- Questions with a pattern are left out of the export, and drag and drop questions need at least two pins on the same image or page.
- The Moodle App opens the activity in the browser.
