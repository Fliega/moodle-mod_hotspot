# Listing for the Moodle plugins directory

## Name

Interactive Hotspot

## Short summary

Interactive images, PDF files, videos and source code for Moodle 4.5 to 5.3: add hotspots with text and questions, guided tours, a self-test and a report. Imports H5P image hotspots and exports to the question bank.

## Description

### Explain things where they are

A labelled diagram, a clause in a contract, a line in a program: many explanations belong to a place. Interactive Hotspot lets teachers upload the file once and put pins on it. A click opens the explanation, with formatted text, pictures and formulas.

It works with images, PDF files with many pages, videos, audio recordings and source code. Two files can stand side by side, for example an X-ray image before and after treatment, or a contract and its draft.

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

### Moving from H5P image hotspots

The import reads H5P image hotspots from activities of the course or from .h5p files. Each package becomes an Interactive Hotspot with its picture and texts. The H5P activities are not changed.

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
