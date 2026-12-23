# Academic Survey (mod_academicsurvey)

![Moodle 4.5 to 5.3](https://img.shields.io/badge/Moodle-4.5%20to%205.3-f98012)
![PHP 8.2+](https://img.shields.io/badge/PHP-8.2%2B-777bb4)
![License GPL v3 or later](https://img.shields.io/badge/license-GPL%20v3%2B-blue)

A Moodle activity for surveys: course evaluations, feedback and research.

![Answering a survey with a 0 to 10 scale, a matrix and a slider](docs/screenshots/answer.png)

## First survey

1. Add an *Academic Survey* to a course. Decide under *Privacy* whether names are stored. This is locked once somebody has
   started to answer.
2. Follow *Add questions*, add what you want to ask, and try it with *Test*.
3. Press *Publish*. Until then, nobody can answer.
4. Look at *Results* when enough people have answered, and download them there under *Export*.

## Features

- **Activity with settings** for opening and closing dates, repeated responses and time to edit answers.
- **Three privacy modes:** store names, store a pseudonym, or anonymous. The mode is locked once somebody has started to answer.
- **Page for creating questions:** add, edit, drag and copy questions, with undo. Advanced mode adds conditions, limits, hidden
  values and calculated fields.
- **Drafts and versions:** changes stay in a draft until they are published. Published versions never change, and people finish
  the version they have started.
- **Test** a survey as somebody with a certain role or group, without storing anything.
- **Page for answering:** several pages with a progress bar, conditions that react at once, and checks while people answer.
  Choices, ranking, matrix, 0 to 10 scale, slider, short and long text, tables with rows, points on an image, file upload and
  information blocks.
- **One question at a time:** as an alternative to whole pages. Surveys can let people choose.
- **Random order** of options, with some of them always at the end.
- **Drafts** are saved while people answer, so they can continue on another device. In anonymous surveys the draft stays in the
  browser tab.
- **Changing answers** after submitting, for as long as the teacher allows. Not in anonymous surveys.
- **Limits for responses,** in total or for certain people. When a limit is reached, the survey closes, or these people skip the
  remaining questions or a page.
- **Messages to staff** after submitting, if the answers meet a condition. Surveys without names report several responses
  together.
- **Webhooks** that send responses to servers the administrator has allowed.
- **Confirmations** for people who have submitted, and a **reminder** before the survey closes for those who have not.
- **Calendar:** opening and closing dates appear in the calendar and the timeline, and can be moved there.
- **Quality flags** for responses that were given in a hurry or with the same answer in every row. They never block anybody.
- **Linked surveys:** surveys can be grouped to see how the answers of the same people have changed, for example between the
  start and the end of a term.
- **Templates:** make a template from a survey, and start other surveys from it. Locked templates let teachers add questions of
  their own, but not change those of the template.
- **Surveys for many courses:** add a template to chosen courses or to all courses of a category in one step, and compare the
  results across courses.
- **Translations** into the languages of the site. If a question changes, people see the new original until somebody has
  translated it again.
- **Results:** a summary of every question, comparisons between groups, and texts with tags. Filters for quality, period, group
  and cohort.
- **Export** as an Excel workbook, CSV or a PDF summary. Tables can have texts, numbers for statistics software, or both.
- **Small groups stay hidden** in all results, together with enough others that nobody can work them out by subtracting.
- **Completion and grades:** submitting a survey can complete the activity and give the full grade.
- **Backup, restore, duplication and course reset.**
- **Privacy API:** responses with names or pseudonyms are exported and deleted on request.
- **Logic for questions:** twelve question types, conditions, calculated fields and placeholders. The server checks
  everything the browser works out.

## Screenshots

| | |
| --- | --- |
| ![Questions in the builder, with the advanced settings of a question next to them](docs/screenshots/builder.png) | ![Results with the Net Promoter Score and bars for every answer](docs/screenshots/results.png) |
| ![The same results in dark mode](docs/screenshots/results-dark.png) | ![Results of a template, compared across courses](docs/screenshots/courses.png) |

## Privacy

| Mode | In the response | Can the site find the responses of a person? |
| --- | --- | --- |
| Store names | User ID | Yes |
| Store a pseudonym | Key made from user ID and a secret of the site | Yes, by computing the key again |
| Anonymous | Neither | No |

In all modes, the plugin stores who has submitted and how often, without a link to the response. Moodle's log also records who
submitted and when.

Anonymous surveys store only the day of a response, and not how long it took, because Moodle's log would otherwise lead from
the time to the person.

Results are shown only if enough people have answered. The smallest group is a setting of the survey. This also applies to texts
and files, which appear without a date and in no particular order. Surveys without names allow only one filter or comparison at a
time, because several of them together could single somebody out. Somebody who looks at the results again and again while answers
come in can still see what has changed, so it is best to wait until the survey has closed.

Tables with one row for each response are different, because a row shows everything a person has answered. In surveys without
names they have no names, times or texts, are not in the order of the responses, and hide choices that few people made.
Numbers, places in rankings and points are not hidden. Still, several answers together can be enough to recognise somebody.
Store such files as carefully as personal data.

Uploaded files are stored without the person in surveys without names. The files themselves can still contain a name, for
example in their properties, and anonymous surveys warn about that. Files that nobody submits are deleted after two days.

"Anonymous" has limits: somebody with access to the database, the server logs or a backup with user data may be able to draw
conclusions from the order and time of submissions. Whether this is enough for your study is for your ethics board to decide.

Messages and webhooks follow the same modes. In surveys that store names, they can start right after a response and contain its
answers. In all others, new responses are collected. Once a day, if there are at least as many as the smallest group, staff learn
how many of them meet the condition, or only that some do if the number is too small. Conditions that fit only one person can
still say something about them, so keep them simple.

Reports across courses contain no texts, files or names. Each survey keeps its own smallest group there, and a total appears only
if it does not show a small group. The page "Changes over time" matches people by user or pseudonym and shows results only if
enough people have answered both surveys, without saying who they are. It is not possible for anonymous surveys.

When a limit is reached, people who start the survey notice it. In surveys without names, a limit with a condition has to be at
least as large as the smallest group, and once somebody has submitted a response it can only be removed, not added or changed.
The smallest group of these surveys can only be raised once somebody has started to answer.

If the course uses separate groups, teachers who see only their own groups get only the responses of these in the table with one
row for each response, and only messages about these. All other results of a survey are not limited by group: numbers, texts and
files are those of everybody, also in surveys that store names. Give the permission to view reports only to people who may see
them.

When a backup is restored on another site, pseudonyms are removed, because only the original site can compute them.

## Capabilities

| Capability | Default | Allows |
| --- | --- | --- |
| `mod/academicsurvey:addinstance` | Teacher, Manager | Add a survey to a course |
| `mod/academicsurvey:build` | Teacher, Manager | Edit and publish questions |
| `mod/academicsurvey:submit` | Student, Non-editing teacher, Teacher | Answer a survey |
| `mod/academicsurvey:viewreports` | Non-editing teacher, Teacher, Manager | View reports of a survey |
| `mod/academicsurvey:viewglobalreports` | Manager | Compare the results of a template across courses |
| `mod/academicsurvey:managetemplates` | Manager | Make, change and delete templates, and add them to courses |

## Installation

1. Copy the plugin to `mod/academicsurvey` (Moodle 5.1 and later: `public/mod/academicsurvey`), or upload the ZIP file under
   *Site administration > Plugins > Install plugins*.
2. Visit *Site administration > Notifications*.

Requires Moodle 4.5 LTS or later and PHP 8.2 or later. Uninstalling deletes all surveys and responses.

The plugin makes no requests to other servers, unless you allow webhooks. The bundled libraries are listed in `thirdpartylibs.xml`, their licences are in
`dist/licenses.md`, `dist/licenses-builder.md` and `dist/licenses-report.md`.

## Webhooks

Webhooks are off by default. To use them, allow them under *Site administration > Plugins > Activity modules > Academic Survey*
and list the servers that surveys may send data to. The list of blocked hosts in Moodle's HTTP security settings applies as
well. Teachers can then add webhooks to their surveys in advanced mode.

The plugin sends a POST request with JSON:

```json
{
  "action": "action_1",
  "survey": {"cmid": 12, "courseid": 3},
  "response": {"id": 45, "timesubmitted": 1767268800, "answers": {"q_1": 9}}
}
```

Surveys without names send `"digest": {"matches": 7, "total": 20}` instead of `response`. `matches` is `null` if the number could
lead to single people. `answers` leaves out hidden values with the name of the person, and calculated fields that use them. If the
other server does not answer with a status from 200 to 299, Moodle tries again later.

## Templates

Templates are made on the page *Templates* of a survey with finished questions. Managers find the list of all templates in the
navigation of course categories, on the page with the surveys of a course, and administrators also under *Site administration >
Courses*. The questions of a template never change, because reports compare the surveys that use it. For other questions, make a
new template.

To add a template to courses, a manager also needs the right to add activities there. Other systems can use the web service
`mod_academicsurvey_bulk_deploy`.

## Accessibility

All pages can be used with the keyboard and a screen reader, at 320 pixels width and in dark mode (Moodle 5.3). Things that need
a pointer have another way: buttons move questions, and sliders move points on an image. The tests check the pages with axe
against WCAG 2.2, levels A and AA. This does not replace a test with people who use assistive technology. If something does not
work for you, please open an issue.

## Large surveys

The results are worked out when somebody opens them. With 20,000 responses to 24 questions and rows, this took 2 to 3 seconds
and 140 MB of memory on a developer machine, and a workbook with all tables 6 seconds and 160 MB. The plugin raises PHP's
memory limit to Moodle's *Extra PHP memory limit* for that, so increase this setting if you expect much larger surveys.

## Known limits

- Reports use the original texts of a survey, not its translations.
- Files that people have uploaded are listed in exports by name. Download them on the page with the results.
- Groups and cohorts are not available for comparisons in surveys without names, because they could single somebody out.
- The Moodle app opens surveys in the browser.

## Cron

Messages, webhooks, confirmations and reminders are sent by Moodle's cron, which has to run regularly. It also adds the surveys
from templates to courses.

## License

GNU GPL v3 or later. Copyright 2026 [Fliega](https://github.com/Fliega). Use at your own risk.
