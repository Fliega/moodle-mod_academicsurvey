# Listing for the Moodle plugins directory

## Name

Academic Survey: course evaluation and questionnaires

## Short summary

Survey activity for Moodle 4.5 to 5.3: course evaluations, student feedback and research questionnaires with conditional questions, named, pseudonymous or anonymous responses, Excel export and reports across courses.

## Description

### One evaluation, sixty courses

At the end of term, a faculty wants the same evaluation in every course. Teachers copy a questionnaire by hand, somebody changes a question, and the results can no longer be compared. Students ask whether their answers are really anonymous, and nobody has a precise answer.

Academic Survey keeps the questionnaire, the responses and the reports in Moodle. A manager can add a template to selected courses or a whole category in one step and compare the results later. Teachers can also build surveys of their own.

### Building a questionnaire

There are twelve question types, among them single and multiple choice, ranking, matrix, a 0 to 10 scale, slider, text, tables, points on an image and file upload. In advanced mode, questions can depend on earlier answers, and responses can be limited by quotas.

A survey is a draft until it is published, and a test mode lets you try it without storing anything. Published versions never change, so people finish the version they started. Questions can be translated into the languages of the site.

### Names, pseudonyms or anonymous

The teacher chooses one of three modes. The choice is locked once somebody has started to answer, and participants are told which mode applies.

- Store names: the response contains the user id. Reports show who gave which answer. This is the default.
- Store a pseudonym: the response contains a key computed from the user id and a secret of the site. Reports show no names, and answers of the same person in linked surveys can be compared. The site can compute the key again, so these responses are personal data.
- Anonymous: the response contains neither a user id nor a key, only the day and not the time. Such responses cannot be changed after submission or linked to another survey.

### Where anonymity ends

In all three modes, the plugin records who has submitted and how often, because completion, grades and reminders need it. The Moodle log also records who submitted and when. Someone with access to the database, the server logs or a backup with user data may be able to draw conclusions from the order and time of submissions. Free texts, uploaded files or a combination of several answers can also give a person away. For a study, your ethics board has to decide whether this is sufficient.

Results stay hidden until enough people have answered. The smallest group is five by default and at least three in surveys without names. Exports with one row for each response need the same care as personal data, even without names.

### Reading the results

Teachers see charts for every question, compare groups in surveys with names, and tag text answers. Responses given in a hurry or with the same answer in every row are flagged, never blocked. Results can be downloaded as an Excel workbook, a CSV file or a PDF summary.

### Roles

- Students and teachers can answer
- Editing teachers and managers add surveys and edit questions
- Non-editing teachers, editing teachers and managers see the reports
- Managers with a role for the whole site maintain templates and compare courses

If your courses use separate groups, note that the summary of a survey covers all participants. Only the table with one row for each response, and messages to staff, are limited to the teacher's own groups.

### GDPR

Responses stay in your Moodle database. Responses with names or pseudonyms can be exported and deleted through the Moodle Privacy API. Anonymous responses cannot, because nothing connects them to a person. Webhooks can send responses to another server. They are off until an administrator allows them and lists the servers.

### First survey

1. Install the plugin and make sure that cron runs. Reminders, messages and surveys from templates depend on it.
2. Add an Academic Survey to a course and choose the mode in the settings.
3. Select Add questions, try the survey in test mode, then select Publish. Nobody can answer before that.
4. Open Results after the survey has closed.

Managers find templates under Site administration > Courses > Survey templates.

### Requirements and limits

- PHP 8.2 or later is needed, also on Moodle 4.5. No other plugin is required.
- The Moodle App opens surveys in the browser.
- Reports show the original texts of the questions, without translations.
- Uninstalling the plugin deletes all surveys and responses.

## Tags

survey, questionnaire, course evaluation, student feedback, anonymous survey, research, Net Promoter Score, templates

## Links

- Source code: https://github.com/Fliega/moodle-mod_academicsurvey
- Documentation: https://github.com/Fliega/moodle-mod_academicsurvey#readme
- Issue tracker: https://github.com/Fliega/moodle-mod_academicsurvey/issues
