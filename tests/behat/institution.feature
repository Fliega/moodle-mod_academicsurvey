@mod @mod_academicsurvey @javascript
Feature: Use surveys across courses, languages and time
  In order to compare courses and to see changes
  As a manager or teacher
  I need templates, translations and linked surveys

  Background:
    Given the following "courses" exist:
      | fullname | shortname |
      | Biology  | BIO       |
      | Physics  | PHY       |
    And the following "users" exist:
      | username         | firstname | lastname |
      | mary.brindlewood | Mary      | Manager  |
      | teacher1         | Terry     | Teacher  |
      | student1         | Sam       | One      |
      | student2         | Sam       | Two      |
      | student3         | Sam       | Three    |
    And the following "system role assigns" exist:
      | user             | role    | contextlevel |
      | mary.brindlewood | manager | System       |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | BIO    | editingteacher |
      | teacher1 | PHY    | editingteacher |
      | student1 | BIO    | student        |
      | student2 | BIO    | student        |
      | student3 | BIO    | student        |
      | student1 | PHY    | student        |
      | student2 | PHY    | student        |
      | student3 | PHY    | student        |

  @accessibility
  Scenario: Make a template, add it to a course and compare the results
    Given the following "activities" exist:
      | activity       | name     | course |
      | academicsurvey | Original | BIO    |
      | academicsurvey | Empty    | BIO    |
    And the following "mod_academicsurvey > versions" exist:
      | survey   |
      | Original |
    When I am on the "Original" "academicsurvey activity" page logged in as "mary.brindlewood"
    And I navigate to "Templates" in current page administration
    Then I should see "Questions are already published, so this survey can no longer start from a template."
    When I set the field "Title" to "End of term"
    And I set the field "Category" to "Evaluation"
    And I press "Make template"
    Then I should see "The template was made."
    And I should see "Surveys: 0"
    And the page should meet accessibility standards
    When I follow "Add to courses"
    And I set the field "Courses" to "Physics"
    And I set the field "Smallest group in reports" to "3"
    And I press "Add surveys"
    Then I should see "Courses that will get the survey: 1."
    And I should see "Courses that are still waiting for their survey: 1"
    When I run all adhoc tasks
    And the following "mod_academicsurvey > responses" exist:
      | survey      | user     | answers                       |
      | End of term | student1 | {"q_nps": 10, "q_content": 8} |
      | End of term | student2 | {"q_nps": 9, "q_content": 8}  |
      | End of term | student3 | {"q_nps": 8, "q_content": 8}  |
    And I reload the page
    And I follow "Compare courses"
    Then I should see "Surveys from this template: 1. Published: 1."
    And I should see "Net Promoter Score: +67" in the "[data-academicsurvey-benchmark^='How likely']" "css_element"
    And the page should meet accessibility standards
    When I set the field "Question" to "Content"
    And I click on "Show" "button" in the "region-main" "region"
    Then I should see "8.0" in the "Physics" "table_row"
    And the page should meet accessibility standards
    # Teachers start from it in a survey of their own.
    When I am on the "Empty" "academicsurvey activity" page logged in as "teacher1"
    And I navigate to "Templates" in current page administration
    Then I should not see "Make a template"
    When I press "Use template: End of term"
    Then I should see "The survey now has the questions of the template."
    And I should see "Not published yet"

  @accessibility
  Scenario: Translate a survey
    Given the following "activities" exist:
      | activity       | name      | course |
      | academicsurvey | My survey | BIO    |
    And the following "mod_academicsurvey > versions" exist:
      | survey    |
      | My survey |
    When I am on the "My survey" "academicsurvey activity" page logged in as "teacher1"
    And I navigate to "Translations" in current page administration
    Then I should see "There are no translations yet."
    And the page should meet accessibility standards
    When I press "Translate"
    And I set the field "Course Feedback" to "Your opinion"
    And I set the field "Content" to "Topics of {{user.fullname}}"
    And I press "Save changes"
    Then I should see "Nothing was saved yet."
    And I should see "The original does not have these placeholders"
    And the page should meet accessibility standards
    When I set the field "Content" to "Topics"
    And I press "Save changes"
    Then I should see "2 of 16 texts"
    When I am on the "My survey" "academicsurvey activity" page logged in as "student1"
    Then I should see "Your opinion"
    And I should not see "Course Feedback"

  @accessibility
  Scenario: See what has changed between two surveys
    Given the following "activities" exist:
      | activity       | name   | course | anonymity_mode | kanonymity_min | panel_uuid | timeopen |
      | academicsurvey | Before | BIO    | pseudonymous   | 3              | panel-1    | 100      |
      | academicsurvey | After  | BIO    | pseudonymous   | 3              | panel-1    | 200      |
    And the following "mod_academicsurvey > versions" exist:
      | survey |
      | Before |
      | After  |
    And the following "mod_academicsurvey > responses" exist:
      | survey | user     | answers                      |
      | Before | student1 | {"q_nps": 9, "q_content": 2} |
      | Before | student2 | {"q_nps": 9, "q_content": 3} |
      | Before | student3 | {"q_nps": 9, "q_content": 4} |
      | After  | student1 | {"q_nps": 9, "q_content": 6} |
      | After  | student2 | {"q_nps": 9, "q_content": 7} |
    When I am on the "After" "academicsurvey activity" page logged in as "teacher1"
    And I navigate to "Changes over time" in current page administration
    Then I should see "Results appear when at least 3 people have answered both surveys"
    Given the following "mod_academicsurvey > responses" exist:
      | survey | user     | answers                      |
      | After  | student3 | {"q_nps": 9, "q_content": 8} |
    When I reload the page
    Then I should see "People who have answered both surveys: 3"
    And I should see "+4.0" in the "[data-academicsurvey-panel='q_content']" "css_element"
    And I should see "People with a higher answer: 3"
    And the page should meet accessibility standards

  Scenario Outline: After a long break people log in and are back at the form of a template
    Given the following "activities" exist:
      | activity       | name     | course |
      | academicsurvey | Original | BIO    |
    And the following "mod_academicsurvey > versions" exist:
      | survey   |
      | Original |
    And I am on the "Original" "academicsurvey activity" page logged in as "mary.brindlewood"
    And I navigate to "Templates" in current page administration
    And I set the field "Title" to "Labs with p<0.05"
    And I press "Make template"
    And I follow "<link>"
    And I set the field "<field>" to "Too late"
    And I open a tab named "Second" on the "Homepage" page
    And I log out
    And I switch to the main window
    When I press "<button>"
    And I set the field "Username" to "mary.brindlewood"
    And I set the field "Password" to "mary.brindlewood"
    And I press "Log in"
    Then the field "<field>" matches value "Labs with p<0.05"
    And I press "Cancel"
    And I should see "Labs with p<0.05"
    And I should not see "Too late"
    And I should not see "Courses that are still waiting for their survey"

    Examples:
      | link           | field       | button       |
      | Edit           | Title       | Save changes |
      | Add to courses | Survey name | Add surveys  |

  Scenario: After a long break teachers log in and are back at the templates, translations and results of their survey
    Given the following "activities" exist:
      | activity       | name     | course | kanonymity_min |
      | academicsurvey | Original | BIO    | 1              |
    And the following "mod_academicsurvey > versions" exist:
      | survey   |
      | Original |
    And the following "mod_academicsurvey > responses" exist:
      | survey   | user     | answers       |
      | Original | student1 | {"q_nps": 10} |
    And I am on the "Original" "academicsurvey activity" page logged in as "mary.brindlewood"
    And I navigate to "Templates" in current page administration
    And I set the field "Title" to "Too late"
    And I open a tab named "Second" on the "Homepage" page
    And I log out
    And I switch to the main window
    When I press "Make template"
    And I set the field "Username" to "mary.brindlewood"
    And I set the field "Password" to "mary.brindlewood"
    And I press "Log in"
    Then the field "Title" matches value "Original"
    And I navigate to "Translations" in current page administration
    And I press "Translate"
    And I set the field "Course Feedback" to "Too late"
    And I switch to "Second" tab
    And I am on the "Homepage" page
    And I log out
    And I switch to the main window
    And I press "Save changes"
    And I set the field "Username" to "mary.brindlewood"
    And I set the field "Password" to "mary.brindlewood"
    And I press "Log in"
    And the field "Course Feedback" does not match value "Too late"
    And I navigate to "Results" in current page administration
    And I press "Export"
    And I switch to "Second" tab
    And I am on the "Homepage" page
    And I log out
    And I switch to the main window
    And I press "Download"
    And I set the field "Username" to "mary.brindlewood"
    And I set the field "Password" to "mary.brindlewood"
    And I press "Log in"
    And I should see "Results"
    And the "Export" "button" should be enabled
