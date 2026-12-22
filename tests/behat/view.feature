@mod @mod_academicsurvey
Feature: Open a survey
  In order to answer a survey
  As a student
  I need the page of the survey to start

  Background:
    Given the following "courses" exist:
      | fullname | shortname |
      | Biology  | BIO       |
    And the following "users" exist:
      | username | firstname | lastname |
      | student1 | Sam       | Student  |
    And the following "course enrolments" exist:
      | user     | course | role    |
      | student1 | BIO    | student |
    And the following "activities" exist:
      | activity    | name      | course |
      | academicsurvey | My survey | BIO    |

  Scenario: A survey without questions says so
    When I am on the "My survey" "academicsurvey activity" page logged in as "student1"
    Then I should see "This survey is not ready yet."

  @javascript
  Scenario: The app starts when there is something to answer
    Given the following "mod_academicsurvey > versions" exist:
      | survey    |
      | My survey |
    When I am on the "My survey" "academicsurvey activity" page logged in as "student1"
    Then I should see "Your name is stored with your answers."
    And I should see "This early version cannot show the questions yet."
