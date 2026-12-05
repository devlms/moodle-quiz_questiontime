@mod @mod_quiz @quiz @quiz_questiontime
Feature: Time on questions report
  As a teacher
  In order to see which questions take students long
  I need the time each attempt spent on each question

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | student1 | Sam       | Student  | student1@example.com |
      | teacher1 | Tia       | Teacher  | teacher1@example.com |
    And the following "courses" exist:
      | fullname | shortname | category |
      | Course 1 | C1        | 0        |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | student1 | C1     | student        |
      | teacher1 | C1     | editingteacher |
    And the following "question categories" exist:
      | contextlevel | reference | name           |
      | Course       | C1        | Test questions |
    And the following "questions" exist:
      | questioncategory | qtype     | name       | questiontext    |
      | Test questions   | truefalse | Capitals   | First question  |
      | Test questions   | truefalse | Rivers     | Second question |
    And the following "activities" exist:
      | activity | name   | course | idnumber | grade | navmethod |
      | quiz     | Quiz 1 | C1     | quiz1    | 100   | free      |
    And quiz "Quiz 1" contains the following questions:
      | question | page |
      | Capitals | 1    |
      | Rivers   | 2    |

  @javascript @accessibility
  Scenario: A student moves around the quiz and every question gets a time
    Given I am on the "Quiz 1" "mod_quiz > View" page logged in as "student1"
    And I press "Attempt quiz"
    And I click on "True" "radio" in the "First question" "question"
    And I press "Next page"
    And I click on "False" "radio" in the "Second question" "question"
    And I click on "Finish attempt ..." "button" in the "region-main" "region"
    And I press "Return to attempt"
    And I press "Previous page"
    And I follow "Finish attempt ..."
    And I press "Submit all and finish"
    And I click on "Submit all and finish" "button" in the "Submit all your answers and finish?" "dialogue"
    And I log out
    When I am on the "Quiz 1" "quiz_questiontime > Report" page logged in as "teacher1"
    Then the following should exist in the "quiz_questiontime-questions" table:
      | Question     | Attempts measured |
      | Q1 Capitals  | 1                 |
      | Q2 Rivers    | 1                 |
    And I should see "Sam Student" in the "quiz_questiontime-attempts" "table"
    And I should not see "not matched to a page"
    And I should not see "No time recorded"
    And the page should meet accessibility standards

  Scenario: Before anyone finishes the quiz the report says so
    When I am on the "Quiz 1" "quiz_questiontime > Report" page logged in as "teacher1"
    Then I should see "No finished attempts yet."

  Scenario: The report explains that it needs the site log
    Given the following config values are set as admin:
      | config         | value | plugin   |
      | enabled_stores |       | tool_log |
    When I am on the "Quiz 1" "quiz_questiontime > Report" page logged in as "teacher1"
    Then I should see "The site log is turned off"

  Scenario: Attempts with no page views in the log show no times instead of zero
    Given user "student1" has attempted "Quiz 1" with responses:
      | slot | response |
      | 1    | True     |
      | 2    | False    |
    When I am on the "Quiz 1" "quiz_questiontime > Report" page logged in as "teacher1"
    Then I should see "The log has no page views for the finished attempts (1)."
