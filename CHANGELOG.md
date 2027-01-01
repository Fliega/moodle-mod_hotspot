# Changelog

## 1.0.5

- Every template and stylesheet names its copyright holder and licence, as Moodle asks for. Nothing changes in use.

## 1.0.4

- When the login ends while a page is open, the page says so and keeps what was typed. After a login in another tab, *Save* works
  again. Before, a private pin could not be saved any more, and the editor left for the login page and lost the text
- The messages about an ended login and a lost connection stood at the end of the page, where they were easily missed, and covered
  buttons there. They are at the top of the window now
- A server that does not answer is given up after 30 seconds. Before, the buttons stayed switched off
- A private pin, a pin or a layer is there once when it is sent again after a lost answer
- Somebody who deletes a pin that is already gone sees no error, and a change to a deleted one says that it is gone
- Editor: *Undo* and *Redo* keep their step when the server does not answer
- After the file of an activity was replaced by one of another kind, pins without a place on it stopped the page. They now get a
  place that fits and can be moved
- After a pin was deleted, learners who had opened all others were not marked as complete
- Self-test: a double click on *Next* left a place out, and an answer that arrived late could change the result
- Self-test: a wrong answer in a recording could be passed off as a right one with a changed request
- Seminar: learners see a new round, and teachers who come back to the tab see the present number of answers. A double click on
  *Show results* no longer shows and hides them
- A video that loads slowly no longer holds up the whole page. The page opens after 15 seconds and adds the video when it arrives
- Names such as `i<n` or `List<String>` are no longer cut, also in questions in the question bank. Texts from the plain text area keep
  their lines there
- Import of H5P packages: an image of a kind that browsers cannot show is refused with a reason, and a failed import leaves no
  half-made activity behind
- Restoring a backup that was edited by hand no longer creates pins that cannot be shown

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
