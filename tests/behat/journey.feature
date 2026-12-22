@mod @mod_academicsurvey @javascript
Feature: Run a course evaluation from start to end
  In order to improve my course
  As a teacher
  I need to create a survey, collect answers and take the results with me

  Background:
    Given the following "courses" exist:
      | fullname | shortname | enablecompletion |
      | Biology  | BIO       | 1                |
    And the following "users" exist:
      | username | firstname | lastname |
      | teacher1 | Terry     | Teacher  |
      | student1 | Sam       | One      |
      | student2 | Sam       | Two      |
      | student3 | Sam       | Three    |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | BIO    | editingteacher |
      | student1 | BIO    | student        |
      | student2 | BIO    | student        |
      | student3 | BIO    | student        |

  Scenario: Create an anonymous survey, answer it and export the results
    Given I log in as "teacher1"
    And I add a academicsurvey activity to course "Biology" section "1" and I fill the form with:
      | Survey name               | Evaluation |
      | Names                     | Anonymous  |
      | Smallest group in reports | 3          |
    And I am on the "Evaluation" "academicsurvey activity" page
    And I follow "Add questions"
    And I press "Add a question"
    And I press "0 to 10 scale"
    And I set the field "Question" in the "[data-academicsurvey-build='q_1']" "css_element" to "How was the course?"
    And I press "Publish"
    And I should see "Version 1 is published. New responses use it from now on."
    # Two people have answered before, the third one answers now.
    And the following "mod_academicsurvey > responses" exist:
      | survey     | user     | answers    |
      | Evaluation | student1 | {"q_1": 9} |
      | Evaluation | student2 | {"q_1": 9} |
    And I navigate to "Results" in current page administration
    And I should see "Results appear when at least 3 people have answered."
    When I am on the "Evaluation" "academicsurvey activity" page logged in as "student3"
    Then I should see "Your answers are stored without your name."
    When I click on "9" "text" in the "[data-academicsurvey-question='q_1']" "css_element"
    And I press "Submit"
    Then I should see "You have answered this survey. Thank you!"
    When I am on the "Evaluation" "academicsurvey activity" page logged in as "teacher1"
    And I navigate to "Results" in current page administration
    Then I should see "3 of 3 people"
    And I should see "+100" in the "[data-academicsurvey-result='q_1']" "css_element"
    When I press "Export"
    And I set the field "File" to "Table as text (CSV)"
    Then following "Download" "button" should download a file that:
      | Contains text | How was the course? |
    # The promise to the people who have answered cannot be changed any more.
    When I navigate to "Settings" in current page administration
    Then I should see "Anonymous" in the "Privacy" "fieldset"
    And "Names" "select" should not exist

  Scenario: Submitting completes the activity and gives the grade
    Given the following "activities" exist:
      | activity       | name      | course | completion | completionsubmit | grade |
      | academicsurvey | My survey | BIO    | 2          | 1                | 10    |
    And the following "mod_academicsurvey > versions" exist:
      | survey    |
      | My survey |
    When I am on the "My survey" "academicsurvey activity" page logged in as "student1"
    Then the "Submit the survey" completion condition of "My survey" is displayed as "todo"
    When I click on "9" "text" in the "[data-academicsurvey-question='q_nps']" "css_element"
    And I press "Next page"
    And I press "Submit"
    Then I should see "You have answered this survey. Thank you!"
    And the "Submit the survey" completion condition of "My survey" is displayed as "done"
    When I am on the "Biology" "grades > User report > View" page
    Then I should see "10.00" in the "My survey" "table_row"

  Scenario: A survey that is closed cannot be answered
    Given the following "activities" exist:
      | activity       | name      | course | timeopen       | timeclose       |
      | academicsurvey | Too early | BIO    | ## tomorrow ## | ## +1 week ##   |
      | academicsurvey | Too late  | BIO    | ## -1 week ##  | ## yesterday ## |
    And the following "mod_academicsurvey > versions" exist:
      | survey    |
      | Too early |
      | Too late  |
    When I am on the "Too early" "academicsurvey activity" page logged in as "student1"
    Then I should see "This survey opens on"
    And I should not see "How likely are you to recommend Biology?"
    When I am on the "Too late" "academicsurvey activity" page
    Then I should see "This survey closed on"
    And I should not see "How likely are you to recommend Biology?"
