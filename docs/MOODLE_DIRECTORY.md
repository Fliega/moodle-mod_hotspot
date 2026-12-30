# Listing for the Moodle plugins directory

## Name

Interactive Hotspot

## Short summary

Clickable hotspots on images, PDF files, videos, audio and source code. A Moodle activity of its own that needs no H5P, with guided tours, questions, a self-test and a report. Imports H5P image hotspots.

## Description

Interactive Hotspot is a Moodle activity for explaining a file at the exact place. Upload a picture, a PDF, a video, a recording or a source file, put hotspots on it, and students click them to read, answer and practise. It is a standalone activity and does not need H5P.

### If you know H5P image hotspots

H5P image hotspots put information on one picture. Interactive Hotspot starts from the same idea and adds:

- More kinds of files: PDF files with many pages, video, audio and source code, not only pictures
- Two files side by side, for example an X-ray image before and after treatment, or a contract and its draft
- Areas and line ranges as well as points, sorted in coloured layers
- Guided tours, decision paths, and questions that come before the explanation
- A self-test in which students have to find the right place
- Private notes, a printable study sheet, and a seminar with a heatmap
- A report that shows on the file itself what was opened, skipped or not found

Existing H5P image hotspots can be imported, from activities of the course or from .h5p files. Each one becomes an Interactive Hotspot with its picture and texts, and the H5P original stays as it is.

### Examples

- Biology: label a heart, then let students find the left ventricle themselves
- Law: explain the clauses of a contract, page by page
- Programming: comment on lines of code and ask for the faulty one
- Languages and music: mark moments in a recording
- Engineering: lead a tour through the drawing of a machine

### What students can do

- Explore the pins in any order, or follow a guided tour that turns pages and moves the picture along
- Answer a question before the explanation opens
- Test themselves with "Test me": find the turbine, the clause or the faulty line, with three attempts and hints
- Follow a decision path in which each choice leads to another pin
- Add private pins with their own notes and print a study sheet with a picture of each place
- Search in the pins and in the text of PDF files

### What teachers can do

- Draw points, rectangles and polygons, mark lines of code, and group pins in coloured layers
- Lead a seminar: everybody places a pin without seeing the others, then a heatmap shows all of them
- Present in full screen with pointer and spotlight
- Share a link that opens one pin on the right page, for a forum post or slides
- See in the report which pins were opened, skipped, answered wrongly or not found
- Turn pins into quiz questions: multiple choice, numerical, short answer, and drag and drop onto image

### Accessibility

Every pin is also an entry in a list next to the file, so the activity can be used without seeing or clicking the picture. All functions, drawing included, work with the keyboard. The main pages pass the automatic checks for WCAG 2.2 AA. An audit by a person has not been done yet.

### Quick start

1. Install the plugin. There are no site settings.
2. Add the activity Interactive Hotspot to a course and upload a file.
3. Open Edit pins, draw on the file, and enter title and text.
4. Choose Preview to see the page of the students.

### Permissions

By default, students read pins, add private pins and take part in seminars. Teachers without editing rights see the report. Editing teachers and managers edit pins, lead seminars, import and export. Guests can read if the course allows it.

### Privacy and GDPR

The plugin stores which pins a student opened, the results of questions and self-tests, private pins and seminar pins. Private pins are visible to their owner only, the report shows no names, and seminar pins appear without names. The Moodle Privacy API is implemented with export and deletion. No data is sent to other servers, and no AI service is involved.

### Limits

- The activity has no grade. Export the pins to the question bank if you need grades.
- "Test me" is for practice, not for exams.
- Videos have to be uploaded. Links to video platforms are not supported.
- Scanned PDF files can be used, but their text cannot be searched.
- The Moodle App opens the activity in the browser.

## Tags

interactive image, image hotspot, PDF, H5P, interactive video, self-test, accessibility, source code

## Links

- Source code: https://github.com/Fliega/moodle-mod_hotspot
- Documentation: https://github.com/Fliega/moodle-mod_hotspot#readme
- Issue tracker: https://github.com/Fliega/moodle-mod_hotspot/issues
