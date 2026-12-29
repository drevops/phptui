# Threat model: drevops/phptui
<!-- threat-model-format: 1 -->

## System
`drevops/phptui` is a PHP 8.3+ library for keyboard-driven terminal forms. It collects answers through an interactive panel TUI or headlessly from a JSON payload and environment variables. It also draws standalone output and progress primitives.
Consumers install it through Composer from a version tag and run it inside their own process. That process is a CLI tool on a user's machine or an automated run in CI or under an agent. The library opens no network listener and has no CLI entry point of its own.
The Composer archive ships `src/`, `translations/`, `playground/` and the root docs. It excludes `tests/`, `docs/`, `.github/` and the lint configuration through `.gitattributes` `export-ignore`. `playground/` ships but isn't autoloaded.
The Docusaurus site under `docs/` deploys to GitHub Pages at phptui.dev on every tag. Netlify hosts deploy previews for same-repository pull requests and a `main` alias. `docs/util/` is asset-rendering tooling and doesn't ship.
1 maintainer owns `.github/` through `CODEOWNERS`. Branch protection on `main` requires a reviewed pull request (assumed).

## Principals
- P1 Remote data source: whoever controls the data a consuming application passes to the library. Controls: the `$prompts` JSON string or file of `Tui::run()` and `Tui::collect()` and the environment variables that map to fields. Also controls the files discovery reads under `$directory` (`.env`, JSON files, directory listings) and the rows an option loader or query returns. Also controls the text a consumer forwards to `Tui::output()` and `Tui::progress()`. Trusted for: nothing.
- P2 Fork pull-request contributor: anyone on GitHub. Controls: the code, tests, workflow files and docs content of a pull request from a fork. Trusted for: nothing. Their workflow runs get no secrets and a read-only token (assumed, a GitHub fork-token setting).
- P3 Upstream publishers: the maintainers of Packagist dev tools, npm packages, GitHub Actions, Docker images and the asciinema player served by jsDelivr. Controls: the code those artifacts contain. Trusted for: the pinned versions, SHAs, digests and integrity hashes the repository records.
- P4 Terminal user: the person who runs the consuming application. Controls: keystrokes, pasted text, the external editor's saved file and the `VISUAL`, `EDITOR`, `LANG`, `LC_ALL`, `NO_COLOR`, `TERM` and `COLORFGBG` variables. Trusted for: their own session. The library runs their editor command as written (assumed to be the same OS user as the process).
- P5 Application owner: the developer who embeds the library. Controls: the form declaration, validators, transformers, loaders, discovery closures, themes, translation sources (PHP files that get `require`d), the environment prefix and which values reach `$prompts` and `$directory`. Trusted for: everything in-process.
- P6 Maintainers with the Maintain or Admin role. Controls: merges to `main`, tags, release publication, `workflow_dispatch` inputs, environment approvals and repository settings. Trusted for: releases and deploys.

## Assets
- A1 The integrity of the user's terminal: an escape sequence in drawn text can clear the screen, spoof a prompt, retitle the window or write the clipboard.
- A2 The integrity of the `Answers` returned to the consumer. Consumers act on them, for example to write files or run commands (assumed).
- A3 The confidentiality of password answers in drawn summaries and of files the process can read.
- A4 Process execution on the user's machine through the editor and the terminal probes.
- A5 Release integrity: a version tag is the release Composer installs, and `draft-release-notes.yml` holds `contents: write`.
- A6 The phptui.dev site and its visitors' browsers. The `release-docs` job holds `pages: write` and `id-token: write`.
- A7 CI secrets: `NETLIFY_AUTH_TOKEN`, `NETLIFY_SITE_ID` and `CODECOV_TOKEN`.

## Wanted
- W1 A value from the JSON payload, an environment variable, a discovered file, an option loader or pasted text reaches the terminal with a control sequence the terminal acts on. Where: S1, S2, S3, S4. Why: the README promises this filtering (assumed priority).
- W2 A headless-supplied value that the field's declaration or validator refuses comes back in `Answers` instead of raising `CollectException`. Where: S1. Why: consumers act on answers without checking them again (assumed).
- W3 Data from P1 or P4 reaches `require`, `proc_open()`, `shell_exec()` or `exec()` in a way P5 didn't declare. Where: S1, S3, S5. Why: code execution on the user's machine (assumed).
- W4 A fork pull request reads a CI secret, gets a write token or posts content under the repository's identity. Where: S6. Why: A7 (assumed).
- W5 A tag name, dispatch input or compromised build dependency injects into `GITHUB_ENV`, the docs footer HTML or the Pages deployment. Where: S7, S8. Why: A5, A6 (assumed).
- W6 A third-party script on phptui.dev loads without a pinned version and integrity hash. Where: S8. Why: A6 (assumed).

## Not wanted

## Validation
- V1 A terminal-injection finding names the public API parameter or environment variable that carries the bytes and shows the exact bytes. It traces the path to `Terminal::write()` that skips `Ansi::sanitize()` and `Ansi::stripControl()`.
- V2 A collection finding shows a `Tui::collect()` call that returns a payload or environment value in `Answers` although the field's declaration or validator refuses it.
- V3 A finding whose input comes only from P5 (the form declaration, closures, translation sources, themes) shows how P1, P2 or P4 controls that input (assumed).
- V4 A CI finding names the trigger event, the principal that can cause it, the job's token permissions and the secret or write it reaches.
- V5 Check library findings with `composer test`. `tests/phpunit/Unit/ControlBytesTest.php`, `tests/phpunit/Unit/Resolver/InputResolverTest.php` and `tests/phpunit/Unit/Translation/TranslatorTest.php` cover the filtering, coercion and locale controls of S1 to S5. Check docs findings with `npm run test` in `docs/` and workflow findings with zizmor using `zizmor.yml`.

## Surfaces
### S1 Headless collection
- paths: `src/Tui.php`, `src/Resolver/**`, `src/Screen/Collector.php`, `src/Handler/**`, `src/Condition/**`, `src/Derive/**`, `src/Builder/**`, `src/Schema/**`
- reached by: P1, P5
- input: the `$prompts` JSON string or file path, the environment variables `EnvNameResolver` names and the values transformers and derive rules compute from them
- invariants:
  - I1 Every supplied value gets filtered before it's stored. Enforced: `src/Screen/Collector.php` `resolveInitial`, `transformSupplied`; `src/Derive/Deriver.php`; `src/Builder/Fixup.php` `__construct`.
  - I2 Every supplied value of an active field gets checked for required, shape, bounds, options and the field's validator. A refusal throws `CollectException`. A refused value of a hidden field is left out before derive rules, defaults and fix-ups read it. A query source is called only after every other check passes, and it receives only the answers of active fields. `Tui::validate()` runs the same checks and calls a query source under the same conditions. Enforced: `src/Screen/Collector.php` `refusal`, `rejects`, `refuse`, `hiddenRefusals`, `loadQueryOptions`, `queryRefusals`; `src/Schema/SchemaValidator.php`.
  - I3 A `$prompts` operand that doesn't decode to a JSON object or an empty list throws `FormException`. Text that opens with `{` or `[` is never read as a path. A path on a remote stream wrapper is never opened, and neither is a Windows network share other than the working directory's. Enforced: `src/Resolver/InputResolver.php` `parsePrompts`; `src/Utils/Paths.php` `reachesShare`.
  - I4 An environment value coerces to an integer only when it matches `^-?\d+$` and fits the PHP integer range. Any other value stays a string for the type check. Enforced: `src/Resolver/InputResolver.php` `coerce`, `parseInteger`.
- sinks: `file_get_contents()` on `$prompts` when it names an existing file; the `Answers` returned to the consumer

### S2 Discovery
- paths: `src/Discovery/**`
- reached by: P1, P5
- input: the contents of `.env`, JSON files and directory listings under the `$directory` the consumer passes with `$update`
- invariants:
  - I5 A discovered value gets filtered, then adopted only when it passes the field's shape, required, bounds, picker, template and option checks. Otherwise the default applies. Enforced: `src/Screen/Collector.php` `discoverValue`, `acceptsDetected`.
  - I6 `.env` gets parsed line by line as text. It's never evaluated or exported to the environment. Enforced: `src/Discovery/Dotenv.php` `discover`.
  - I27 A discovery rule reads nothing outside `$directory`, once links and `..` are resolved. A scan for any type still lists the name of a link that leads outside. Enforced: `src/Discovery/AbstractDiscover.php` `locate`; `src/Discovery/Scan.php` `discover`; `src/Utils/Paths.php` `holds`.
- sinks: `file()`, `file_get_contents()`, `json_decode()` and `scandir()` on paths joined from `$directory` and the declared relative path

### S3 Interactive input and process spawning
- paths: `src/Input/**`, `src/Terminal/Terminal.php`, `src/Screen/**`, `src/Field/**`
- reached by: P4, P1 (pasted text)
- input: key bytes and bracketed pastes from the TTY, the external editor's saved file, `VISUAL` and `EDITOR`
- invariants:
  - I7 Text typed or pasted into a field gets filtered before it enters the buffer. Enforced: `src/Field/Capability/TextEditCapableTrait.php`; `src/Block/Field.php` `draft`. A bracketed paste reaches only an open editor that holds text and matches no binding. The interrupt byte still ends the session. Whenever the terminal goes back to the shell, the unread input is dropped first, except on Windows. Enforced: `src/Input/KeyParser.php` `parsePaste`; `src/Input/Scope.php` `isHoldingText`; `src/Screen/ScreenController.php` `handle`, `run`, `detach`; `src/Terminal/Terminal.php` `discard`. A terminal without bracketed paste delivers a paste as typed keys.
  - I8 The external editor's saved file gets filtered, and the temp file path goes through `escapeshellarg()`. Enforced: `src/Screen/ExternalEditor.php` `normalize`, `spawn`.
  - I9 `stty`, `ps` and `mode CON` run with literal arguments plus the integer from `getmypid()`. Enforced: `src/Terminal/Terminal.php` `run`, `stty`.
  - I10 The file browser's ascend action stops at the start directory, and a path outside a declared start directory is refused in every collection mode. On Windows, the browser and the path checks open no network share other than the one that holds the start or working directory. Enforced: `src/Field/FilePicker.php` `ascend`, `browse`, `leadsToShare`, `scan`; `src/Block/Field.php` `startViolation`; `src/Block/FilePickerConstraints.php` `violation`; `src/Utils/Paths.php` `holds`, `reachesShare`.
- sinks: `proc_open()` with the `VISUAL` or `EDITOR` command as written; `shell_exec()` and `exec()`; `scandir()` in the file browser

### S4 Rendering and output primitives
- paths: `src/Terminal/**`, `src/Block/**`, `src/Primitive/**`, `src/Theme/**`, `src/Answers/**`, `src/Utils/**`
- reached by: P1, P5
- input: labels, descriptions, option rows, table cells, markup bodies, captions and answer values that the consumer forwards
- invariants:
  - I11 Every block setter that stores drawable text filters it. Enforced: `src/Block/Field.php`, `src/Block/Option.php` `__construct`, `src/Block/Panel.php`, `src/Block/Markup.php`, `src/Block/Cells.php`, `src/Block/TableSpec.php`, `src/Screen/Capability/BorderCapableTrait.php`.
  - I12 Every string the output and progress primitives draw gets filtered. Enforced: `src/Primitive/Output.php`, `src/Primitive/Progress.php`, `src/Block/Progress.php`.
  - I13 Hyperlink text and URLs lose their C0 bytes and DEL before the OSC 8 wrapper. In markup, only `http`, `https`, `mailto` and `tel` targets become links, and a label that reads as another address shows its target. That label is cut to 40 columns, so the target stays in view. A table header clipped to its column carries no link. Enforced: `src/Terminal/Ansi.php` `link`, `stripControl`; `src/Terminal/Markup.php` `hyperlink`, `shown`; `src/Theme/DefaultTheme.php` `tableLines`.
  - I14 A summary draws a password answer as a mask, and the schema and agent help publish only the schema default declared for it. Enforced: `src/Answers/SummaryFormatter.php`; `src/Schema/DefaultResolver.php`.
- sinks: `fwrite()` to the output stream in `src/Terminal/Terminal.php` `write`

### S5 Translation loading
- paths: `src/Translation/**`, `translations/**`
- reached by: P4 (locale variables), P5 (translation sources)
- input: the detected or declared locale and the catalog sources
- invariants:
  - I15 A locale candidate becomes part of a `require`d path only when it matches `^\w+$`. Enforced: `src/Translation/Translator.php` `candidates`.
- sinks: `require` of a catalog file in `src/Translation/Translator.php` `readCatalog`

### S6 Pull-request CI
- paths: `.github/workflows/test-*.yml`, `.github/workflows/audit.yml`, `.github/.yamllint-for-gha.yml`, `zizmor.yml`, `composer.json`, `phpunit.xml`, `phpcs.xml`, `phpstan.neon`, `rector.php`
- reached by: P2, P3
- input: pull-request code, tests and docs content; dev dependencies resolved at run time; the Node.js version range in `docs/package.json`
- invariants:
  - I16 Every workflow sets `permissions: {}` at the top and grants each job only what it names. Enforced: `.github/workflows/*.yml` `permissions`.
  - I17 Every checkout sets `persist-credentials: false`. Enforced: `.github/workflows/*.yml` `actions/checkout`.
  - I18 The Netlify and Codecov steps that read secrets skip fork pull requests through `!github.event.pull_request.head.repo.fork`. Enforced: `.github/workflows/test-docs.yml` `Check Netlify secrets`, `Deploy to Netlify`; `.github/workflows/test-php.yml` `Upload test results to Codecov`, `Upload coverage report to Codecov`.
  - I19 npm installs run with `--ignore-scripts`. Enforced: `.github/workflows/test-docs.yml`, `.github/workflows/release-docs.yml` `Install dependencies`.
  - I20 Third-party actions are pinned by commit SHA and Docker images by digest. Enforced: `.github/workflows/*.yml` `uses:`; zizmor `unpinned-uses` in `.github/workflows/test-actions.yml`.
- accepted risk: `composer.lock` is gitignored and `composer.json` has no `config.policy.cooldown`. A library without a lock file resolves fresh on every CI run, and a cooldown rejects young constraint floors. CI therefore installs the newest matching dev-tool releases.
- sinks: `composer install` and `composer update`, `npm run build`, `GITHUB_ENV` writes, pull-request comments

### S7 Release and dependency pipelines
- paths: `.github/workflows/release-docs.yml`, `.github/workflows/draft-release-notes.yml`, `.github/release-drafter.yml`, `.github/CODEOWNERS`, `renovate.json`, `RELEASING.md`
- reached by: P6, P3, P2 (names and titles in merged pull requests)
- input: the tag name, the `version` dispatch input, the `RELEASE_VERSION_SCHEME` variable, the build-time npm dependencies, the Node.js version range in `docs/package.json` and the text of the draft release notes. That text holds pull request titles, titles of commits pushed to `main` without a pull request (`include-commits`) and author names. The names appear on each change line (`$CHANGE_AUTHORS`) and in the contributors line (`$CONTRIBUTORS`)
- invariants:
  - I21 `RELEASE_VERSION` comes from the `workflow_dispatch` input or the tag name. It must match `^[0-9]+\.[0-9]+\.[0-9]+(-[0-9A-Za-z.-]+)?$` before it's written to `GITHUB_ENV`, and this check is the control against footer HTML injection. Enforced: `.github/workflows/release-docs.yml` `Set release version`.
  - I23 Changes to `.github/` need the code owner's review. Enforced: `.github/CODEOWNERS`, with a ruleset that requires code-owner review (assumed).
- deployment facts: `RELEASING.md` documents 2 settings. The `github-pages` environment accepts deploys only from tags matching `*.*.*`, and the `tags` ruleset limits tag changes to the Maintain and Admin roles. Both settings live outside the repository (assumed).
- accepted risk: Renovate opens npm and GitHub Actions updates without an approval step, and automerges the ones that aren't major. New versions from P3 therefore run in CI jobs that receive the secrets of A7, on the `deps/` branch and on `main`. The maintainer accepts this risk to keep updates automatic. I18 covers fork pull requests only.
- sinks: the `release-docs` job holds `pages: write` and `id-token: write` while `npm run build` runs build-time dependencies, including `docusaurus-plugin-llms` 0.7.0; `draft-release-notes` holds `contents: write`; Renovate pushes branches and automerges dev updates

### S8 Docs site
- paths: `docs/docusaurus.config.js`, `docs/sidebars.js`, `docs/src/**`, `docs/content/**`, `docs/static/**`, `docs/package.json`, `docs/package-lock.json`
- reached by: P6 (release version), P2 (content through pull requests and previews), P3 (npm packages, jsDelivr)
- input: `RELEASE_VERSION`, MDX content, npm packages, the asciinema player bundle
- invariants:
  - I24 The footer renders `process.env.RELEASE_VERSION` as HTML only after I21 validates it. Enforced: `.github/workflows/release-docs.yml` `Set release version`; consumed in `docs/docusaurus.config.js` `footer.copyright`.
  - I25 The asciinema player loads from jsDelivr at version 3.19.0 with SRI hashes on both the CSS and the JS. Enforced: `docs/src/components/AsciinemaPlayer/AsciinemaPlayer.js` `PLAYER_BASE_URL`, `PLAYER_CSS_INTEGRITY`, `PLAYER_JS_INTEGRITY`.
  - I26 Docs dependencies install from the committed lock file. Enforced: `docs/package-lock.json` with `npm ci` in `.github/workflows/test-docs.yml` and `.github/workflows/release-docs.yml`.
- sinks: the HTML of every built page; Google Analytics `gtag` loads on every page

## Global invariants
- G1 Every string that reaches the terminal from outside the library's own code passes `Ansi::sanitize()` or `Ansi::stripControl()` first. Newline and tab stay, other C0 bytes, DEL and C1 controls go, and array keys keep their bytes. Enforced: `src/Terminal/Ansi.php` `sanitize`, `sanitizeValue`; guarded by `tests/phpunit/Unit/ControlBytesTest.php`.
- G2 The library spawns processes only with literal arguments. The exception is the editor command from `VISUAL` or `EDITOR`, which runs as written with an escaped file argument. Enforced: `src/Terminal/Terminal.php` `run`, `stty`; `src/Screen/ExternalEditor.php` `spawn`.
- G3 A wrong declaration or configuration throws `FormException`, and a call in the wrong state throws `\LogicException`. Enforced: `tests/phpunit/Unit/ExceptionConventionTest.php`.
