# Listing for the Moodle Marketplace

## Name

Academic Survey: course evaluation and questionnaires

## Short summary

Survey activity for Moodle: course evaluations, student feedback and research questionnaires with conditional questions, named, pseudonymous or anonymous answers, templates for many courses and Excel export. Moodle 4.5 to 5.3.

## Description

The evaluation was called anonymous. The teacher opened the results on the first evening, when three students had answered. One of the three was angry, and after the last lecture it was not hard to guess who.

No name was stored, and still it went wrong. Academic Survey tries to prevent this. It is a Moodle activity for course evaluations, feedback and questionnaires in research. Teachers add it to a course like a quiz, students answer it there, and the results stay in Moodle.

**The same evening with this plugin**

You set the smallest group to five, which is also the default. After three answers the results page shows no numbers and no texts. They appear with the fifth. In surveys without names the number can be raised later but not lowered, and the lowest possible value is three.

The same rule holds inside a report. If only two people chose an answer you filter by, their results are hidden, together with enough others that nobody can find them by subtraction.

**Names, pseudonyms or anonymous?**

You decide this in the settings of the survey, and it is locked as soon as somebody starts to answer. The students are told which one it is.

- With names, reports show who said what.
- With pseudonyms, nobody sees a name, but you can compare the answers of the same people in September and in January.
- Anonymous responses contain neither a name nor a key, and only the day, not the time.

Even then Moodle notes that a person has taken part, and when. Somebody with access to the database, the logs or a backup might draw conclusions from it. If you do research, show this paragraph to your ethics board. The plugin cannot decide for them whether it is enough.

**Questions that follow from answers**

Question 4 asks about the pace of the lectures. Whoever chooses "too fast" is asked in which week they lost the thread. Everybody else goes on to question 5. There are twelve kinds of questions, among them ranking, a matrix, a slider, points on an image and file upload.

Try the survey in the test mode, then publish it. Nobody can answer before that. If you change something later, people who have already begun finish the version they started with.

**The same evaluation in forty courses**

A manager makes one template and adds it to selected courses or a whole category. If the template is locked, teachers can add questions of their own but not change yours. The results can be compared across courses, without texts or names. You find this under Site administration > Courses > Survey templates.

**Please check this if you work with groups**

Separate groups do not limit the results. A teacher who may see the reports sees the numbers and texts of everybody. Only the table with one row for each response is limited to their own groups. Such a row can also give a person away, even without a name, so treat this file as personal data.

**Tried and not tried**

I tried it with 300 test students and 1196 responses, in Chrome. I have not tried Firefox, Safari, a screen reader, or a full lecture hall that submits in the same minute. In the Moodle app, surveys open in the browser.

**What your server needs**

PHP 8.2 or later, also on Moodle 4.5, and a running cron for reminders, messages and templates. No additional plugin is needed. If you remove the plugin, all surveys and responses are deleted, so export them before.

**Data requests and webhooks**

Responses with names or pseudonyms can be exported and deleted for a person through the Privacy API. Anonymous ones cannot, because nobody knows whose they are. Everything stays on your site unless an administrator allows webhooks and lists the servers that may receive something. They are off at first.

## Pictures

The first picture is the header drawing of the README as a still PNG. The others are screenshots of a running Moodle, in this order:

1. Academic Survey. Question 4 asks about the pace of the lectures. Whoever says too fast gets the question in which week we lost you, all others skip it. Below, what is stored with names, with a pseudonym and anonymously.
2. A survey as learners see it: a scale from 0 to 10, a table with statements to agree or disagree with, and a slider for the hours of work.
3. The editor with three questions: a scale, a matrix with own rows and columns, and a slider with lowest value, highest value and step.
4. The results of 60 answers: response rate, time needed, the share of each score, and the agreement with each statement.
5. The same survey compared across courses and terms. Surveys with few answers are hidden so that nobody can be recognised.

## Tags

survey, questionnaire, course evaluation, student feedback, anonymous survey, research, Net Promoter Score, templates

## Links

- Source code: https://github.com/Fliega/moodle-mod_academicsurvey
- Documentation: https://github.com/Fliega/moodle-mod_academicsurvey#readme
- Issue tracker: https://github.com/Fliega/moodle-mod_academicsurvey/issues
