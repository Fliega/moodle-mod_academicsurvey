# Test plan

Tester: ______  Date: ______  Plugin version: ______  Moodle: ______  PHP: ______  Database: ______  Browser: ______

Copy this file before you tick anything. The numbers of the cases stay the same; new cases get new numbers.

## Setup

- A test site with Moodle 4.5 to 5.3 and PHP 8.2 or later on PostgreSQL or MariaDB, with cron running. Never use a production
  site: the script below creates accounts.
- *Site administration > Development > Debugging*: level DEVELOPER, messages displayed.

```bash
php mod/academicsurvey/tests/fixtures/real_course.php --learners=60 --password='choose one'
```

In Moodle 5.1 and later the path starts with `public/`. The script prints the addresses and names. It is only in the
repository, not in the ZIP file of a release.

## Test data

`N` stands for the number of the course, for example `surv1teacher` in the course SURV1.

| What | Details |
| --- | --- |
| Course | "Research methods A & B", groups Seminar 1 to Seminar 6, and "Two people" |
| "Course evaluation" | Stores names, answers can be changed for one day, 10 points |
| "Start of term", "End of term" | Pseudonyms, linked with each other |
| "Anonymous feedback" | Anonymous |
| "Small seminar" | Anonymous, with 4 responses and a smallest group of 5 |
| Questions | Three pages with every type of question, a condition, a placeholder, a hidden value and a calculated field |
| `survNteacher` | Teacher who edits |
| `survNtutor` | Teacher who does not edit, member of Seminar 1 |
| `survNnogroup` | Teacher who does not edit, in no group |
| `survN1`, `survN7` ... | Learners of Seminar 1; `survN2`, `survN8` ... of Seminar 2 |
| The last learner | Has not answered anything (`survN60`) |
| The one before | Has left a draft in the surveys with names and pseudonyms (`survN59`) |

Every twentieth learner has hurried. The texts hold `p<0.05`, `A & B`, `=1+1`, 1,775 characters, two lines, and one line in
Arabic, Greek, Cyrillic, Thai, Tamil and Chinese letters with an emoji.

## Automatic tests

From the folder of Moodle:

| What | Command | Passed when |
| --- | --- | --- |
| Unit tests | `vendor/bin/phpunit --testsuite mod_academicsurvey_testsuite` | OK, no failures |
| One unit test | `vendor/bin/phpunit --filter test_letters_in_summary mod/academicsurvey/tests/local/export_builder_test.php` | OK |
| JavaScript in `amd/src` | `node --test 'tests/js/*.test.mjs'` in the folder of the plugin, Node.js 22.15 or later | `fail 0` |
| Browser | `php admin/tool/behat/cli/run.php --tags=@mod_academicsurvey` | all scenarios passed |
| One scenario | add `--name="Translate a survey"` | 1 scenario passed |

From `frontend/` in the folder of the plugin, after `npm ci`: `npm run typecheck` and `npm test` pass, and `npm run build` leaves
`dist/` unchanged.

## Short round

About 15 minutes.

- [ ] TP-01 As `survN60`, open "Course evaluation" and choose *Next page*. The page asks for the two required answers.
- [ ] TP-02 Choose 3. The question "You chose 3. Why?" appears. Write "n<30 is weak". After a few seconds the page says *Saved*.
- [ ] TP-03 Load the page again. The answers are there.
- [ ] TP-04 Answer all three pages and submit. The page thanks, the activity is done, the gradebook shows 10 points.
- [ ] TP-05 Change an answer and update. There is still one response.
- [ ] TP-06 Open "Anonymous feedback" as the same person. The page says that the name is not stored and that the answers stay in
  the browser tab.
- [ ] TP-07 As `survNteacher`, open *Results* of "Course evaluation". Every question has a table or a list of texts.
- [ ] TP-08 Choose the quality *Only conspicuous responses*, then a group. The numbers change.
- [ ] TP-09 Download the Excel workbook, the CSV file and the PDF summary, and open them.
- [ ] TP-10 *Results* of "Small seminar" shows no answers, and downloads are refused.
- [ ] TP-11 *Questions*: change a text, save the draft, load the page. The draft is there, learners still see the old text.
- [ ] TP-12 *Test* shows the survey and stores nothing.
- [ ] TP-13 Open survey, results and questions at 390 pixels. Only wide tables scroll sideways.
- [ ] TP-14 The console of the browser is empty, and no page shows a PHP notice.
- [ ] TP-15 On Moodle 4.5, open survey, results and questions. Select boxes have a border, the note above the questions is grey,
  and headings for screen readers are not visible.

## Answering

- [ ] TP-20 Answer every type of question: choice with *Other*, ranking with the buttons, both matrices, slider with the arrow keys,
  table with two rows, a point on the image, a file. The export shows exactly these answers.
- [ ] TP-21 More than two choices in "What do you use?" and the number 25 in "Your term" are refused, with the reason.
- [ ] TP-22 Hours "8,5" in the table are refused with a hint to use a point.
- [ ] TP-23 A file named `no.exe` is refused.
- [ ] TP-24 *Show one question at a time*, answer some, and switch back. Nothing is lost.
- [ ] TP-25 Choose 3, write a reason, then change to 9. The reason is not in the stored response.
- [ ] TP-26 `<b>x</b>` and `p<0.05` in a text are shown as typed in the results.
- [ ] TP-27 Click *Submit* twice fast. One response is stored.
- [ ] TP-28 Four submissions of the same person at the same moment store one response, in every kind of anonymity.
- [ ] TP-29 Requests with unknown options, rows, versions, negative or huge numbers, or lists instead of texts are refused by the
  server.

## Dates, limits and messages

- [ ] TP-30 Before the opening and after the closing date the page says so, and a request is refused. (Browser test)
- [ ] TP-31 A limit of one response closes the survey for the second person. (Browser test)
- [ ] TP-32 Set a reminder and a closing date, and run the task *Find surveys that close soon* and cron. Only those who have not answered
  get a message, and only once.
- [ ] TP-33 A message to staff is sent after a submission. In an anonymous survey it names nobody.

## Anonymity and results

- [ ] TP-40 "Anonymous feedback": the row in `academicsurvey_responses` has no user and no exact time, and the log has no number of a
  response.
- [ ] TP-41 "Start of term": the row has a key and no user. Results and downloads show no name.
- [ ] TP-42 The kind of anonymity cannot be changed any more once somebody has started.
- [ ] TP-43 Filter by the group "Two people": nothing is shown. Two filters that differ by fewer than five people do not give away
  their answers.
- [ ] TP-44 *Comparison* of two questions hides small cells, together with a second one, so that nobody can subtract.
- [ ] TP-45 Tag a text with "n<30 & more". The tag is shown as typed and can be used as a filter. (Unit test)
- [ ] TP-46 Compare the numbers of one question with a count of the CSV file.
- [ ] TP-47 In the CSV file, an answer such as `=1+1` is not read as a formula by a spreadsheet.
- [ ] TP-48 *Changes over time* of "Start of term" and "End of term" shows people who answered both.
- [ ] TP-49 Copy the course and open *Changes over time* again. Surveys of the other course have its short name in front. (Unit test)
- [ ] TP-50 A question with Arabic letters, an emoji and Chinese letters: the PDF summary opens, Arabic letters are joined, the
  others are boxes. With `$CFG->pdfexportfont = 'kozminproregular'` the Chinese letters are printed. (Unit test)
- [ ] TP-51 Use a photo taken with a phone held upright in a question with points on an image, and mark a detail near a corner. The
  PDF summary shows the photo as the results page does, with the point on the same detail. Repeat it with a PNG file. (Unit test
  for all eight orientations)

## Templates and other courses

- [ ] TP-55 Make a template from a survey, add it to a category with several courses, and run cron. Every course has the survey.
  Adding it again changes nothing.
- [ ] TP-56 *Results across courses* leaves out courses with fewer answers than the smallest group.
- [ ] TP-57 A locked question of a template cannot be changed in a survey. Own questions can be added.
- [ ] TP-58 Translate a survey and answer it in the other language. Change the question: people see the new original.

## Refused access

- [ ] TP-60 A learner opens *Results*, *Questions* and the address of an export: refused.
- [ ] TP-61 `survNtutor` sees *Results*, but not *Questions*.
- [ ] TP-62 With separate groups in "Course evaluation", the table of responses has only Seminar 1 for `survNtutor`, and is refused for
  `survNnogroup`.
- [ ] TP-63 Somebody who is not in the course and a visitor without a login get nowhere.
- [ ] TP-64 Templates and results across courses are open to managers only.

## Failures

- [ ] TP-70 Switch the network off while answering. The page says that the answers could not be saved, and saves them when the
  network is back.
- [ ] TP-71 Log out in a second tab, write on and click *Submit*. The page stays and says that you are no longer logged in. Log in
  again in the second tab, go back and submit: everything is stored.
- [ ] TP-72 Let the request for a draft hang, for example with a breakpoint in `save_draft`, and submit. The survey is submitted after
  30 seconds at most.
- [ ] TP-73 With 7 seconds for each answer of the server, click *Submit* twice: one complete response.
- [ ] TP-74 Two teachers edit the same questions. The second one to save is told, and nothing is overwritten.
- [ ] TP-75 Close the tab while *Publish* is running. The browser asks.
- [ ] TP-85 Open each form (template, its courses, translation, download of the results), log out in a second tab, send the form and
  log in. The same form is open again, without an error.
- [ ] TP-87 Hide the survey, or fill it up to its limit, while somebody answers: a clear message when submitting.
- [ ] TP-88 Answer the same survey in two tabs and submit both: one response, and the second tab says why.
- [ ] TP-89 Log out in a second tab and log in as somebody else. The first tab sends nothing in the name of the second person.

## Backup, reset and privacy

- [ ] TP-80 Back the course up with user data and restore it twice. Responses, files, times and grades are the same. Drafts under a
  pseudonym are left out.
- [ ] TP-81 Copy an activity: questions, no responses.
- [ ] TP-82 Reset the course with *Delete all survey responses*. Results are empty, the questions are still there.
- [ ] TP-83 Export the data of `survN1`: the own answers with names and pseudonyms, nothing of others, nothing of the anonymous
  surveys except that they were answered.
- [ ] TP-84 Delete the data of `survN1`. The number of responses goes down by one in the surveys with names and pseudonyms.
- [ ] TP-86 Put a tutor and a learner of another group into a group without participation. The tutor does not see the answers of the
  learner, neither in the results nor in the download.
- [ ] TP-90 Submit a file in a survey without names. In the table `files`, all times of this response are the start of the day.
- [ ] TP-91 Call a template "p<0.05 & more". The title is complete in the list and in the form.

## Real test

Run the script twice, with 12 and with 300 learners, on Moodle 5.3 and PostgreSQL 18.

1. As the last learner, answer all surveys (TP-01 to TP-06, TP-20).
2. As teacher, compare all numbers of one survey with the answers in the script. Use filters, comparison, tags and downloads.
3. Look at the two linked surveys, and at a template in three courses.
4. End the session, switch the network off, let a request hang and slow the server down (TP-70 to TP-73).
5. Back up, restore twice, reset, export and delete (TP-80 to TP-84).
6. Look at all pages at 390, 768, 1366 and 1920 pixels, light and dark.
7. Read the PHP log. It has no line from the code of the plugin.

To count the queries, set `$CFG->perfdebug = 15` and read the foot of the page.

| Measured with 1.0.2 | 12 learners | 300 learners | Limit |
| --- | --- | --- | --- |
| Queries, overview of the teacher | 67 | 67 | the same for both sizes |
| Queries, page with the results | 62 | 62 | the same for both sizes |
| Queries, page with the questions | 61 | 61 | the same for both sizes |
| Time, any of these pages | 0.4 s | 0.4 s | 1 s |
| Queries, two linked surveys | | 90 | |
| Any download | | 0.3 s | 10 s |
| Script for the course | 2.2 s | 36 s | |

Measured on a laptop with all services in containers.

## Tracing a bug

- Tables: `academicsurvey_responses` (one row for each response, `status`, `answers_json`), `academicsurvey_ans_items` (one row for
  each answer, for the results), `academicsurvey_participants` (who has submitted and how often), `academicsurvey_versions` (the
  questions of a version).
- Nobody can answer: the questions are not published, a limit is reached, or the dates are over.
- Results are empty: compare the number of responses with *Smallest group in reports* in the settings of the activity.
- A survey from a template is missing in a course: it is created by cron. Look at *Site administration > Server > Tasks > Ad hoc
  tasks*.
- The page of the survey stays empty: read the console of the browser, and purge the caches after a new build.

A bug report needs the versions from the first line, the role, the kind of anonymity, the steps, and the message with debugging on.
