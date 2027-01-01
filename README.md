<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/hero-dark.svg"><img src="docs/images/hero-light.svg" width="100%" alt="Interactive Hotspot. A volcano cut open, with four numbered pins. The crater is open and explained; the side vent was not found in three attempts of the self-test."></picture>

<p align="center">
<a href="https://github.com/Fliega/moodle-mod_hotspot/releases"><img src="docs/images/button-download.svg" width="124" alt="Download"></a>
<a href="docs/reference.md"><img src="docs/images/button-reference.svg" width="144" alt="All functions"></a>
</p>

Interactive Hotspot is a Moodle activity for things that are easier to explain at the place itself. You upload one file, mark
places on it and write what matters there. Learners open the pins in any order, follow them as a tour, or are asked to find
them: three attempts, with a hint if you wrote one.

| You upload | A pin can sit on |
|---|---|
| a picture | a point, a rectangle or a polygon, with zoom |
| a PDF file | any of its pages |
| a video or a recording | a stretch of time |
| a source file | a range of lines, in coloured code |

Two of them can stand side by side, such as the old and the new version of a contract.

<table>
<tr>
<td width="55%" valign="top"><img src="docs/screenshots/report.png" alt="Report on a diagram of a power plant: how many learners opened each pin, how many did not, and what was not found in the self-test"></td>
<td width="45%" valign="top">

**The report shows what was skipped**

In this example, 27 of 28 learners opened the steam boiler, but only 7 the feed pump. Other views show wrong answers, and
places that were not found in the self-test.

No learner is named.

</td>
</tr>
</table>

<details>
<summary><b>One set of pins, used again</b>: seminar, slides, study sheet, quiz questions</summary>

<br>

In a seminar, everybody places a pin without seeing the others, and then all pins appear as a heatmap. For the lecture there is
a full screen with a pointer and a spotlight. Learners can print a study sheet with a picture of each place, and add private
pins. The export to the question bank makes multiple choice, numerical, short answer, and drag and drop questions.

</details>

<details>
<summary><b>Do you need H5P?</b> No, but you can bring your H5P image hotspots along.</summary>

<br>

This is an activity of its own, not an extension of H5P. *Import H5P image hotspots* in the navigation of the course copies them;
the H5P activities stay as they are.

</details>

<details>
<summary><b>Limits</b>: no grade, no YouTube, not for exams</summary>

<br>

- The activity has no grade. For grades, export the pins to the question bank.
- "Test me" is for practice. Pins that are visible in the other modes can be looked up there.
- Videos have to be uploaded. Those of other platforms cannot be used.
- Up to 500 pins in an activity. Scanned PDF pages without text recognition cannot be searched.
- The Moodle App opens the activity in the browser.

</details>

## Quality

<details>
<summary>108 unit tests, and a course with 60 learners and 811 pins. Not tried on Safari, real phones or with a full class at once.</summary>

<br>

| What | How much (version 1.0.4; rows marked * are from 1.0.3) |
|---|---|
| Unit tests | 108 tests with 373 checks, Moodle 4.5 and 5.3, each with PostgreSQL and MariaDB |
| Browser tests | 21 scenarios with 398 steps in Chrome on Moodle 4.5 and 5.3, with accessibility checks (WCAG 2.2 AA); in Firefox with version 1.0.3 |
| JavaScript tests | 36 tests in Node.js 22: ended login, lost answers, double clicks |
| Full course (measured with 1.0.0) | 60 learners, 811 pins, a picture of 24 megapixels, a PDF file with 120 pages, 3000 lines of code; pages open in 0.4 to 1.4 seconds |
| Access * | teacher, tutor of one group, tutor without a group, learner, visitor |
| Outages * | server not reachable, silent or answering 503; session ended while a note was written |
| Appearance * | 390 to 1920 pixels wide, light and dark |

Of Safari, only its engine WebKit was tried, on the pages of learners. Not tested: real phones and tablets, a screen reader used
by a person, a full class at the same moment. The [test plan](docs/TEST_PLAN.md) lets you check it on your own site.

</details>

**Install** (Moodle 4.5 to 5.3): upload the [ZIP](https://github.com/Fliega/moodle-mod_hotspot/releases) under *Site administration > Plugins > Install plugins*, or copy it to
`mod/hotspot`, from Moodle 5.1 `public/mod/hotspot`. There are no settings, no accounts and no calls to other servers.

---

[Reference](docs/reference.md) | [Changes](CHANGELOG.md) | [Help](SUPPORT.md) | [Security](SECURITY.md) | [Contribute](CONTRIBUTING.md) | GPL v3 or later, by [Fliega](http://fliega.com), no warranty
