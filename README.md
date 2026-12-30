# Interactive Hotspot for Moodle

Pins on images, PDF files, videos, recordings and source code. Learners explore them, follow a guided tour, or test
whether they can find the right place themselves.

[![CI](https://github.com/Fliega/moodle-mod_hotspot/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/Fliega/moodle-mod_hotspot/actions/workflows/ci.yml)
[![Release](https://img.shields.io/github/v/release/Fliega/moodle-mod_hotspot?include_prereleases&label=release)](https://github.com/Fliega/moodle-mod_hotspot/releases)
![Moodle 4.5 to 5.3](https://img.shields.io/badge/Moodle-4.5%20to%205.3-f98012)
[![License: GPL v3 or later](https://img.shields.io/badge/license-GPL--3.0--or--later-blue)](LICENSE)

[Features](#features) · [Compatibility](#compatibility) · [Installation](#installation) · [Usage](#usage) ·
[Changelog](CHANGELOG.md) · [Support](SUPPORT.md)

![Diagram of a steam power plant with five numbered pins, the list of pins on the left and the text of a pin on the right](docs/screenshots/explore.png)

## Overview

A diagram, a contract or a program is often easier to explain at the place itself than in a separate text. With this
activity a teacher uploads the file once, marks places on it and writes what matters there. A pin can hold formatted text,
pictures, formulas and a question that has to be answered before the text opens.

The same pins then serve several purposes: free exploration, a tour in a fixed order, a self-test in which learners have to
find the places, a printed study sheet, and questions for the question bank.

It is an activity of its own and does not need H5P. Existing H5P image hotspots can be imported.

The activity runs inside your Moodle site. It needs no other account and no AI service, and it loads nothing from other
servers.

## Features

**Files**

- Images with zoom, PDF files with all pages, videos, recordings, and source files with coloured syntax
- Two files side by side, with a slider or as an overlay for images and PDF files, and with pins that belong together
- A video or recording next to an image, a PDF file or a source file

![Two versions of a contract side by side with linked pins on the clause about liability](docs/screenshots/compare.png)

**For learners**

- Explore in any order, a guided tour that moves the file along, or a decision path with choices
- "Test me": find a place on the file, with three attempts, hints and a list of what to repeat
- Search in pins and in the text of PDF and source files; layers that can be switched on and off
- Private pins with notes and a mark such as *Exam key*
- Study sheet with a picture of each place, to print or save as PDF
- Everything works with the keyboard, and every pin is also in a list for screen readers

![Self-test in which the learner looks for the steam turbine](docs/screenshots/test-me.png)

**For teachers**

- Editor with points, rectangles, polygons and line ranges, layers, grid, undo, and numbers for exact places
- Questions before the text: one or several right answers, number with tolerance, word, or word with a pattern
- Seminar: everybody places a pin without seeing the others, then all pins appear as a heatmap
- Presentation in full screen with pointer and spotlight, and links that open one pin, page and zoom
- Report that shows on the file which pins were opened, skipped, answered wrongly or not found
- Export to the question bank as multiple choice, numerical, short answer, and drag and drop questions
- Import of H5P image hotspots from the course or from a file
- Completion by share of opened pins, groups, global search, course reset, backup and restore

![Editor with the diagram and the properties of the selected pin](docs/screenshots/editor.png)

## Compatibility

| | |
| --- | --- |
| Component | `mod_hotspot` |
| Install path | `mod/hotspot` |
| Moodle | 4.5 LTS to 5.3 LTS |
| PHP | 8.1 or later, as required by the Moodle release |
| Databases | PostgreSQL, MariaDB and MySQL 8.4 (tested) |
| Release | 1.0.2 (stable) |
| Dependencies | None. PDF.js is included. |

## Quality

| What | How much (version 1.0.3) |
| --- | --- |
| Unit tests | 79 tests with 275 checks, on Moodle 4.5 and 5.3, each with PostgreSQL, MariaDB and MySQL 8.4 |
| Browser tests | 18 scenarios with 330 steps, on Moodle 4.5 and 5.3, each in Chrome and Firefox |
| Accessibility | Automatic WCAG 2.2 AA checks of the main pages, within the browser tests |
| Trial with a full course | 60 learners, 811 pins, an image of 24 megapixels, a PDF file with 120 pages, 3000 lines of code |
| Speed in this trial | Pages open in 0.4 to 1.4 seconds; a search in all 120 pages takes 0.7 seconds |
| Access | Teacher, tutor of one group, tutor without a group, learner and visitor |
| Appearance | Pages looked at from 390 to 1920 pixels wide, in light and dark mode |
| Failures | Server not reachable, a save refused with error 503, server without an answer, session ended while a note was written |

The trial with a full course and its times are from version 1.0.0. Not tested: Safari (only its engine WebKit was tried on the
pages of learners), real phones and tablets, a screen reader used by a person, and a full class at the same moment.
The figures come from a test site and do not replace a trial on your own site. The [test plan](docs/TEST_PLAN.md) describes
the cases and the test data.

## Installation

1. Download the ZIP file from the [releases page](https://github.com/Fliega/moodle-mod_hotspot/releases) and upload it
   under *Site administration > Plugins > Install plugins*. Alternatively, copy the plugin to `mod/hotspot`
   (`public/mod/hotspot` in Moodle 5.1 and later).
2. Open *Site administration > Notifications* and complete the installation.

There are no site settings.

## Usage

1. Add the activity *Interactive Hotspot* to a course and upload a file. The kind of file is recognised automatically.
2. Open *Edit pins*, choose a shape and draw it on the file. Enter title and text, and a question if you want one.
3. Put the pins in the order of the tour and group them in layers.
4. Choose *Preview* to see what learners see.
5. Later, open *Report* for the figures, or *Export to question bank* to use the pins in a quiz.

To move H5P image hotspots, open *Import H5P image hotspots* in the navigation of the course. The H5P activities are not
changed.

![Report with a heatmap on the diagram and a table with figures for each pin](docs/screenshots/report.png)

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

## Support and contributing

- Questions, bug reports and feature requests: [SUPPORT.md](SUPPORT.md)
- Security problems: [SECURITY.md](SECURITY.md)
- Development and pull requests: [CONTRIBUTING.md](CONTRIBUTING.md)
- Version history: [CHANGELOG.md](CHANGELOG.md)
- Notes on upgrades: [UPGRADING.md](UPGRADING.md)

## License

Copyright 2026 [Fliega](http://fliega.com). Licensed under the [GNU General Public License v3 or
later](LICENSE). PDF.js is included under the Apache License 2.0. Provided without warranty; use at your own risk.
