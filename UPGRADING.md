# Upgrading

Notes for developers and site administrators moving between versions of Academic Survey.

## 1.0.1

- No changes to the database.
- `quotas::check()` reports limits with a condition that are added or changed after somebody has answered a survey without names,
  and those below the smallest group of the survey. Versions with such problems are not published. A survey that is made from a
  template with such a limit stays a draft.
- Files of responses (file area `answer`) have no address any more. Use the area `comment`, as the page with results does.
- Webhooks leave out hidden variables with the name of the person, and calculated fields that use them.
- `settings::prepare()` does not lower `kanonymity_min` of surveys without names once somebody has started to answer.
- `mod/academicsurvey:build` is marked with `RISK_PERSONAL`.

## 1.0.0

- No changes to the database.
- The services `get_analytics`, `get_crosstab` and `get_comments` do not lock the session. They must not write to it.
- Reports raise the memory limit to the setting `extramemorylimit` of Moodle.

## 0.9.0

- New field `translations_json` in `academicsurvey_templates`.
- `academicsurvey_translations` holds an object for each language: paths of texts, each with the original as `source` and the
  translation as `text`. Only `mod_academicsurvey\local\translations` writes it. New drafts copy the translations of the
  published version.
- New file area `template` in the context of the site for images of templates. Nobody can download from it.
- New pages `templates.php`, `edittemplate.php`, `deploy.php`, `templatereport.php`, `surveytemplate.php`, `translate.php` and
  `panel.php`.
- New service `bulk_deploy` and ad hoc task `deploy_template`, one for each course.
- New events `template_created`, `template_updated`, `template_deleted`, `template_report_viewed` and `translation_updated`.
- `small_groups::visible()` also accepts a limit for each group.

## 0.8.0

- New fields: `remindbefore` and `timereminded` in `academicsurvey`, `page_id` in `academicsurvey_quotas`, `counted_quotas` and
  `awaits_digest` in `academicsurvey_responses`.
- The questions can have `quotas`. `academicsurvey_quotas` holds those of the published version with their counters, and only
  `mod_academicsurvey\local\quotas` writes it.
- Texts of messages in surveys without names can only contain placeholders for the course. Published versions with others keep
  working, but leave these placeholders empty.
- New scheduled tasks `send_reminders` (every hour) and `send_digests` (once a day), and ad hoc tasks for messages, webhooks,
  confirmations and reminders.
- New settings `webhooks` and `webhookhosts`. Without them, nothing is sent to other servers.
- `get_builder_data` also returns `recipients`, `webhooks`, `named` and `limits`, `save_version` returns `limits`.
- The dates of existing surveys are added to the calendar by an ad hoc task after the upgrade.

## 0.7.0

- No changes to the database.
- New page `export.php`, which sends files to people with `mod/academicsurvey:viewreports`. It needs a session key.
- New event `report_exported`.
- `mod_academicsurvey\local\export_builder` creates the files, the classes in `mod_academicsurvey\local\export` their content.
  Names of variables come from the keys of the questions. Those in upper case, such as `NAME`, are not questions.

## 0.6.0

- No changes to the database.
- New page `report.php` for people with `mod/academicsurvey:viewreports`. Its script is `dist/report.js`.
- New services `get_analytics`, `get_crosstab`, `get_comments` and `tag_text_response`, all with the same capability. They never
  return IDs of responses.
- New file area `comment`, which delivers files of responses by a reference instead of the ID. It stores nothing.
- New events `report_viewed` and `comment_tagged`.
- Results are read only by the classes in `mod_academicsurvey\local\report`. Use `sample` and `small_groups` for anything that
  shows results, because they keep small groups hidden.

## 0.5.0

- No changes to the database tables.
- New file areas: `image` (images of questions), `upload` (files that wait for the answers) and `answer` (files of responses,
  the item is the ID of the response). Only `mod_academicsurvey\local\images` and `mod_academicsurvey\local\uploads` write
  them.
- `upload.php` takes files, with the session key and the same capabilities as the services.
- New scheduled task `delete_abandoned_uploads`. Without cron, files that nobody submitted stay.
- `get_bootstrap_data` and `preview_version` also return `anonymous` and `seed`, `get_builder_data` returns `imageurl` and
  `maximagebytes`.
- Questions with points on an image need a description of the image to be published.

## 0.4.0

- No changes to the database.
- Questions are written only by `mod_academicsurvey\local\builder`, which checks them, numbers the versions and fires
  `version_published`.
- New services `get_builder_data`, `save_version` and `preview_version`, all with the capability `mod/academicsurvey:build`.
- The page for editing has a script of its own, `dist/builder.js`.

## 0.3.0

- New field `timesubmitted` in `academicsurvey_responses`. Existing responses get the time of their last change.
- `numeric_val` in `academicsurvey_ans_items` now has 20 digits, 4 of them after the point.
- Responses are written only by `mod_academicsurvey\local\attempt`, which also updates completion, grades and the log.

## 0.2.0

No changes to the database. The format of `schema_json` in `academicsurvey_versions` is now fixed and checked by
`mod_academicsurvey\local\schema\validator`.

## 0.1.0

First development version, nothing to upgrade from. The database tables may still change before 1.0.0.

The secret for pseudonyms is created during installation (`respondentsecret` in the plugin configuration). If it is lost or
changed, existing pseudonyms lead to nobody.
