@mod @mod_hotspot @javascript
Feature: Learning with pins on an image
  In order to understand a picture
  As a student
  I need to open pins, answer questions and test myself

  Background:
    Given the following "users" exist:
      | username | firstname | lastname |
      | teacher1 | Tina      | Teacher  |
      | student1 | Sam       | One      |
      | student2 | Sue       | Two      |
    And the following "courses" exist:
      | fullname | shortname | enablecompletion |
      | Course 1 | C1        | 1                |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | student1 | C1     | student        |
      | student2 | C1     | student        |
    And the following "activities" exist:
      | activity | name        | course | idnumber | completion | completionpins |
      | hotspot  | Steam cycle | C1     | hs1      | 2          | 60             |
    And the following "mod_hotspot > layers" exist:
      | activity | name     | color   |
      | hs1      | Machines | #b91c1c |
    And the following "mod_hotspot > pins" exist:
      | activity | title     | place           | layer    | hint           | content              | microcheck                                                                    |
      | hs1      | Boiler    | 0.1 0.35 0.15 0.35 |       | Water boils    | Water becomes steam. |                                                                               |
      | hs1      | Turbine   | 0.5 0.35        | Machines | It turns       | Steam does the work. | {"type":"numeric","question":"Efficiency for p<0.05?","answer":0.42,"tol":0.01} |
      | hs1      | Condenser | 0.75 0.42       | Machines |                | Steam becomes water. |                                                                               |

  @accessibility
  Scenario: A student opens pins, answers a question and completes the activity
    When I am on the "hs1" "hotspot activity" page logged in as "student1"
    Then I should see "0 of 3 pins opened"
    And the page should meet accessibility standards with "wcag21aa, wcag22aa" extra tests
    And I click on "Boiler" "button" in the "Pins and pages" "mod_hotspot > Part"
    And I should see "Water becomes steam." in the "Text of the pin" "mod_hotspot > Part"
    And I should see "1 of 3 pins opened"
    And I click on "Turbine" "button" in the "Pins and pages" "mod_hotspot > Part"
    And I should see "Answer this question to read the text."
    And the source of the hotspot page should not contain "Steam does the work."
    And the source of the hotspot page should not contain "0.42"
    And I set the field "Efficiency for p<0.05?" to "0,3"
    And I press "Check"
    And I should see "Not right yet. Try again."
    And the page should meet accessibility standards with "wcag21aa, wcag22aa" extra tests
    And I set the field "Efficiency for p<0.05?" to "0,42"
    And I press "Check"
    And I should see "Steam does the work."
    And I should see "2 of 3 pins opened"
    And I reload the page
    And I should see "2 of 3 pins opened"
    And the "Open at least 60 % of the pins" completion condition of "Steam cycle" is displayed as "done"

  Scenario: A student finds pins with the search and with layers
    When I am on the "hs1" "hotspot activity" page logged in as "student1"
    And I set the field "Search" to "conden"
    Then I should see "Condenser" in the "Pins and pages" "mod_hotspot > Part"
    And I should not see "Boiler" in the "Pins and pages" "mod_hotspot > Part"
    And I set the field "Search" to ""
    And I click on "Machines" "checkbox"
    And "Boiler" "button" should exist in the "File" "mod_hotspot > Part"
    And "Condenser" "button" should not exist in the "File" "mod_hotspot > Part"

  Scenario: A student follows the guided tour
    When I am on the "hs1" "hotspot activity" page logged in as "student1"
    And I press "Guided tour"
    Then I should see "Step 1 of 3"
    And I press "Next"
    And I should see "Step 2 of 3"
    And I press "Next"
    And I should see "Steam becomes water."
    And the "Next" "button" should be disabled
    And I press "Previous"
    And I should see "Step 2 of 3"

  @accessibility
  Scenario: A student has to find the places
    Given the following "activities" exist:
      | activity | name     | course | idnumber |
      | hotspot  | One task | C1     | hs2      |
    And the following "mod_hotspot > pins" exist:
      | activity | title  | place              | hint        |
      | hs2      | Boiler | 0.1 0.35 0.15 0.35 | Water boils |
    When I am on the "hs2" "hotspot activity" page logged in as "student1"
    And I press "Test me"
    Then I should see "Attempt 1 of 3"
    And I choose the place "90,10" on the hotspot file
    And I should see "Not here. Try again."
    And I press "Show hint"
    And I should see "Water boils"
    And the page should meet accessibility standards with "wcag21aa, wcag22aa" extra tests
    And I choose the place "17,50" on the hotspot file
    And I should see "Found."
    And I press "Show result"
    And I should see "You found 1 of 1 places."

  @accessibility
  Scenario: A private pin is placed with the keyboard and seen by nobody else
    When I am on the "hs1" "hotspot activity" page logged in as "student1"
    And I press "Add private pin"
    And I should see "Choose the place for your private pin."
    And I press the right key
    And I press the enter key
    And I set the field "Title" to "My <b>zebra</b> & more"
    And I set the field "Note" to "Ask about p<0.05"
    And the page should meet accessibility standards with "wcag21aa, wcag22aa" extra tests
    And I press "Save"
    Then I should see "My <b>zebra</b> & more" in the "Text of the pin" "mod_hotspot > Part"
    And I should see "Ask about p<0.05"
    And I reload the page
    And I should see "My <b>zebra</b> & more" in the "Pins and pages" "mod_hotspot > Part"
    And I am on the "hs1" "hotspot activity" page logged in as "teacher1"
    And I should see "Boiler"
    And the source of the hotspot page should not contain "zebra"
    And I am on the "hs1" "hotspot activity" page logged in as "student1"
    And I click on "My <b>zebra</b> & more" "button" in the "Pins and pages" "mod_hotspot > Part"
    And I click on "Delete" "button" in the "Text of the pin" "mod_hotspot > Part"
    And I should see "My <b>zebra</b> & more" in the "Delete" "dialogue"
    And I click on "Delete" "button" in the "Delete" "dialogue"
    And I should not see "My <b>zebra</b> & more"

  Scenario: Pins can be read and a private note is kept when the server is away
    When I am on the "hs1" "hotspot activity" page logged in as "student1"
    And I click on "Turbine" "button" in the "Pins and pages" "mod_hotspot > Part"
    And the server is away for the hotspot page
    And I click on "Boiler" "button" in the "Pins and pages" "mod_hotspot > Part"
    And I should see "Your progress could not be saved."
    And I should see "Water becomes steam." in the "Text of the pin" "mod_hotspot > Part"
    And the server is back for the hotspot page
    And I press "Add private pin"
    And I press the enter key
    And I set the field "Title" to "Written in the train"
    And the server is away for the hotspot page
    And I press "Save"
    Then I should see "The server did not answer."
    And the field "Title" matches value "Written in the train"
    And the server is back for the hotspot page
    And I press "Save"
    And I should see "Written in the train" in the "Text of the pin" "mod_hotspot > Part"
    And I reload the page
    And I should see "Written in the train" in the "Pins and pages" "mod_hotspot > Part"

  Scenario: On a phone the page moves to what has changed
    Given I change viewport size to "390x844"
    And I am on the "hs1" "hotspot activity" page logged in as "student1"
    When I click on "Turbine" "button" in the "Pins and pages" "mod_hotspot > Part"
    Then the "Text of the pin" hotspot part should be in the window
    And I press "Add private pin"
    And the "Task" hotspot part should be in the window
    And I press the enter key
    And I should see "Only you can see this pin"
    And the "Text of the pin" hotspot part should be in the window
    And I press "Cancel"
    And I press "Test me"
    And the "Task" hotspot part should be in the window
    And I press "Show the place"
    And I should see "Not found. The place is shown now."
    And the "Text of the pin" hotspot part should be in the window
    And I press "Next"
    And the "Task" hotspot part should be in the window

  Scenario: A decision path leads to different ends
    Given the following "activities" exist:
      | activity | name  | course | idnumber | defaultmode |
      | hotspot  | Fault | C1     | hs3      | branching   |
    And the following "mod_hotspot > pins" exist:
      | activity | title       | place   | intour | choices                                                 |
      | hs3      | Pump off    | 0.8 0.8 | 0      |                                                         |
      | hs3      | Valve shut  | 0.2 0.8 | 0      |                                                         |
      | hs3      | No pressure | 0.5 0.3 | 1      | Check the pump > Pump off; Check the valve > Valve shut |
    When I am on the "hs3" "hotspot activity" page logged in as "student1"
    And I should see "Text of No pressure"
    And I press "Check the valve"
    Then I should see "Text of Valve shut"
    And I should see "This is the end of this path."
