# Upgrading

Notes for developers and site administrators moving between versions of Academic Survey.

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
