<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/hero-dark.svg"><img src="docs/images/hero-light.svg" width="100%" alt="Academic Survey. Question 4 asks about the pace of the lectures. Whoever says too fast gets the question in which week we lost you, all others skip it. Below, what is stored with names, with a pseudonym and anonymously."></picture>

Academic Survey is a Moodle activity for course evaluations and research surveys. Questions can depend on earlier answers,
and you decide before the first answer how much the site may know about the person. After that, the choice is locked.

<p>
<a href="https://github.com/Fliega/moodle-mod_academicsurvey/releases"><img src="docs/images/button-download.svg" width="124" alt="Download"></a>
<a href="docs/privacy.md"><img src="docs/images/button-privacy.svg" width="220" alt="What anonymous means"></a>
<a href="docs/webhooks.md"><img src="docs/images/button-webhooks.svg" width="122" alt="Webhooks"></a>
</p>

> [!IMPORTANT]
> Moodle always records *that* somebody has submitted, and when. A person with access to the database, the server logs or a backup
> may draw conclusions from that, even in an anonymous survey. Whether this is good enough for a study is for the ethics board
> to decide.

### Results that keep quiet when they should

If too few people have answered, or a group is too small, the page shows no numbers. It also hides enough of the others that
nobody can work out the missing ones by subtraction. Answers given faster than the questions can be read are marked, not
deleted; you decide what to do with them.

<p align="center"><img src="docs/screenshots/results.png" width="460" alt="Results with the Net Promoter Score, a bar for each answer and a matrix"></p>

**From an empty page to answers:** add the activity, set *Privacy*, write the questions, try them with *Test*, then *Publish*.
Nobody can answer before that. A published version never changes; people finish the one they have started.

<details>
<summary><b>The same evaluation in 40 courses</b>: templates</summary>

<br>

Make a template once and add it to selected courses or to a whole category in one step. Teachers can add questions of their own to
a locked template, but not change yours. Managers compare the results of all courses, without texts, files or names.

</details>

<details>
<summary><b>Twelve kinds of questions</b>, from a simple choice to points on an image</summary>

<br>

Single and multiple choice, ranking, matrix, 0 to 10, slider, short and long text, tables, points on an image, file upload, and
blocks of information. Questions can be translated. Two linked surveys show how the answers of the same people have changed, but
not in anonymous surveys.

</details>

<details>
<summary><b>Limits</b>: separate groups do not limit the results</summary>

<br>

- Teachers who may see reports see the numbers and texts of everybody, also in courses with separate groups. Only the table
  with one row for each response is limited to their groups.
- A row with all answers of one person can be enough to recognise them. Protect these exports like personal data.
- Reports show the original questions, not the translations.
- The Moodle App opens surveys in the browser.

</details>

**Install** the ZIP under *Site administration > Plugins > Install plugins*: Moodle 4.5 to 5.3 with PHP 8.2 or later, and cron
for messages, reminders and templates. Removing the plugin deletes all surveys and responses.

## Quality

<details>
<summary>1,196 responses of 300 learners, every count in the reports correct. Not tried on Firefox, Safari or with a full lecture hall.</summary>

<br>

| What | How much (version 1.0.3; the rows marked * were measured with 1.0.2) |
|---|---|
| Unit tests | 265 tests with 3,974 checks, on Moodle 4.5 and 5.3, each with PostgreSQL and MariaDB |
| Browser tests | 22 scenarios with 586 steps in Chrome on Moodle 4.5 and 5.3, with accessibility checks |
| Survey and editor on their own | 291 tests without a server, and 13 for the connection to Moodle |
| Trial * | 300 learners in five surveys with 1,196 responses |
| Access * | called as teacher, tutor of one group, tutor without a group, learner, outsider and visitor |
| Failures * | ended session, no network, no answer, and a server that takes 7 seconds for each answer |

Not tested: Firefox, Safari, a screen reader, MySQL, and a full lecture hall submitting at the same moment. The responses were test
data on a test site. The [test plan](docs/TEST_PLAN.md) shows how to repeat it on yours.

</details>

---

[Reference](docs/reference.md) | [Changes](CHANGELOG.md) | [Help](SUPPORT.md) | [Security](SECURITY.md) | [Contribute](CONTRIBUTING.md) | GPL v3 or later, by [Fliega](http://fliega.com), no warranty
