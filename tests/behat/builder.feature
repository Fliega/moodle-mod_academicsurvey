@mod @mod_academicsurvey @javascript
Feature: Create the questions of a survey
  In order to ask for feedback
  As a teacher
  I need to create, test and publish questions

  Background:
    Given the following "courses" exist:
      | fullname | shortname |
      | Biology  | BIO       |
    And the following "users" exist:
      | username | firstname | lastname |
      | teacher1 | Terry     | Teacher  |
      | student1 | Sam       | Student  |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | BIO    | editingteacher |
      | student1 | BIO    | student        |
    And the following "activities" exist:
      | activity       | name      | course |
      | academicsurvey | My survey | BIO    |

  @accessibility
  Scenario: Create questions with a condition, test and publish them
    Given I am on the "My survey" "academicsurvey activity" page logged in as "teacher1"
    When I follow "Add questions"
    Then I should see "Not published yet"
    # A question for a number.
    When I press "Add a question"
    And I press "0 to 10 scale"
    And I press "Publish"
    Then I should see "The draft cannot be published yet:"
    And I should see "The question has no text."
    When I set the field "Question" in the "[data-academicsurvey-build='q_1']" "css_element" to "How was the course?"
    # A question that depends on it.
    And I press "Add a question"
    And I press "Long text"
    And I set the field "Question" in the "[data-academicsurvey-build='q_2']" "css_element" to "What went wrong?"
    And I press "Advanced"
    And I click on "Conditions" "button"
    And I press "Add a condition"
    And I set the field "Comparison" to "is at most"
    And I set the field "Value" to "5"
    Then I should see "Shown only under conditions"
    And the page should meet accessibility standards
    # The test uses what is on the page.
    When I press "Test"
    Then I should see "How was the course?" in the "dialog" "css_element"
    And I should not see "What went wrong?" in the "dialog" "css_element"
    When I click on "3" "text" in the "dialog [data-academicsurvey-question='q_1']" "css_element"
    Then I should see "What went wrong?" in the "dialog" "css_element"
    When I click on "Submit" "button" in the "dialog" "css_element"
    Then I should see "Test finished" in the "dialog" "css_element"
    And I click on "Close" "button" in the "dialog" "css_element"
    When I press "Publish"
    Then I should see "Version 1 is published. New responses use it from now on."
    When I am on the "My survey" "academicsurvey activity" page logged in as "student1"
    Then I should see "How was the course?"
    And I should not see "What went wrong?"
    When I click on "3" "text" in the "[data-academicsurvey-question='q_1']" "css_element"
    Then I should see "What went wrong?"

  Scenario: Drafts are kept and do not change the published version
    Given the following "mod_academicsurvey > versions" exist:
      | survey    |
      | My survey |
    When I am on the "My survey" "academicsurvey activity" page logged in as "teacher1"
    And I navigate to "Questions" in current page administration
    Then I should see "Version 1 is published"
    When I set the field "Question" in the "[data-academicsurvey-build='q_nps']" "css_element" to "A new text"
    And I press "Save draft"
    Then I should see "Draft saved"
    And I should see "Version 1 is published, with changes that are not"
    When I reload the page
    Then the field "Question" in the "[data-academicsurvey-build='q_nps']" "css_element" matches value "A new text"
    When I press "Move question 1 down"
    And I press "Undo"
    And I am on the "My survey" "academicsurvey activity" page logged in as "student1"
    Then I should see "How likely are you to recommend Biology?"
