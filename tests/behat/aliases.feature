@local @local_attendancezoomimport @mod_attendance
Feature: Manage remembered Zoom names and the ignore list
  In order to keep automatic matching right from week to week
  As a kaiako
  I need to change or remove a remembered Zoom name and stop ignoring a participant

  Background:
    Given the following "courses" exist:
      | fullname | shortname | summary |
      | Reo 101  | REO101    |         |
    And the following "users" exist:
      | username | firstname | lastname | email                   |
      | host     | Test      | Host     | host@example.com        |
      | aroha    | Aroha     | Ngata    | aroha.ngata@example.com |
      | tui      | Tui       | Rangi    | tui@example.com         |
    And the following "course enrolments" exist:
      | user  | course | role           |
      | host  | REO101 | editingteacher |
      | aroha | REO101 | student        |
      | tui   | REO101 | student        |
    And the following "activity" exists:
      | activity | attendance  |
      | course   | REO101      |
      | name     | Attendance1 |
    And the following "local_attendancezoomimport > remembered names" exist:
      | course | name | user  |
      | REO101 | Koro | aroha |
    And the following "local_attendancezoomimport > ignored participants" exist:
      | course | value                |
      | REO101 | listener@example.com |

  @javascript
  Scenario: Reassign and remove a remembered name, and stop ignoring a participant
    Given I am on the "Attendance1" "mod_attendance > View" page logged in as "host"
    And I navigate to "Import Zoom attendance" in current page administration
    When I follow "Remembered Zoom names"
    Then I should see "Aroha Ngata" in the "Koro" "table_row"
    And I should see "listener@example.com"
    And I click on "Edit \"Koro\"" "link"
    And I set the field "Learner" to "Tui Rangi"
    And I press "Save changes"
    And I should see "The remembered Zoom name was updated."
    And I should see "Tui Rangi" in the "Koro" "table_row"
    And I press "Remove \"Koro\""
    And I click on "Yes" "button" in the ".modal-dialog" "css_element"
    And I should see "The remembered Zoom name was removed."
    And I should see "No Zoom names have been remembered in this course yet."
    And I press "Stop ignoring \"listener@example.com\""
    And I click on "Yes" "button" in the ".modal-dialog" "css_element"
    And I should see "The participant is no longer ignored."
    And I should see "No Zoom participants are ignored in this course."

  Scenario: Sort the remembered names by clicking a column heading
    Given the following "local_attendancezoomimport > remembered names" exist:
      | course | name  | user |
      | REO101 | Whaea | tui  |
    And I am on the "Attendance1" "mod_attendance > View" page logged in as "host"
    And I navigate to "Import Zoom attendance" in current page administration
    And I follow "Remembered Zoom names"
    And "Koro" "table_row" should appear before "Whaea" "table_row"
    When I click on "Zoom name" "link" in the "table.generaltable" "css_element"
    Then "Whaea" "table_row" should appear before "Koro" "table_row"

  Scenario: An ignored email address is masked for someone who may not see learners' email addresses
    Given the following "permission overrides" exist:
      | capability                   | permission | role           | contextlevel | reference |
      | moodle/site:viewuseridentity | Prevent    | editingteacher | Course       | REO101    |
    And I am on the "Attendance1" "mod_attendance > View" page logged in as "host"
    And I navigate to "Import Zoom attendance" in current page administration
    When I follow "Remembered Zoom names"
    Then I should not see "listener@example.com"
    And I should see "l***@example.com"
