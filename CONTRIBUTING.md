# Contributing

Thanks for wanting to help. Bug reports, ideas and pull requests are all welcome.

## Reporting bugs and asking for features

Open an issue using one of the templates. For bugs, the Moodle version, the plugin version and the steps to reproduce
make a big difference.

## Pull requests

1. Fork the repository and create a branch from `main`, for example `fix/closing-date` or `feature/date-question`.
2. Keep the change focused on one thing.
3. Follow the [Moodle coding style](https://moodledev.io/general/development/policies/codingstyle). Language strings go in
   `lang/en/academicsurvey.php`, in alphabetical order.
4. Add or update PHPUnit or Behat tests for what you changed.
5. If you change `amd/src`, rebuild `amd/build` from your Moodle root with `npx grunt amd --root=mod/academicsurvey`.
6. If you change `frontend/`, rebuild `dist/` (see below) and commit it with your change.
7. Update `CHANGELOG.md`, and `UPGRADING.md` if you change an API or the database.
8. Open one pull request per change against `main`, with a descriptive title, and describe what it changes and how you
   tested it.

Only the repository owner merges pull requests (squash), once CI passes.

GitHub Actions runs moodle-plugin-ci on every pull request (code style, PHPDoc, Mustache, Grunt, PHPUnit and Behat on
Moodle 4.5 to 5.3 and Moodle main). Please make sure it passes; you can run the same checks locally with
[moodle-plugin-ci](https://moodlehq.github.io/moodle-plugin-ci/).

## Running the tests locally

From your Moodle root, after setting up PHPUnit and Behat as described on moodledev.io:

```
vendor/bin/phpunit --testsuite mod_academicsurvey_testsuite
php admin/tool/behat/cli/run.php --tags=@mod_academicsurvey
```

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

## Code of conduct

Everyone taking part is expected to follow the [code of conduct](CODE_OF_CONDUCT.md).

## License

By contributing you agree that your work is released under the GNU GPL v3 or later, like the rest of the plugin.
