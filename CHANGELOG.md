# Changelog

## 1.0.4

2027-01-01

- Every template and stylesheet names its copyright holder and licence, as Moodle asks for. Nothing changes in use.

## 1.0.3

2027-01-01

Privacy and security fixes. Updating is recommended for every site.

- Surveys without names and with a question for files: the folder of the files kept the second at which a response was submitted.
  Together with the logs of the site, somebody with access to the database or to a backup could have found out who it was. Only
  the day is stored now, as everywhere else, and the daily task corrects what is stored already.
- Separate groups: a group that is only used for messages no longer shows a tutor the answers and names of its members.
- When the login ends while somebody answers or edits questions, the page stays and says what to do. After a new login in another
  tab it goes on, for the same person only.
- Saving in the background while somebody logged in again in another tab could end the new login at once. The page waits now until
  the person is back.
- A server that does not answer no longer blocks loading, submitting, publishing and the results. After a timeout the page no longer
  claims that nothing was submitted.
- After a new login, the forms for templates, translations and downloads open again. Before, they ended with "A required parameter
  (id) was missing".
- Titles and categories of templates can contain texts such as "p<0.05".
- Reminders are not sent to people who have left the course meanwhile, or for a survey that was hidden.

## 1.0.2

2026-12-26

- Answers that are being saved while the session ends are not lost without a warning any more. The browser asks before the login
  page opens. The same applies to questions that are being published.
- A request for a draft that never gets an answer no longer blocks *Submit*. It counts as failed after 30 seconds.
- The PDF summary shows Arabic, Thai, Tamil and other letters. Before, they were boxes, and Arabic letters together with an emoji
  or with Chinese letters ended the download with an error.
- Photos of phones in questions with points on an image are upright in the PDF summary, as they are in the browser. They could be
  turned or mirrored, with the points in the wrong places.
- Texts can have tags such as "n<30" or "p<0.05". Before, these were refused.
- On Moodle 4.5, the note above the questions is grey, as on newer versions.
- Linked surveys of other courses are listed with the short name of the course. In a copied course, all names were the same.
- Test plan, and a script for a course with test data.

## 1.0.1

Security and privacy fixes. Updating is recommended for every site.

- Surveys without names: limits with a condition cannot be added or changed any more once somebody has submitted a response, and
  have to be at least as large as the smallest group of the survey. Otherwise they could show how single people have answered.
- Surveys without names: the smallest group can only be raised once somebody has started to answer.
- Surveys that store names: the separate groups of a course now work as described. Teachers who see only their own groups get
  only the responses of these in the table with one row for each response, and only messages about these. Before, they got those
  of all groups.
- Webhooks no longer send the name of the person if the survey stores it in a hidden value or a calculated field.
- Files of responses can only be downloaded from the page with the results, not by the number of the response.
- The permission to edit questions is marked as a risk for personal data, because messages and webhooks can send answers.

## 1.0.0

First stable version.

- The results of surveys with many thousands of responses no longer run out of memory, and other pages of the same person do
  not wait for them.
- Wide tables in the results can be scrolled with the keyboard.
- Chosen numbers, points and bars can be seen in the high contrast modes of operating systems, and the grey of the 0 to 10
  scale has more contrast.
- README with first steps, screenshots, accessibility and known limits.

## 0.9.0

For testing only.

- Templates for the whole site, made from a survey with its images and translations. Locked templates protect their questions.
- Add a survey from a template to many courses or a category at once. The surveys can be published and linked right away.
- Compare the results of a template across courses. Only questions that are still the same as in the template count.
- See how the answers of the same people have changed between two linked surveys, without seeing who they are.
- Translate surveys into the languages of the site. Outdated translations are not shown to people.

## 0.8.0

For testing only.

- Limits for the number of responses, in total or for people with certain answers. A limit closes the survey, skips the
  remaining questions or hides a page. Two people who submit at the same moment never share the last place.
- Messages to staff about new responses, with conditions and placeholders.
- Webhooks to servers that the administrator allows. They are off by default.
- Surveys without names collect new responses and report them once a day, without answers and only if there are enough.
- Confirmations for people who have submitted, and one reminder before the survey closes for everybody who has not.
- Opening and closing dates appear in the calendar and the timeline.

## 0.7.0

For testing only.

- Download the results as an Excel workbook, as CSV tables or as a PDF summary to print.
- Chosen answers as texts, as numbers for statistics software, or both side by side. A list of all questions explains the
  numbers.
- Surveys that store names: one row for each response with name, groups, time and quality. Teachers who see only their own
  groups get only the responses of these.
- Surveys without names: rows have no name, no time and no order. Rare choices are hidden, and texts are in a table of their
  own, so they do not lead to the other answers of a person.
- Texts that start like a formula cannot run in a spreadsheet.

## 0.6.0

For testing only.

- Page with results: turnout, response time, quality flags and a summary of every question, in tables with bars.
- Compare answers between groups: by another question, or by group and cohort in surveys that store names.
- Read texts and files in all privacy modes, and give them tags. Tags stay when somebody changes other answers.
- Filter by quality, period, group and cohort. Surveys without names allow only one filter or comparison at a time.
- Results of small groups are hidden, together with enough others that they cannot be worked out by subtracting. The smallest
  group is set in the survey.
- Answers to all versions of a survey count together. Questions that are no longer asked are marked.
- Texts have no dates, and their order does not follow that of the responses.

## 0.5.0

For testing only.

- Four more types of questions, for answering and creating: ranking, table with rows, points on an image, and file upload.
- One question at a time instead of whole pages. Surveys can let people switch between both.
- Options can appear in a random order, which stays the same for a person. Single options can always be at the end.
- Uploaded files are checked for type and size and scanned by the antivirus of the site. Only people who can see reports can
  download them. Files that nobody submits are deleted after two days.
- Files and images are part of backups, privacy exports and deletion.
- Images need a description, so people who cannot see them can answer too.

## 0.4.0

For testing only.

- Page for creating questions: add, edit, copy, drag and delete questions and pages, change the type of a question, undo and
  redo. Lists of options can be pasted.
- Advanced mode with help texts, limits, input masks and patterns, numbers of options, conditions, hidden values and
  calculated fields.
- Drafts are saved while you work and do not change what people answer. Publishing creates a new version. If two people edit
  at the same time, the second one is told instead of overwriting the first.
- Problems are explained at the question they belong to.
- Test the survey with a role, a group and values in the link, without storing anything.
- The type of a published question cannot change under the same key, so reports never mix different answers.
- Questions of locked templates are protected on the server.

## 0.3.0

For testing only. There is still no page for creating questions.

- Page for answering with single and multiple choice, matrix, 0 to 10 scale, slider, short and long text, and information blocks.
- Conditions, calculated fields and placeholders react while people answer. The server checks everything again.
- Drafts are saved on the server. In anonymous surveys they stay in the browser tab.
- People can change their answers for as long as the settings allow. They keep the version of the questions they answered.
- Responses are flagged if they were given in a hurry or with the same answer in every row.
- Anonymous surveys store only the day of a response, and not how long it took.
- Guests cannot answer, because they all share one account.
- Database: the time of submission has its own field, and numbers in answers can have up to 16 digits before the point.

## 0.2.0

For testing only. Questions still cannot be created or answered on the page.

- Format for questions, with twelve question types, conditions, calculated fields and placeholders in texts.
- The server checks questions before they are saved, and works out again which answers count when a response is submitted.
- Anonymous surveys cannot store or show anything about the person, and cannot read values from links.
- The page of a survey loads its own script and stylesheet, without requests to other servers.

## 0.1.0

First version, for testing only. Questions cannot be created or answered yet.

- Survey activity with opening and closing dates, repeated responses and time to edit answers.
- Privacy modes: names, pseudonyms or anonymous.
- Surveys of a course can be linked to compare the responses of the same people.
- Activity completion and grade for submitting.
- Backup, restore, duplication, course reset and privacy requests.
