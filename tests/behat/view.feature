@mod @mod_academicsurvey
Feature: Answer a survey
  In order to give feedback
  As a student
  I need to answer the questions of a survey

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
      | activity       | name             | course | edit_window_sec | anonymity_mode   |
      | academicsurvey | My survey        | BIO    | 3600            | identified       |
      | academicsurvey | Anonymous survey | BIO    | 0               | strict_anonymous |

  Scenario: A survey without questions says so
    When I am on the "My survey" "academicsurvey activity" page logged in as "student1"
    Then I should see "This survey is not ready yet."

  @javascript @accessibility
  Scenario: Answer a survey with conditions, correct a mistake and change the answers later
    Given the following "mod_academicsurvey > versions" exist:
      | survey    |
      | My survey |
    When I am on the "My survey" "academicsurvey activity" page logged in as "student1"
    Then I should see "Your name is stored with your answers."
    And I should see "How likely are you to recommend Biology?"
    And I should not see "What should we improve first?"
    And I scroll to the top of the survey page
    And the page should meet accessibility standards
    # The question is required, and the next one depends on it.
    When I press "Submit"
    Then I should see "Answer this question."
    When I click on "3" "text" in the "[data-academicsurvey-question='q_nps']" "css_element"
    Then I should not see "Answer this question."
    And I should see "What should we improve first?"
    When I click on "Weekly pacing" "text"
    Then I should see "You chose Weekly pacing. Why?"
    When I set the field "You chose Weekly pacing. Why?" to "Too much reading"
    And I press "Next page"
    Then I should see "Page 2 of 2"
    And I should not see "Weekly pacing"
    # The draft was saved with the change of the page.
    And I should see "Saved"
    When I reload the page
    Then I should see "Page 2 of 2"
    When I press "Previous page"
    Then the field "You chose Weekly pacing. Why?" matches value "Too much reading"
    When I press "Next page"
    And I press "Submit"
    Then I should see "You have answered this survey. Thank you!"
    When I follow "Change your answers"
    Then the field "You chose Weekly pacing. Why?" matches value "Too much reading"
    When I click on "9" "text" in the "[data-academicsurvey-question='q_nps']" "css_element"
    Then I should not see "Weekly pacing"
    When I press "Next page"
    And I press "Save changes"
    Then I should see "You have answered this survey. Thank you!"

  @javascript
  Scenario: A draft of an anonymous survey stays in the browser
    Given the following "mod_academicsurvey > versions" exist:
      | survey           |
      | Anonymous survey |
    When I am on the "Anonymous survey" "academicsurvey activity" page logged in as "student1"
    Then I should see "Your answers stay in this browser tab until you submit them."
    When I click on "9" "text" in the "[data-academicsurvey-question='q_nps']" "css_element"
    And I press "Next page"
    And I reload the page
    Then I should see "Page 2 of 2"
    When I press "Submit"
    Then I should see "You have answered this survey. Thank you!"
    And I should not see "Change your answers"

  @javascript @accessibility
  Scenario: Answer one question at a time with a ranking, a table, a point and a file
    Given the following "mod_academicsurvey > versions" exist:
      | survey    | questions |
      | My survey | types     |
    When I am on the "My survey" "academicsurvey activity" page logged in as "student1"
    Then I should see "Step 1 of 4"
    And I should not see "Where do you work?"
    When I press "Labs"
    And I press "Continue"
    Then I should see "Choose at least 2."
    When I press "Books"
    And I press "Move Books up"
    And I scroll to the top of the survey page
    Then the page should meet accessibility standards
    When I press "Continue"
    Then I should see "Where do you work?"
    When I set the field "Place (Required)" to "Library"
    And I set the field "Hours" to "many"
    And I press "Continue"
    Then I should see "Row 1, Hours: Enter a number, with a point for decimals."
    When I set the field "Hours" to "7.5"
    And I press "Add a row"
    Then I should not see "Row 1, Hours"
    And I scroll to the top of the survey page
    And the page should meet accessibility standards
    When I press "Continue"
    Then I should see "Where do you learn?"
    When I press "Add a point in the middle"
    Then I should see "Remove point 1"
    And I scroll to the top of the survey page
    And the page should meet accessibility standards
    When I press "Continue"
    And I choose the file "lib/tests/fixtures/gd-logo.png" in the survey field "Show us your notes"
    Then I should see "Files like gd-logo.png are not possible here."
    When I choose the file "mod/academicsurvey/tests/fixtures/notes.txt" in the survey field "Show us your notes"
    Then I should see "Step 4 of 5"
    And I should not see "are not possible here."
    And I scroll to the top of the survey page
    And the page should meet accessibility standards
    When I press "Continue"
    Then I should see "Why notes.txt?"
    When I press "Show whole pages"
    Then I should see "Page 2 of 2"
    And I should see "Remove point 1"
    When I press "Previous page"
    Then the field "Place (Required)" matches value "Library"
    When I press "Next page"
    And I press "Submit"
    Then I should see "You have answered this survey. Thank you!"

  @javascript
  Scenario Outline: What somebody has written survives the end of the login
    Given the following "mod_academicsurvey > versions" exist:
      | survey   |
      | <survey> |
    And I am on the "<survey>" "academicsurvey activity" page logged in as "student1"
    And I click on "3" "text" in the "[data-academicsurvey-question='q_nps']" "css_element"
    And I click on "Weekly pacing" "text"
    And I open a tab named "Second" on the "Homepage" page
    And I log out
    And I switch to the main window
    When I set the field "You chose Weekly pacing. Why?" to "Too much reading, p<0.05"
    And I press "Next page"
    And I press "Submit"
    Then I should see "Your answers were not submitted. You are no longer logged in."
    And I switch to "Second" tab
    And I log in as "student1"
    And I switch to the main window
    And I press "Previous page"
    And the field "You chose Weekly pacing. Why?" matches value "Too much reading, p<0.05"
    And I press "Next page"
    And I press "Submit"
    And I should see "You have answered this survey. Thank you!"

    Examples:
      | survey           |
      | My survey        |
      | Anonymous survey |
