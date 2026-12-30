# Changelog

## 1.0.3

- Editor: after a save that the server refused, *Save changes* stayed switched off, so the text was lost with the next reload. The
  button works again now, and the page says that the server did not answer.
- Phones and narrow pages: after a pin is chosen in the list, the page moves to its text, or to its form in the editor. Before, the
  change happened out of view. The same goes for the form of a private pin, the answer in "Test me" and its next task.

## 1.0.2

- A short loss of the connection just after a page was opened could leave the page half built without a message, or show an empty error later. The page now loads all it needs at the start and says when the server does not answer.

## 1.0.1

- Browser tests: the editor page is checked for accessibility with the plain text area, because the text editor of Moodle 5.0 breaks a rule itself. The plugin works as in 1.0.0.
- The package contains the sample files that the tests need.

## 1.0.0

First release.

- Pins on images, PDF files, videos, recordings and source files: points, rectangles, polygons and line ranges
- Two files side by side, with slider or overlay, and pins that belong together
- Explore, guided tour, decision path, self-test "Test me" and seminar with heatmap
- Questions before the text: one or several right answers, number, word, and word with a pattern
- Private pins with notes, and a study sheet with a picture of each place
- Presentation with pointer and spotlight, and links to a pin, page and zoom
- Editor with layers, grid, undo and exact numbers
- Report with figures on the file, export to the question bank, import of H5P image hotspots
- Completion, groups, global search, course reset, backup, restore and Privacy API
