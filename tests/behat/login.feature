@mod @mod_hotspot @javascript
Feature: The login ends while somebody works on an activity with pins
  In order to keep what I have typed
  As a student or teacher
  I need to log in again and go on where I was

  Background:
    Given the following "users" exist:
      | username        | firstname | lastname |
      | tinabrackenmoss | Tina      | Teacher  |
      | samquillhollow  | Sam       | One      |
    And the following "courses" exist:
      | fullname | shortname |
      | Course 1 | C1        |
    And the following "course enrolments" exist:
      | user            | course | role           |
      | tinabrackenmoss | C1     | editingteacher |
      | samquillhollow  | C1     | student        |
    And the following "activities" exist:
      | activity | name        | course | idnumber |
      | hotspot  | Steam cycle | C1     | hs1      |
    And the following "mod_hotspot > pins" exist:
      | activity | title  | place   |
      | hs1      | Boiler | 0.2 0.5 |
      | hs1      | Pump   | 0.8 0.8 |

  Scenario: A private pin is saved after a login in another tab
    Given I am on the "hs1" "hotspot activity" page logged in as "samquillhollow"
    And I press "Add private pin"
    And I press the enter key
    And I set the field "Title" to "Ask about p<0.05"
    When the session of "samquillhollow" ends for the hotspot page
    And I press "Save"
    Then I should see "Your login has ended."
    And the field "Title" matches value "Ask about p<0.05"
    And I open a tab named "again" on the "hs1" "hotspot activity" page
    And I set the field "Username" to "samquillhollow"
    And I set the field "Password" to "samquillhollow"
    And I press "Log in"
    And I should see "Steam cycle"
    And I switch to the main tab
    And I press "Save"
    And I should see "Ask about p<0.05" in the "Text of the pin" "mod_hotspot > Part"
    And I reload the page
    And I should see "Ask about p<0.05" in the "Pins and pages" "mod_hotspot > Part"

  Scenario: The text of a pin in the editor is saved after a login in another tab
    Given I am on the "hs1" "hotspot activity" page logged in as "tinabrackenmoss"
    And I follow "Edit pins"
    And I click on "Boiler" "button" in the "Layers and order" "mod_hotspot > Part"
    And I set the field "Title" to "Boiler 2"
    When the session of "tinabrackenmoss" ends for the hotspot page
    And I press "Save changes"
    Then I should see "Your login has ended."
    And the field "Title" matches value "Boiler 2"
    And I open a tab named "again" on the "hs1" "hotspot activity" page
    And I set the field "Username" to "tinabrackenmoss"
    And I set the field "Password" to "tinabrackenmoss"
    And I press "Log in"
    And I should see "Steam cycle"
    And I switch to the main tab
    And I press "Save changes"
    And I should see "Boiler 2" in the "Layers and order" "mod_hotspot > Part"

  Scenario: After a long break the import and the export are still about the same course and activity
    Given I am on the "Course 1" "Course" page logged in as "tinabrackenmoss"
    And I navigate to "Import H5P image hotspots" in current page administration
    And I should see "Import H5P image hotspots" in the "#region-main" "css_element"
    When the session of "tinabrackenmoss" ends for the hotspot page
    And I press "Cancel"
    And I set the field "Username" to "tinabrackenmoss"
    And I set the field "Password" to "tinabrackenmoss"
    And I press "Log in"
    Then I should see "Import H5P image hotspots" in the "#region-main" "css_element"
    And I am on the "hs1" "mod_hotspot > questions" page
    And "Add to question bank" "button" should be visible
    And the session of "tinabrackenmoss" ends for the hotspot page
    And I press "Add to question bank"
    And I should see "Your login has ended."
    And the message about the lost connection should be at the top of the window
    And I press "Cancel"
    And I set the field "Username" to "tinabrackenmoss"
    And I set the field "Password" to "tinabrackenmoss"
    And I press "Log in"
    And I should see "Steam cycle"
    And I should see "Export to question bank" in the "#region-main" "css_element"
