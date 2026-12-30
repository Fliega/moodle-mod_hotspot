@mod @mod_hotspot @javascript
Feature: Building an activity with pins
  In order to explain a file
  As a teacher
  I need to add pins, lead a seminar and read the report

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

  @_file_upload
  Scenario: A teacher creates an activity and draws a pin with a question
    Given I log in as "teacher1"
    And I add a hotspot activity to course "Course 1" section "1"
    And I set the field "Name" to "Steam cycle"
    And I upload "mod/hotspot/tests/fixtures/cycle.svg" file to "File" filemanager
    And I press "Save and display"
    And I should see "Edit pins"
    When I follow "Edit pins"
    And I press "Rectangle"
    And I draw from "10,30" to "25,70" on the hotspot file
    And I should see "New pin"
    And I set the field "Title" to "Boiler & pump"
    And I expand all fieldsets
    And I set the following fields to these values:
      | Text                           | Water becomes steam. |
      | Kind of question               | Word                 |
      | Question                       | Which part?          |
      | Accepted answers, one per line | Boiler               |
    And I press "Save changes"
    Then I should see "Boiler & pump" in the "Layers and order" "mod_hotspot > Part"
    And I follow "Preview"
    And I click on "Boiler & pump" "button" in the "Pins and pages" "mod_hotspot > Part"
    And I should see "Which part?"

  Scenario: A pin can be saved after the server was away
    Given the following "activities" exist:
      | activity | name        | course | idnumber |
      | hotspot  | Steam cycle | C1     | hs1      |
    And the following "mod_hotspot > pins" exist:
      | activity | title  | place   |
      | hs1      | Boiler | 0.2 0.5 |
    And I am on the "hs1" "hotspot activity" page logged in as "teacher1"
    And I follow "Edit pins"
    And I change viewport size to "390x844"
    And I reload the page
    And I click on "Boiler" "button" in the "Layers and order" "mod_hotspot > Part"
    And the "Properties of the pin" hotspot part should be in the window
    When I set the field "Title" to "Boiler <1>"
    And the server is away for the hotspot page
    And I press "Save changes"
    Then I should see "The server did not answer."
    And the field "Title" matches value "Boiler <1>"
    And the server is back for the hotspot page
    And I press "Save changes"
    And I should see "Boiler <1>" in the "Layers and order" "mod_hotspot > Part"

  @accessibility
  Scenario: A teacher changes layers and deletes a pin
    # Plain text area: the editor of Moodle 5.0 fails the accessibility rules with its resize handle.
    Given the following "user preferences" exist:
      | user     | preference | value    |
      | teacher1 | htmleditor | textarea |
    And the following "activities" exist:
      | activity | name        | course | idnumber |
      | hotspot  | Steam cycle | C1     | hs1      |
    And the following "mod_hotspot > pins" exist:
      | activity | title  | place   |
      | hs1      | Boiler | 0.2 0.5 |
      | hs1      | Pump   | 0.8 0.8 |
    When I am on the "hs1" "hotspot activity" page logged in as "teacher1"
    And I follow "Edit pins"
    And I press "Add layer"
    And I set the field "Name" to "Machines"
    And I click on "Save" "button" in the "Add layer" "dialogue"
    Then I should see "Machines" in the "Layers and order" "mod_hotspot > Part"
    And I click on "Pump" "button" in the "Layers and order" "mod_hotspot > Part"
    And the field "Title" matches value "Pump"
    And I expand all fieldsets
    And the page should meet accessibility standards with "wcag21aa, wcag22aa" extra tests
    And I click on "Delete" "button" in the "Properties of the pin" "mod_hotspot > Part"
    And I click on "Delete" "button" in the "Delete" "dialogue"
    And I should not see "Pump" in the "Layers and order" "mod_hotspot > Part"
    And I should see "Boiler" in the "Layers and order" "mod_hotspot > Part"
    And I press "Rectangle"
    And I draw from "10,30" to "25,70" on the hotspot file
    And I should see "New pin"
    And the page should meet accessibility standards with "wcag21aa, wcag22aa" extra tests

  @accessibility
  Scenario: A seminar shows its results when the teacher opens them
    Given the following "activities" exist:
      | activity | name    | course | idnumber | defaultmode | seminarprompt         |
      | hotspot  | Seminar | C1     | sem      | seminar     | Where is energy lost? |
    And the following "mod_hotspot > pins" exist:
      | activity | title    | place   | content     |
      | sem      | Solution | 0.2 0.5 | Expert view |
    When I am on the "sem" "hotspot activity" page logged in as "student1"
    And I should see "Where is energy lost?"
    And the source of the hotspot page should not contain "Solution"
    And I press "Place my pin"
    And I choose the place "30,40" on the hotspot file
    Then I should see "Your pin is saved."
    And the page should meet accessibility standards with "wcag21aa, wcag22aa" extra tests
    And I am on the "sem" "hotspot activity" page logged in as "teacher1"
    And I should see "Pins so far: 1"
    And I press "Show results"
    And I should see "Hide results"
    And I am on the "sem" "hotspot activity" page logged in as "student2"
    And I should see "Results"
    And I should not see "Place my pin"
    And I should not see "Sam One"
    And I press "Explore"
    And I should see "Solution"

  @accessibility
  Scenario: A teacher reads the report and exports questions
    Given the following "activities" exist:
      | activity | name        | course | idnumber |
      | hotspot  | Steam cycle | C1     | hs1      |
    And the following "mod_hotspot > pins" exist:
      | activity | title  | place   |
      | hs1      | Boiler | 0.2 0.5 |
      | hs1      | Pump   | 0.8 0.8 |
    And I am on the "hs1" "hotspot activity" page logged in as "student1"
    And I click on "Boiler" "button" in the "Pins and pages" "mod_hotspot > Part"
    And I should see "Text of Boiler"
    When I am on the "hs1" "hotspot activity" page logged in as "teacher1"
    And I navigate to "Report" in current page administration
    Then I should see "Learners in this report: 2"
    And I should see "50"
    And the page should meet accessibility standards with "wcag21aa, wcag22aa" extra tests
    And I navigate to "Export to question bank" in current page administration
    And the page should meet accessibility standards with "wcag21aa, wcag22aa" extra tests
    And I press "Add to question bank"
    And I should see "Questions added to the question bank: 3"

  Scenario: Learners see no tools of teachers
    Given the following "activities" exist:
      | activity | name        | course | idnumber |
      | hotspot  | Steam cycle | C1     | hs1      |
    And the following "mod_hotspot > pins" exist:
      | activity | title  | place   |
      | hs1      | Boiler | 0.2 0.5 |
    When I am on the "hs1" "hotspot activity" page logged in as "student1"
    Then I should see "Boiler"
    And I should not see "Edit pins"
    And I should not see "Report"
    And I should not see "Export to question bank"

  @_file_upload @accessibility
  Scenario: A teacher imports a package with image hotspots
    Given I am on the "Course 1" "Course" page logged in as "teacher1"
    And I navigate to "Import H5P image hotspots" in current page administration
    And I upload "mod/hotspot/tests/fixtures/hotspots.h5p" file to "H5P packages (.h5p)" filemanager
    And the page should meet accessibility standards with "wcag21aa, wcag22aa" extra tests
    When I press "Import"
    And I follow "Open activity"
    Then I should see "Steam & power"
    And I click on "Boiler" "button" in the "Pins and pages" "mod_hotspot > Part"
    And I should see "Water becomes steam."
