# Academic Survey for Moodle

An activity module for course evaluations, feedback and research surveys, with named, pseudonymous and anonymous
responses and reports across courses.

[![CI](https://github.com/Fliega/moodle-mod_academicsurvey/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/Fliega/moodle-mod_academicsurvey/actions/workflows/ci.yml)
[![Release](https://img.shields.io/github/v/release/Fliega/moodle-mod_academicsurvey?include_prereleases&label=release)](https://github.com/Fliega/moodle-mod_academicsurvey/releases)
![Moodle 4.5 to 5.3](https://img.shields.io/badge/Moodle-4.5%20to%205.3-f98012)
[![License: GPL v3 or later](https://img.shields.io/badge/license-GPL--3.0--or--later-blue)](LICENSE)

[Features](#features) · [Compatibility](#compatibility) · [Installation](#installation) · [Privacy](docs/privacy.md) ·
[Webhooks](docs/webhooks.md) · [Changelog](CHANGELOG.md) · [Support](SUPPORT.md)

![Survey page with a scale from 0 to 10, a matrix and a slider](docs/screenshots/answer.png)

## Overview

Evaluations and research surveys need conditional questions, reliable handling of anonymity and results that can be
compared across courses. Academic Survey provides this as a regular Moodle activity, so that responses do not have to be
collected in a separate survey service.

Teachers create questions in a visual editor, test them and publish a version. Institutions can maintain templates, add
them to many courses in one step and compare the results. Activity completion, the calendar, the gradebook, backup and
the Privacy API work as they do in other activities.

## Features

### Creating surveys

- Twelve question types: single and multiple choice, ranking, matrix, 0 to 10 scale, slider, short and long text, tables
  with rows, points on an image, file upload and information blocks
- Conditions, limits, hidden values, calculated fields and placeholders in advanced mode
- Drafts and published versions. Published versions never change, and participants finish the version they have started.
- Test mode as a person with a certain role or group, without storing anything
- Translations into the languages of the site. If a question changes, participants see the new original until it has
  been translated again.

### Answering

- Whole pages with a progress bar, or one question at a time
- Checks while people answer, repeated on the server
- Drafts that are saved while people answer, so that they can continue on another device. In anonymous surveys the draft
  stays in the browser tab.
- Changes after submitting for as long as the teacher allows (not in anonymous surveys)
- Random order of options, with fixed options at the end

### Running surveys

- Opening and closing dates in the calendar, confirmations, and a reminder before the survey closes
- Limits for responses, in total or for certain people. When a limit is reached, the survey closes, or these people skip
  a page or the remaining questions.
- Messages to staff and webhooks after submission
- Activity completion and a full grade for submitting a survey

### Results

- Summary of every question, comparisons between groups, and texts with tags
- Filters for quality, period, group and cohort. Quality flags mark responses given in a hurry or with the same answer
  in every row; they never block anybody.
- Export as an Excel workbook, CSV or PDF summary
- Small groups are hidden in all results, together with enough others that they cannot be worked out by subtraction
- Linked surveys that show how the answers of the same people have changed, for example between the start and the end of
  a term

### Institutions

- Site-wide templates. Locked templates let teachers add questions of their own, but not change those of the template.
- Surveys from a template for selected courses or a whole category in one step
- Comparison of the results of a template across courses

## Screenshots

**Question editor and results**

| | |
| --- | --- |
| ![Question editor with the advanced settings of a question next to it](docs/screenshots/builder.png) | ![Results with the Net Promoter Score and bars for every answer](docs/screenshots/results.png) |
| ![Results in dark mode](docs/screenshots/results-dark.png) | ![Results of a template, compared across courses](docs/screenshots/courses.png) |

## Compatibility

| | |
| --- | --- |
| Component | `mod_academicsurvey` |
| Install path | `mod/academicsurvey` |
| Moodle | 4.5 LTS to 5.3 LTS |
| PHP | 8.2 or later, also on Moodle 4.5 |
| Databases | PostgreSQL and MariaDB (tested) |
| Release | 1.0.2 (stable) |
| Dependencies | No other plugins. React, Tailwind CSS and dnd kit are included, see `thirdpartylibs.xml`. |

## Quality

| What | How much (version 1.0.2) |
| --- | --- |
| Unit tests | 254 tests with 3,882 checks, on Moodle 4.5 (PostgreSQL) and Moodle 5.3 (PostgreSQL and MariaDB) |
| Browser tests | 16 scenarios with 429 steps in Chrome, on Moodle 5.3, with accessibility checks |
| Tests of the pages in the browser | 285 tests of the survey and the builder without a server |
| Trial with learners | 300 learners in five surveys with 1,196 submitted responses; all counts in the reports equal the seeded answers |
| Access | Services called as teacher, tutor of one group, tutor without a group, learner, outsider and visitor |
| Failures | Ended session, network switched off, request without an answer, server with 7 seconds for each answer |

Not tested: Firefox and Safari, a screen reader, MySQL, and a full lecture hall that submits at the same moment. The figures come
from a test site and do not replace a trial on your own site. The [test plan](docs/TEST_PLAN.md) describes the cases and the test
data.

## Installation

1. Download the ZIP file from the [releases page](https://github.com/Fliega/moodle-mod_academicsurvey/releases) and
   upload it under *Site administration > Plugins > Install plugins*. Alternatively, copy the plugin to
   `mod/academicsurvey` (`public/mod/academicsurvey` in Moodle 5.1 and later).
2. Open *Site administration > Notifications* and complete the installation.

Messages, webhooks, confirmations, reminders and surveys created from templates are processed by cron, which has to run
regularly. Uninstalling the plugin deletes all surveys and responses.

## Quick start

1. Add an *Academic Survey* to a course. Decide under *Privacy* whether names are stored. This is locked once somebody
   has started to answer.
2. Select *Add questions*, add the questions and try them with *Test*.
3. Select *Publish*. Nobody can answer before that.
4. Open *Results* when enough people have answered. Downloads are under *Export*.

## Configuration

*Site administration > Plugins > Activity modules > Academic Survey*

| Setting | Default | Purpose |
| --- | --- | --- |
| Allow webhooks | Off | Surveys can send responses to other servers |
| Allowed servers for webhooks | Empty | Names of the servers, one on each line. Only HTTPS is used. |

All other settings belong to the individual survey. Templates are managed under *Site administration > Courses* and in
the navigation of course categories.

**Templates:** a template is made on the page *Templates* of a survey with finished questions. The questions of a
template never change, because reports compare the surveys that use it; other questions need a new template. To add a
template to courses, a manager also needs the right to add activities there.

## Capabilities

| Capability | Default roles | Purpose |
| --- | --- | --- |
| `mod/academicsurvey:addinstance` | Editing teacher, manager | Add a survey to a course |
| `mod/academicsurvey:build` | Editing teacher, manager | Edit and publish questions |
| `mod/academicsurvey:submit` | Student, non-editing teacher, editing teacher | Answer a survey |
| `mod/academicsurvey:viewreports` | Non-editing teacher, editing teacher, manager | View the reports of a survey |
| `mod/academicsurvey:viewglobalreports` | Manager (site level) | Compare the results of a template across courses |
| `mod/academicsurvey:managetemplates` | Manager (site level) | Create, change and delete templates, and add them to courses |

## Web services

The pages of the plugin use these functions through AJAX. `mod_academicsurvey_bulk_deploy` is also intended for other
systems.

| Function | Capability | Purpose |
| --- | --- | --- |
| `mod_academicsurvey_get_builder_data`, `_save_version`, `_preview_version` | `build` | Load, save, publish and test questions |
| `mod_academicsurvey_get_bootstrap_data`, `_save_draft`, `_submit_response` | `submit` | Answer a survey |
| `mod_academicsurvey_get_analytics`, `_get_crosstab`, `_get_comments`, `_tag_text_response` | `viewreports` | Results, comparisons, texts and tags |
| `mod_academicsurvey_bulk_deploy` | `managetemplates` | Create surveys from a template in several courses |

## Security and privacy

| Mode | Stored with the response | Can the site find the responses of a person? |
| --- | --- | --- |
| Store names | User id | Yes |
| Store a pseudonym | Key computed from the user id and a secret of the site | Yes, by computing the key again |
| Anonymous | Neither | No |

- In all modes, the plugin stores who has submitted and how often, without a link to the response. The log of Moodle
  also records who submitted and when.
- **Limits of anonymity:** somebody with access to the database, the server logs or a backup with user data may be able
  to draw conclusions from the order and time of submissions. Whether this is sufficient for a study has to be decided
  by the responsible ethics board.
- **Exports with one row for each response** can be enough to recognise a person, even without names. Such files have to
  be protected like personal data.
- **Separate groups:** the results of a survey are not limited by group, except for the table with one row for each
  response and messages. The permission to view reports should be given only to people who may see all results.
- Responses with names or pseudonyms are exported and deleted through the Privacy API.
- The plugin contacts other servers only if an administrator allows [webhooks](docs/webhooks.md).

The [privacy documentation](docs/privacy.md) describes small groups, messages, uploaded files, limits and reports across
courses in detail.

## Backup and restore

Backup, restore, duplication and course reset are supported. Responses are included in backups with user data. When a
backup is restored on another site, pseudonyms are removed, because only the original site can compute them.

## Accessibility

All pages can be used with the keyboard and a screen reader, at a width of 320 pixels and in dark mode (Moodle 5.3).
Actions that need a pointer have an alternative: buttons move questions, and sliders move points on an image. Automated
tests check the pages with axe against WCAG 2.2, levels A and AA. This does not replace a test with people who use
assistive technology.

## Known limitations

- Changes across linked surveys and changes after submitting are not available for anonymous surveys.
- Reports use the original texts of a survey, not its translations.
- Uploaded files are listed in exports by name and can be downloaded on the results page only.
- Groups and cohorts are not available for comparisons in surveys without names, because they could identify
  individuals.
- The PDF summary shows boxes for emojis, and for Chinese, Japanese and Korean characters unless the site has set a font with
  them (`$CFG->pdfexportfont`).
- The Moodle App opens surveys in the browser.
- Results are calculated when somebody opens them. For large surveys the plugin raises the memory limit of PHP to the
  Moodle setting *Extra PHP memory limit*, which may have to be increased for surveys with many thousands of responses.

## Support and contributing

- Questions, bug reports and feature requests: [SUPPORT.md](SUPPORT.md)
- Security problems: [SECURITY.md](SECURITY.md)
- Development and pull requests: [CONTRIBUTING.md](CONTRIBUTING.md)
- Version history: [CHANGELOG.md](CHANGELOG.md)

## License

Copyright 2026 [Fliega](https://github.com/Fliega). Licensed under the [GNU General Public License v3 or
later](LICENSE). Provided without warranty; use at your own risk.
