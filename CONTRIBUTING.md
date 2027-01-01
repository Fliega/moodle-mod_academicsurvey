# Contributing

Bug reports, proposals and pull requests are welcome. Everyone taking part follows the
[code of conduct](CODE_OF_CONDUCT.md).

## Reporting problems and proposing changes

Use the [issue forms](https://github.com/Fliega/moodle-mod_academicsurvey/issues/new/choose). For larger changes, open an issue before writing code, so the approach can be
agreed first. Security problems are reported privately, see [SECURITY.md](SECURITY.md).

## Pull requests

1. Fork the repository and create a branch from `main`, named `fix/<topic>` or `feature/<topic>`.
2. Limit the change to one topic.
3. Follow the [Moodle coding style](https://moodledev.io/general/development/policies/codingstyle). Add language strings to
   `lang/en/academicsurvey.php`, in alphabetical order.
4. Add or update PHPUnit or Behat tests for the changed behaviour.
5. After changes in `amd/src`, rebuild `amd/build` from the Moodle root with
   `npx grunt amd --root=mod/academicsurvey`.
6. After changes in `frontend/`, rebuild `dist/` (see below) and commit it with the change.
7. Update `CHANGELOG.md`, and `UPGRADING.md` for changes to an API or the database.
8. Open a pull request against `main`. Describe what it changes and how it was tested.

Continuous integration runs [moodle-plugin-ci](https://moodlehq.github.io/moodle-plugin-ci/) on every pull request. All
required checks have to pass before a change is merged. The maintainer merges pull requests as squash commits.

## Working on the app

The pages for answering (`src/runner`), for editing questions (`src/builder`) and for results (`src/report`) are React apps in
`frontend/`. You need Node.js 22 or later.

```
cd frontend
npm ci
npm run typecheck
npm test
npm run build
```

`npm run dev` builds again after every change. `version.php` has to change for browsers to load a new build.

Conditions, calculated fields and answers are worked out twice: in the browser (`frontend/src/engine`) and on the server
(`classes/local/logic`). Both have to give the same results, so change both, and add a case to `tests/fixtures/engine`, which
the tests of both use.

If you update a bundled library, change its version in `thirdpartylibs.xml` too.

## Running the tests

From the Moodle root, after setting up
[PHPUnit](https://moodledev.io/general/development/tools/phpunit) and [Behat](https://moodledev.io/general/development/tools/behat):

```bash
vendor/bin/phpunit --testsuite mod_academicsurvey_testsuite
php admin/tool/behat/cli/run.php --tags=@mod_academicsurvey
```

The tests for the JavaScript in `amd/src` need neither Moodle nor a browser, only Node.js 22.15 or later. From the folder of the
plugin:

```bash
node --test 'tests/js/*.test.mjs'
```

The [test plan](docs/TEST_PLAN.md) has the cases to try by hand and a script that creates a course with test data. Add a case for
every bug you fix.

## License

Contributions are accepted under the GNU General Public License v3 or later, the license of this project.
