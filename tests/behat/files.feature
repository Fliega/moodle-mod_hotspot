@mod @mod_hotspot @javascript
Feature: Pins on PDF files, source files and recordings
  In order to study more than pictures
  As a student
  I need to compare files and follow pins in them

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
      | activity | name     | course | idnumber | media        | media2             |
      | hotspot  | Contract | C1     | pdf      | contract.pdf | contract_draft.pdf |
      | hotspot  | Threads  | C1     | code     | buffer.py    | buffer_fixed.py    |
      | hotspot  | Heart    | C1     | sound    | heart.wav    |                    |
    And the following "mod_hotspot > pins" exist:
      | activity | title      | place             | side      | pagenum | linked     |
      | pdf      | Liability  | 0.1 0.15 0.6 0.03 | primary   | 1       |            |
      | pdf      | Draft      | 0.1 0.15 0.6 0.03 | secondary | 1       | Liability  |
      | pdf      | Signature  | 0.3 0.6           | primary   | 3       |            |
      | code     | Race       | lines 8 10        | primary   | 1       |            |
    And the following "mod_hotspot > pins" exist:
      | activity | title     | timestart | timeend |
      | sound    | Heartbeat | 4         | 5       |

  @accessibility
  Scenario: Two versions of a contract
    When I am on the "pdf" "hotspot activity" page logged in as "student1"
    And I click on "Signature" "button" in the "Pins and pages" "mod_hotspot > Part"
    Then I should see "Text of Signature"
    And "Signature" "button" should exist in the "File" "mod_hotspot > Part"
    And "Liability" "button" should not exist in the "File" "mod_hotspot > Part"
    And I click on "Liability" "button" in the "Pins and pages" "mod_hotspot > Part"
    And I should see "Show on the other file:"
    And the page should meet accessibility standards with "wcag21aa, wcag22aa" extra tests
    And I press "Slider"
    And I should see "Share of the second file"
    And I set the field "Search" to "limited"
    And I should see "In the file"

  @accessibility
  Scenario: Lines of a source file
    When I am on the "code" "hotspot activity" page logged in as "student1"
    And I should see "items.append(number)"
    And I click on "Race" "button" in the "Pins and pages" "mod_hotspot > Part"
    Then I should see "Text of Race"
    And the page should meet accessibility standards with "wcag21aa, wcag22aa" extra tests

  @accessibility
  Scenario: A moment in a recording
    When I am on the "sound" "hotspot activity" page logged in as "student1"
    And I click on "Heartbeat" "button" in the "Pins and pages" "mod_hotspot > Part"
    Then I should see "Text of Heartbeat"
    And the page should meet accessibility standards with "wcag21aa, wcag22aa" extra tests
