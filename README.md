# Academic Survey (mod_academicsurvey)

![Moodle 4.5 to 5.3](https://img.shields.io/badge/Moodle-4.5%20to%205.3-f98012)
![PHP 8.2+](https://img.shields.io/badge/PHP-8.2%2B-777bb4)
![License GPL v3 or later](https://img.shields.io/badge/license-GPL%20v3%2B-blue)

A Moodle activity for surveys: course evaluations, feedback and research.

**Early version (alpha):** surveys can be created, answered and evaluated, but not exported yet. Do not use it in real
courses.

## What it does so far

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
- **Quality flags** for responses that were given in a hurry or with the same answer in every row. They never block anybody.
- **Linked surveys:** surveys of a course can be grouped, so responses of the same people can be compared later.
- **Results:** a summary of every question, comparisons between groups, and texts with tags. Filters for quality, period, group
  and cohort.
- **Export** as an Excel workbook, CSV or a PDF summary. Tables can have texts, numbers for statistics software, or both.
- **Small groups stay hidden** in all results, together with enough others that nobody can work them out by subtracting.
- **Completion and grades:** submitting a survey can complete the activity and give the full grade.
- **Backup, restore, duplication and course reset.**
- **Privacy API:** responses with names or pseudonyms are exported and deleted on request.
- **Logic for questions:** twelve question types, conditions, calculated fields and placeholders. The server checks
  everything the browser works out.

## Planned

Quotas, reminders, webhooks and a template bank.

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

When a backup is restored on another site, pseudonyms are removed, because only the original site can compute them.

## Capabilities

| Capability | Default | Allows |
| --- | --- | --- |
| `mod/academicsurvey:addinstance` | Teacher, Manager | Add a survey to a course |
| `mod/academicsurvey:build` | Teacher, Manager | Edit and publish questions |
| `mod/academicsurvey:submit` | Student, Non-editing teacher, Teacher | Answer a survey |
| `mod/academicsurvey:viewreports` | Non-editing teacher, Teacher, Manager | View reports of a survey |
| `mod/academicsurvey:viewglobalreports` | Manager | View reports across courses |
| `mod/academicsurvey:managetemplates` | Manager | Manage templates of the site |

## Installation

1. Copy the plugin to `mod/academicsurvey` (Moodle 5.1 and later: `public/mod/academicsurvey`), or upload the ZIP file under
   *Site administration > Plugins > Install plugins*.
2. Visit *Site administration > Notifications*.

Requires Moodle 4.5 LTS or later and PHP 8.2 or later. Uninstalling deletes all surveys and responses.

The plugin makes no requests to other servers. The bundled libraries are listed in `thirdpartylibs.xml`, their licences are in
`dist/licenses.md`, `dist/licenses-builder.md` and `dist/licenses-report.md`.

## License

GNU GPL v3 or later. Copyright 2026 [Fliega](https://github.com/Fliega). Use at your own risk.
