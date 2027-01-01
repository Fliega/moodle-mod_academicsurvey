@mod @mod_academicsurvey @javascript
Feature: See the results of a survey
  In order to learn from a survey
  As a teacher
  I need to see, compare and tag answers

  Background:
    Given the following "courses" exist:
      | fullname | shortname |
      | Biology  | BIO       |
    And the following "users" exist:
      | username | firstname | lastname |
      | teacher1 | Terry     | Teacher  |
      | student1 | Sam       | One      |
      | student2 | Sam       | Two      |
      | student3 | Sam       | Three    |
      | student4 | Sam       | Four     |
      | student5 | Sam       | Five     |
      | student6 | Sam       | Six      |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | BIO    | editingteacher |
      | student1 | BIO    | student        |
      | student2 | BIO    | student        |
      | student3 | BIO    | student        |
      | student4 | BIO    | student        |
      | student5 | BIO    | student        |
      | student6 | BIO    | student        |
    And the following "activities" exist:
      | activity       | name      | course | anonymity_mode   | kanonymity_min |
      | academicsurvey | My survey | BIO    | strict_anonymous | 3              |
    And the following "mod_academicsurvey > versions" exist:
      | survey    |
      | My survey |

  @accessibility
  Scenario: See, compare and tag answers
    Given the following "mod_academicsurvey > responses" exist:
      | survey    | user     | answers                                                                                              |
      | My survey | student1 | {"q_nps": 9, "q_content": 8, "q_grid": {"room": "good", "time": "good"}}                             |
      | My survey | student2 | {"q_nps": 10, "q_content": 8, "q_grid": {"room": "good", "time": "bad"}}                             |
      | My survey | student3 | {"q_nps": 9, "q_content": 8, "q_grid": {"room": "good", "time": "bad"}}                              |
      | My survey | student4 | {"q_nps": 2, "q_improve": ["pacing"], "q_why": "Too fast", "q_content": 2, "q_grid": {"room": "bad"}} |
      | My survey | student5 | {"q_nps": 3, "q_improve": ["pacing"], "q_why": "Too much", "q_content": 2, "q_grid": {"room": "bad"}} |
    When I am on the "My survey" "academicsurvey activity" page logged in as "teacher1"
    And I navigate to "Results" in current page administration
    Then I should see "5 of 6 people"
    And I should see "How likely are you to recommend Biology?"
    And I should see "+20" in the "[data-academicsurvey-result='q_nps']" "css_element"
    And I should see "Too few people have answered this to show results." in the "[data-academicsurvey-result='q_improve']" "css_element"
    And I scroll to the top of the survey page
    And the page should meet accessibility standards
    # Two people are too few, so the other group would give them away.
    When I press "Comparison"
    And I set the field "Question to compare" to "Content"
    And I set the field "Groups" to "Rate: Room"
    Then I should see "Hidden"
    And I should see "Groups and answers with fewer than 3 people are hidden."
    Given the following "mod_academicsurvey > responses" exist:
      | survey    | user     | answers                                                                                              |
      | My survey | student6 | {"q_nps": 2, "q_improve": ["pacing"], "q_why": "Too loud", "q_content": 2, "q_grid": {"room": "bad"}} |
    When I reload the page
    And I press "Comparison"
    And I set the field "Question to compare" to "Content"
    And I set the field "Groups" to "Rate: Room"
    Then I should not see "Hidden"
    And I should see "Average"
    And I scroll to the top of the survey page
    And the page should meet accessibility standards
    When I press "Texts and files"
    Then I should see "Too fast"
    When I set the field "New tag" in the "//*[@data-academicsurvey-comment][contains(., 'Too fast')]" "xpath_element" to "Pace"
    And I click on "Add" "button" in the "//*[@data-academicsurvey-comment][contains(., 'Too fast')]" "xpath_element"
    Then I should see "Pace (1)"
    And I scroll to the top of the survey page
    And the page should meet accessibility standards
    When I press "Pace (1)"
    Then I should see "Too fast"
    And I should not see "Too loud"
    When I press "Export"
    Then I should see "Rows show no names"
    And I should not see "Texts with their tags"
    And I scroll to the top of the survey page
    And the page should meet accessibility standards
    When I set the field "File" to "Table as text (CSV)"
    And I set the field "Table" to "Texts with their tags"
    Then I should not see "Chosen answers"
    And the "Download" "button" should be enabled

  Scenario: Results wait for enough people, and students cannot see them
    Given the following "mod_academicsurvey > responses" exist:
      | survey    | user     | answers      |
      | My survey | student1 | {"q_nps": 9} |
    When I am on the "My survey" "academicsurvey activity" page logged in as "teacher1"
    And I navigate to "Results" in current page administration
    Then I should see "Results appear when at least 3 people have answered."
    When I press "Export"
    Then the "Download" "button" should be disabled
    When I am on the "My survey" "academicsurvey activity" page logged in as "student1"
    Then I should not see "Results"

  Scenario: A tutor sees the people of the own group with their names, and not those of a group for messages
    Given the following "users" exist:
      | username | firstname | lastname |
      | tutor1   | Tina      | Tutor    |
    And the following "courses" exist:
      | fullname  | shortname | groupmode |
      | Chemistry | CHE       | 1         |
    And the following "course enrolments" exist:
      | user     | course | role    |
      | tutor1   | CHE    | teacher |
      | student1 | CHE    | student |
      | student2 | CHE    | student |
    And the following "groups" exist:
      | name      | course | idnumber | participation |
      | Lab A & B | CHE    | lab      | 1             |
      | Lunch     | CHE    | lunch    | 0             |
    And the following "group members" exist:
      | user     | group |
      | tutor1   | lab   |
      | student1 | lab   |
      | tutor1   | lunch |
      | student1 | lunch |
      | student2 | lunch |
    And the following "activities" exist:
      | activity       | name    | course | kanonymity_min |
      | academicsurvey | Lab day | CHE    | 1              |
    And the following "mod_academicsurvey > versions" exist:
      | survey  |
      | Lab day |
    And the following "mod_academicsurvey > responses" exist:
      | survey  | user     | answers      |
      | Lab day | student1 | {"q_nps": 9} |
      | Lab day | student2 | {"q_nps": 9} |
    When I am on the "Lab day" "academicsurvey activity" page logged in as "tutor1"
    And I navigate to "Results" in current page administration
    Then the "Group" select box should contain "Lab A & B"
    And the "Group" select box should not contain "Lunch"
    When I press "Export"
    And I set the field "File" to "Table as text (CSV)"
    Then the export of the survey should contain "Sam One"
    And the export of the survey should not contain "Sam Two"
