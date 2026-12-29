# AGENTS.md

This file provides guidance to AI agents when working with
code in this repository.


## Project Overview

This project is a PHP library for building panel-based terminal forms:
keyboard-driven questionnaires that collect answers interactively through a
TUI or headlessly from a JSON payload and environment variables.


## PHP Application Architecture


### Library API

This package is a library consumed programmatically - it has no CLI entry point
of its own. The public surface is:

- **`DrevOps\PhpTui\Tui`** - the facade: collect a form's answers, headlessly or
  through the interactive panel TUI.
- **`DrevOps\PhpTui\Builder\Form`** - the fluent builder for declaring a form's
  panels and fields.

A consumer declares a form with `Form::create(...)->panel(...)` and drives it
through the `Tui` facade.

The facade also exposes **primitives** - standalone, theme-drawn elements that
collect no answer and never run inside the panel:

- `Tui::progress()` (`DrevOps\PhpTui\Primitive\Progress`) wraps a slow callback
  with a spinner (unknown length) or a determinate bar (known total) for work
  that runs around the form.
- `Tui::output()` (`DrevOps\PhpTui\Primitive\Output`) draws the static chrome
  around a form: boxes and cards, aligned tables, the five status lines of
  `DrevOps\PhpTui\Primitive\Status`, definition lists, wrapped text, rules and a
  banner.

Every piece a primitive draws routes through a `render*()` method on the theme
that takes only plain strings and arrays - never a `Field`, `Panel` or
`Answers`. `renderCard()` is the single renderer behind both the standalone
card and the one a markup block draws in a panel, grid included, so a theme
override restyles the two together. Keep it that way: a renderer that reaches
for form state cannot be used standalone.

A border is not a card. Anything occupying a rectangle - the screen, a region,
any block - declares its edges with `border()` (`BorderCapableInterface`),
and the renderer sizes the box while the theme draws the glyphs. A block never
learns the space it was given, so it declares its edges and never draws them.


### Namespace Structure

- Source code: `DrevOps\PhpTui\`
- Tests: `DrevOps\PhpTui\Tests\`
- Autoloading: PSR-4 via Composer

## Commands

### Code Quality

```bash
# Run all linters (PHPCS, PHPStan, Rector)
composer lint

# Auto-fix code style issues
composer lint-fix

# Individual tools
./vendor/bin/phpcs # Check coding standards
./vendor/bin/phpcbf # Fix coding standards
./vendor/bin/phpstan # Static analysis (level 9)
./vendor/bin/rector --dry-run # Check Rector suggestions
```

### Testing

```bash
# Run all PHPUnit tests (fast, no coverage)
composer test

# Run with coverage reports
composer test-coverage
# Coverage reports: .logs/.coverage-html/index.html, .logs/cobertura.xml

# Run specific test file
./vendor/bin/phpunit tests/phpunit/Unit/TuiTest.php

# Run specific test method
./vendor/bin/phpunit --filter testMethodName
```


### Dependencies


```bash
# Clean and reinstall dependencies
composer reset # removes vendor/ and composer.lock
composer install
```

## Code Quality Standards

### Three-Layer Quality Stack

1. **PHP_CodeSniffer** - Drupal coding standards + strict types requirement
  - Config: `phpcs.xml`
  - Rules: Drupal standard, DrevOps standard, Generic.PHP.RequireStrictTypes
  - Relaxed rules in test files (long arrays, missing function docs)

2. **PHPStan** - Level 9 static analysis
  - Config: `phpstan.neon`
  - Ignores: Untyped iterables in tests/data providers

3. **Rector** - PHP 8.3 modernization + code quality
  - Config: `rector.php`
  - Sets: PHP 8.3, dead code, code quality, coding style, type declarations
    and PHPUnit

### Coding Conventions

- All PHP files must declare `strict_types=1`
- Use single quotes for strings (double quotes if containing single quote)
- All files must end with a newline character
- Local variables/method arguments: `snake_case`
- Method names/class properties: `camelCase`
- **A method that answers a yes/no question about state is named `is*`.** The
  prefix is what marks a return as boolean, so a reader never has to open the
  method to find out - `isRequired()`, `isMultiple()`, `isScrolling()`,
  `isSelectable()`, `isQueryDriven()`, `isUnicode()`, `isGhost()`. There is no
  `has*` form: possession is state, so `has*` and `is*` were one group and
  `is*` is the one spelling.

  Two things are not state predicates and keep their own names:

  - A **command that reports its own outcome**. Its job is to do something and
    its boolean says whether that happened - `accept()`, `capture()`,
    `activate()`, `load()`, `leave()`, `prepare()`. An `is` prefix would
    misname the work. A method that both acts and answers is a command.
  - A **lookup taking what it is asked about** - `Answers::has(string $id)`,
    `Key::is(KeyName $name)`, `Bounds::contains($value)`. These ask about an
    argument rather than about the object's own state, so they read as verbs.
- **Never model a closed set of values as string literals.** Any value that is
  one-of-a-fixed-set (a kind, a state, a mode, a source) is a backed or pure
  enum, and every property, parameter and return that carries it is typed with
  the enum - existing examples: `FieldType`, `Provenance`, `Source`,
  `KeyName`. String literals for such values are forbidden in source and in
  tests alike; use the enum case (and its `->value` only at a rendering or
  serialization boundary).
- **An extensible set is an enum behind an interface.** When a consumer can
  add members - a theme option, a theme name, a layout name, a region name -
  the parameter is typed with an interface extending `\BackedEnum`
  (`ThemeOptionInterface`, `ThemeNameInterface`, `LayoutNameInterface`,
  `RegionNameInterface`). The library ships an enum implementing it for its
  own members (`ThemeOption`, `ThemeName`, `LayoutName`, `RegionName`), and a
  consumer brings an enum of its own. Registries and region storage key by
  the case's `->value`. A `string` beside the interface is a class name, never
  a member's name.
- **Terminal width is `columns`, and a width and height pair is always columns
  first.** Never `cols` or `width` for the terminal's own size, and every
  parameter list, constructor and fluent chain takes `$columns` before `$rows`.
- **A wrong declaration or configuration throws `FormException`; a call in the
  wrong state throws `\LogicException`.** A `FormException` message always goes
  through `Translator::t()`, and `ExceptionConventionTest` guards both rules.
- **A method that returns `$this` declares `: static`.** A factory or an
  immutable copy that builds `new self(...)` declares `: self`, and so does an
  enum method.
- **An `is*` method takes no argument.** A method that answers about an
  argument is a verb: `Condition::listIncludes($list, $value)`,
  `FilePicker::permits($name)`, `DependCapableInterface::appliesTo($answers)`.
  The exception is `KeyParser::isPartialCharacter()`, which a subclass can
  override.
- **A boolean property is named `is*`.** When an `is*()` getter exists, the
  property takes the getter's name: `$isRequired` for `isRequired()`,
  `$isScrolling` for `isScrolling()`.
- **`$theme` holds a `ThemeInterface` instance and `$themeName` holds a theme
  name.** The rule holds in `Tui` and in both testers.
- **A capability trait comes in a `*CapableInterface` + `*CapableTrait`
  pair.** The trait sits in the `Capability` namespace beside its interface
  and carries the interface's default implementation.
- **A `Border`-typed parameter is named `$style`; a property holding one is
  `$border`.** The exception is `BorderCapableTrait::$borderStyle`, which a
  consumer's block can read. A theme helper spells its type in full, as in
  `integerOption()`. A pair of constants names the variant last, as in
  `SPINNER_FRAMES_ASCII` and `SPINNER_FRAMES_UNICODE`.
- **A setter is the bare noun, never `set*`.** `keys()`, `placeholder()`,
  `Overrides::glyph()`, `Translator::shared()`. A builder method and the
  `Block\Field` setter it writes share one name: `FieldBuilder::pageSize()`
  writes `Field::pageSize()`, `optionsFrom()` writes `optionsFrom()`, and
  `min()`/`max()`/`step()` write `min()`/`max()`/`step()`.
- **When the setter owns the bare noun, the getter's name follows its
  return type.** There is no `current*` or `get*` form.

  - A **string** takes `*Text`: `descriptionText()`, `helpText()`,
    `labelText()`, `titleText()`, `bannerText()`, `envPrefixText()`.
  - A **closure** takes an agent noun: `validator()`, `transformer()`,
    `loader()`, `resolver()`, `fetcher()`.
  - A **list** takes the setter's name and `List`: `optionsList()`,
    `envAliasesList()`.
  - A **value object or a number** is named for what it returns:
    `numberBounds()`, `dateBounds()`, `regionLayout()`, `buttonPair()`,
    `bindings()`, `pageRows()`, `sharedInstance()`.
  - A **lookup taking an argument** takes `*Of`: `optionOf()`, `glyphOf()`,
    `textOf()`, `styleOf()`.

  `label()` and `title()` are setters wherever they appear; their getters are
  `labelText()` and `titleText()`.

### Demo content

- **Examples use a fruit-and-vegetable theme and contain no software, product or
  technology references.** All demo content across documentation code blocks,
  playground scripts and generated SVG screenshots follows the canonical set in
  `.claude/demo_content_reference.md`. Draw sample data from that reference so the
  docs, the scripts and the screenshots stay consistent, and never introduce a
  programming language, framework, service, tool or brand into an example.

### Playground scripts

- **Each playground script is self-contained.** A demo requires the Composer
  autoloader directly (`require __DIR__ . '/../vendor/autoload.php';`) and
  handles its own concerns inline - argument parsing, its own `try`/`catch`
  around collection (including the `InterruptException` a Ctrl-C abort raises -
  which also covers the Cancel button's `CancelException` subclass - caught to
  `exit(130)`), and its own output. There is no shared bootstrap or helper
  include: a reader can copy a single script and run it standalone.

## Testing Patterns

### PHPUnit Structure

- `tests/phpunit/Unit/` - unit tests; filesystem seams use vfsStream
- `tests/phpunit/Functional/` - tests that need the real filesystem, such as
  symbolic links
- `tests/phpunit/Fixtures/` - shared fixtures and test doubles
- `tests/phpunit/Traits/` - shared test utilities

### Writing Tests

Tests should use PHPUnit 12 features:

- Coverage attributes: `#[CoversClass(ClassName::class)]`
- Test attributes: `#[Test]` (optional, using `test` prefix is also fine)
- Data providers: `#[DataProvider('providerMethodName')]`


## CI/CD

GitHub Actions workflows test across:

- PHP versions: 8.3, 8.4, 8.5, 8.6 (normal and lowest dependency sets) on
  Ubuntu, plus 1 Windows portability job on PHP 8.4 (normal dependencies)
- One matrix job runs lint, tests and the coverage upload (Codecov)
- Job names end with the runner OS, as in
  `PHP 8.4, Deps normal, ubuntu-latest`, so the default-branch ruleset's
  required checks follow these names

Key workflows:

- `.github/workflows/test-php.yml` - PHP testing
- `.github/workflows/audit.yml` - OpenSSF Scorecard, CodeQL and Semgrep on
  PHP; results appear under **Security > Code scanning**

## Releasing

`RELEASING.md` describes how to release the project: where a release starts,
what each release workflow publishes and the setup it needs. When asked to
release a version, follow it. Update it in the same change as any release
workflow.


## Documentation

Two pages describe the library as a whole, and there are deliberately only two.
A third page on the same subject becomes a fourth, and the copies drift - so
when something does not obviously belong to either, put it on the one that owns
the question it answers rather than starting a page for it.

- **`docs/content/specification.mdx`** - how it works. The four levels, the
  eighteen capabilities, what claims what, and the rules that follow (a block
  reaches the theme for elements; a theme takes plain scalars and enums and
  nothing else; order and spacing belong to the block, color and glyph to the
  theme), then which class does which part when it runs, with the architecture
  diagrams. It names no individual element and no theme capability.
- **`docs/content/themes.mdx`** - how it looks. The shipped themes, every atom
  a screen draws and the element behind it, the six theme capabilities and what
  each grants, writing a theme, and the closed set of nine elements a patch can
  restate.

The diagrams are draw.io files in `docs/static/diagrams/`, each exported to a
light and a dark SVG. `docs/content/contributing.mdx` lists them with the export
commands. After a structural change, update the page that owns what changed and
re-export the diagrams with the `render-phptui-diagrams` skill.

Every docs build writes `docs/build/llms.txt` and `docs/build/llms-full.txt` in
the [llms.txt](https://llmstxt.org/) format, through `docusaurus-plugin-llms`.
Its `docsDir` option in `docs/docusaurus.config.js` must match the docs preset's
`path` and `routeBasePath`.

### Terminal SVG assets

Every field, every other block a panel draws (markup, the progress row) and
every primitive carries a full set of terminal SVGs under `docs/assets/` -
light and dark, in all four display modes (Unicode/ASCII, colour on/off) -
embedded in the README and the docs pages.
Anything that moves also carries an animated variant beside its static one; a
subject with no motion to record (the output primitives, which write finished
lines and return) is static-only by design. They render deterministically (no
pty) from the scripts in `docs/util/`:
`render-field-svgs.php` for fields and the blocks beside them,
`render-progress-svgs.php` for the progress primitive,
`render-output-svgs.php` for the output primitives (static only - they write
finished lines, so there is no motion to record), and
`render-theme-svgs.php` for theme previews, all run by `update-assets.php`.
`render-anatomy-svgs.php` draws the annotated field anatomy diagrams. Run it on
its own, because `update-assets.php` skips it. The naming convention lives in
`docs/assets/README.md`.

Whenever you add a field or a primitive, do all of the following before
opening a PR:

- Add a spec to the matching renderer and generate its variants with it: a
  field's spec (form, keystrokes, rows) goes in `fieldSpecs()` in
  `render-field-svgs.php` for 16 variants; a primitive's goes in the renderer
  that suits how it draws - `progressSpecs()` in `render-progress-svgs.php`
  when it animates, `outputSpecs()` in `render-output-svgs.php` when it does
  not. Run `php docs/util/render-<kind>-svgs.php <name>` to generate them. A
  spec whose subject is not a field names it with `subject`, so its files
  carry the name of what they show rather than a `field-` prefix that would
  misname it - which is what the markup and progress-row specs do.
- For a field only, regenerate the all-fields montage so the gallery includes
  it: `php docs/util/update-assets.php --record fields`. A primitive is not in
  the montage, so it skips this step.
- Add its documentation page and a `docs/sidebars.js` entry: a field goes in
  `docs/content/fields/<name>.mdx` (mirror `pause.mdx`), a primitive at the
  top level in `docs/content/<name>.mdx` (mirror `progress.mdx`).
- Run `php docs/util/audit-svgs.php` - it must stay green, and every dark asset
  needs its light twin.
- Visually confirm at least the `-dark-static` render (open the SVG in a
  browser and screenshot it) - a render that completes is not proof it fits.

## Updating from the template

This project was generated from a template and can pull the template's latest
infrastructure (CI workflows, linting and test configuration, Docker and docs)
at any time. When you are asked to "update scaffold", fetch the updater skill
from the template repository into the local `.claude/skills/` directory, then
invoke it:

1. Create the target directory if it doesn't exist:

   ```bash
   mkdir -p .claude/skills/update-consumer-scaffold
   ```

2. Find the tag of the latest template release:

   ```bash
   gh release view --repo AlexSkrypnyk/scaffold --json tagName --jq .tagName
   ```

3. Download the skill of that release, with `TAG` replaced by the tag from
   step 2. A published release can't change, so the skill is the one that
   release shipped:

   ```bash
   curl -fsSL https://raw.githubusercontent.com/AlexSkrypnyk/scaffold/refs/tags/TAG/.scaffold/skills/update-consumer-scaffold/SKILL.md -o .claude/skills/update-consumer-scaffold/SKILL.md
   ```

4. Invoke the `update-consumer-scaffold` skill and follow its steps.

The skill directory is fetched on demand and is git-ignored, so it isn't
committed to the project.
