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
    And I scroll to the top of the survey page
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

  @accessibility
  Scenario: Create a ranking, a table, points on an image and a file upload
    Given I am on the "My survey" "academicsurvey activity" page logged in as "teacher1"
    And I follow "Add questions"
    When I press "Add a question"
    And I press "Points on an image"
    And I set the field "Question" in the "[data-academicsurvey-build='q_1']" "css_element" to "Where do you learn?"
    And I press "Publish"
    Then I should see "Upload an image."
    And I should see "Describe the image for people who cannot see it."
    When I choose the file "mod/academicsurvey/tests/fixtures/notes.txt" in the survey field "Image"
    Then I should see "This is not an image that every browser can show."
    When I choose the file "lib/tests/fixtures/gd-logo.png" in the survey field "Image"
    Then I should see "Use another image"
    When I set the field "Description of the image" to "Plan of the campus"
    And I press "Add a question"
    And I press "Table with rows"
    And I set the field "Question" in the "[data-academicsurvey-build='q_2']" "css_element" to "Where do you work?"
    And I set the field "Column 1" to "Place"
    And I set the field "Kind of answer" in the "[data-academicsurvey-build='q_2']" "css_element" to "Choice from a list"
    And I press "Add a question"
    And I press "File upload"
    And I set the field "Question" in the "[data-academicsurvey-build='q_3']" "css_element" to "Show us your notes"
    And I set the field "Possible file types" to "txt, pdf"
    And I press "Add a question"
    And I press "Ranking"
    And I set the field "Question" in the "[data-academicsurvey-build='q_4']" "css_element" to "What matters most?"
    And I press "Advanced"
    And I click on "Options" "button"
    And I click on "Random order" "checkbox"
    Then I should see "Always at the end"
    And I scroll to the top of the survey page
    And the page should meet accessibility standards
    When I press "Publish"
    Then I should see "Version 1 is published. New responses use it from now on."
    When I am on the "My survey" "academicsurvey activity" page logged in as "student1"
    Then "//img[@alt='Plan of the campus']" "xpath_element" should be visible
    And I should see "Possible types: .txt, .pdf"
    And I should see "Place" in the "[data-academicsurvey-question='q_2']" "css_element"
    And I should see "Choose what comes first, then what comes next."

  @accessibility
  Scenario: Close a survey after enough responses and tell staff about them
    Given the following "mod_academicsurvey > versions" exist:
      | survey    |
      | My survey |
    And the following "users" exist:
      | username | firstname | lastname |
      | student2 | Sue       | Second   |
    And the following "course enrolments" exist:
      | user     | course | role    |
      | student2 | BIO    | student |
    When I am on the "My survey" "academicsurvey activity" page logged in as "teacher1"
    And I navigate to "Questions" in current page administration
    And I press "Advanced"
    And I click on "Settings for answering" "text"
    And I click on "Send people a confirmation when they have submitted" "checkbox"
    And I press "Add a limit"
    And I set the field "Number of responses" to "1"
    And I press "Add a message"
    And I press "Publish"
    Then I should see "Message 2 needs a subject and a text."
    When I set the field "Subject" in the "//*[@aria-label='Message 2']" "xpath_element" to "New response"
    And I set the field "Text" in the "//*[@aria-label='Message 2']" "xpath_element" to "Have a look."
    And I scroll to the top of the survey page
    And the page should meet accessibility standards
    And I press "Publish"
    Then I should see "Version 2 is published. New responses use it from now on."
    And I should see "0 of 1 responses"
    When the following "mod_academicsurvey > responses" exist:
      | survey    | user     | answers     |
      | My survey | student1 | {"q_nps":9} |
    And I reload the page
    And I click on "Settings for answering" "text"
    Then I should see "1 of 1 responses"
    When I am on the "My survey" "academicsurvey activity" page logged in as "student2"
    Then I should see "This survey has enough responses."
    And I should not see "How likely are you to recommend Biology?"
