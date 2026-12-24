@local @local_attendancezoomimport @mod_attendance
Feature: Import a Zoom participant report into an Attendance session
  In order to take attendance for an online class without marking each learner
  As a kaiako
  I need to upload the Zoom report, review the matches and update attendance in one step

  Background:
    Given the following "courses" exist:
      | fullname | shortname | summary |
      | Reo 101  | REO101    |         |
    And the following "users" exist:
      | username | firstname | lastname | email                   |
      | host     | Test      | Host     | host@example.com        |
      | aroha    | Aroha     | Ngata    | aroha.ngata@example.com |
      | hemi     | Hemi      | Walker   | hemi.walker@example.com |
      | mere     | Mere      | Rāwiri   | mere.rawiri@example.com |
      | ana1     | Ana       | Smith    | ana1@example.com        |
      | ana2     | Ana       | Smith    | ana2@example.com        |
      | tui      | Tui       | Rangi    | tui@example.com         |
      | nikau    | Nikau     | Pene     | nikau@example.com       |
    And the following "course enrolments" exist:
      | user | course | role | timestart |
      | host | REO101 | editingteacher | ##2026-01-01## |
      | aroha | REO101 | student | ##2026-01-01## |
      | hemi | REO101 | student | ##2026-01-01## |
      | mere | REO101 | student | ##2026-01-01## |
      | ana1 | REO101 | student | ##2026-01-01## |
      | ana2 | REO101 | student | ##2026-01-01## |
      | tui | REO101 | student | ##2026-01-01## |
      | nikau | REO101 | student | ##2026-01-01## |
    And the following "activity" exists:
      | activity | attendance  |
      | course   | REO101      |
      | name     | Attendance1 |
    And the following "local_attendancezoomimport > attendance sessions" exist:
      | attendance  | date             |
      | Attendance1 | 2026-11-26 14:30 |
    And the following "local_attendancezoomimport > attendance records" exist:
      | attendance  | date             | user | status |
      | Attendance1 | 2026-11-26 14:30 | tui  | A      |

  @javascript @_file_upload
  Scenario: Upload, resolve an exception, skip the rest and update attendance
    Given I am on the "Attendance1" "mod_attendance > View" page logged in as "host"
    When I navigate to "Import Zoom attendance" in current page administration
    And I upload "local/attendancezoomimport/tests/fixtures/zoom_synthetic.csv" file to "Zoom participant report (CSV)" filemanager
    And I press "Read report"
    Then I should see "Review the attendance changes"
    And I should see "01. Synthetic Test Class"
    And I should see "Needs review"
    And I should see "Existing records kept"
    And I should see "Not eligible learners"
    And I should not see "[["
    And I click on "Ana Smith (ana1@example.com)" "checkbox"
    And I press "Update attendance"
    And I should see "Attendance updated for"
    And "//dt[normalize-space()='Learners marked']/following-sibling::dd[1][normalize-space()='4']" "xpath_element" should exist
    And "//dt[normalize-space()='Existing records preserved']/following-sibling::dd[1][normalize-space()='1']" "xpath_element" should exist
    And I click on "Back to the session" "link"
    And I should see "Aroha Ngata"

  @javascript @_file_upload
  Scenario: Cancelling changes nothing
    Given I am on the "Attendance1" "mod_attendance > View" page logged in as "host"
    When I navigate to "Import Zoom attendance" in current page administration
    And I upload "local/attendancezoomimport/tests/fixtures/zoom_synthetic.csv" file to "Zoom participant report (CSV)" filemanager
    And I press "Read report"
    And I press "Cancel import"
    Then I should see "The import was cancelled. No attendance was changed."

  @javascript @_file_upload
  Scenario: Marking the remaining learners lists them first and keeps recorded statuses
    Given I am on the "Attendance1" "mod_attendance > View" page logged in as "host"
    When I navigate to "Import Zoom attendance" in current page administration
    And I upload "local/attendancezoomimport/tests/fixtures/zoom_synthetic.csv" file to "Zoom participant report (CSV)" filemanager
    And I press "Read report"
    Then I should see "Learners who would get this status (3)"
    And I set the field "Also mark the remaining learners" to "1"
    And I press "Update attendance"
    And "//dt[normalize-space()='Remaining learners marked']/following-sibling::dd[1][normalize-space()='3']" "xpath_element" should exist
    And "//dt[normalize-space()='Existing records preserved']/following-sibling::dd[1][normalize-space()='1']" "xpath_element" should exist

  @javascript @_file_upload
  Scenario: Resolving an exception and updating attendance with the keyboard only
    Given I am on the "Attendance1" "mod_attendance > View" page logged in as "host"
    And I navigate to "Import Zoom attendance" in current page administration
    And I upload "local/attendancezoomimport/tests/fixtures/zoom_synthetic.csv" file to "Zoom participant report (CSV)" filemanager
    And I press "Read report"
    # "press tab key in" clicks first: start from the Ana Smith row's line reference, which is not a control.
    When I press tab key in "line 11" "text"
    Then the focused element is "Ana Smith (ana1@example.com)" "checkbox"
    And I press the space key
    And the field "Ana Smith (ana1@example.com)" matches value "1"
    And I press tab key in "Off unless you tick it, each time." "text"
    And I press the tab key
    And the focused element is "Update attendance" "button"
    And I press the enter key
    And I should see "Attendance updated for"
    And "//dt[normalize-space()='Learners marked']/following-sibling::dd[1][normalize-space()='4']" "xpath_element" should exist

  @javascript @_file_upload
  Scenario: Sorting the review screen keeps the choices already made
    Given I am on the "Attendance1" "mod_attendance > View" page logged in as "host"
    And I navigate to "Import Zoom attendance" in current page administration
    And I upload "local/attendancezoomimport/tests/fixtures/zoom_synthetic.csv" file to "Zoom participant report (CSV)" filemanager
    And I press "Read report"
    And "Unknown Person" "table_row" should appear before "Kiri Tane" "table_row"
    And I click on "Ana Smith (ana1@example.com)" "checkbox"
    When I click on "Zoom name" "button" in the "[data-section='exceptions']" "css_element"
    Then "Kiri Tane" "table_row" should appear before "Unknown Person" "table_row"
    And the field "Ana Smith (ana1@example.com)" matches value "1"
    And I press "Update attendance"
    And "//dt[normalize-space()='Learners marked']/following-sibling::dd[1][normalize-space()='4']" "xpath_element" should exist

  Scenario: A learner cannot import
    Given I am on the "Attendance1" "mod_attendance > View" page logged in as "aroha"
    Then I should not see "Import Zoom attendance"
