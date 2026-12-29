<p align="center">
  <img width="240" src="logo.png" alt="PHPTUI logo">
</p>

<h1 align="center">Build terminal user interfaces in PHP</h1>

<div align="center">

[![GitHub Issues](https://img.shields.io/github/issues/drevops/phptui.svg)](https://github.com/drevops/phptui/issues)
[![GitHub Pull Requests](https://img.shields.io/github/issues-pr/drevops/phptui.svg)](https://github.com/drevops/phptui/pulls)
[![Test PHP](https://github.com/drevops/phptui/actions/workflows/test-php.yml/badge.svg)](https://github.com/drevops/phptui/actions/workflows/test-php.yml)
[![codecov](https://codecov.io/gh/drevops/phptui/graph/badge.svg?token=7WEB1IXBYT)](https://codecov.io/gh/drevops/phptui)
![GitHub release (latest by date)](https://img.shields.io/github/v/release/drevops/phptui)
![LICENSE](https://img.shields.io/github/license/drevops/phptui)
![Renovate](https://img.shields.io/badge/renovate-enabled-green?logo=renovatebot)
[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/drevops/phptui/badge)](https://scorecard.dev/viewer/?uri=github.com/drevops/phptui)
[![OpenSSF Best Practices](https://www.bestpractices.dev/projects/17543/badge)](https://www.bestpractices.dev/projects/17543)

</div>

---

<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="docs/assets/bordered-panels-dark-animated.svg">
    <img src="docs/assets/bordered-panels-light-animated.svg" width="100%" alt="Terminal form with a rounded border">
  </picture>
</p>

`drevops/phptui` is a PHP library for panel-based terminal forms. A form is a keyboard-driven questionnaire that collects a set of answers and returns them to your code as typed values. Use it when a PHP program needs to ask several questions, from a person at a terminal or unattended.

- **Declarative form model.** You declare a form with a fluent builder: `Form`, `PanelBuilder` and `FieldBuilder`. A form holds panels of typed fields, and each field has its own options, conditions, derivation rules and behavior.
- **2 collection modes, 1 declaration.** On a terminal, the form runs as a full-screen interactive TUI. Without one, it resolves from a JSON payload, per-field environment variables, discovery rules and defaults.
- **Application-agnostic.** Your code holds the questions and the handlers. The library collects the answers, and your code applies them.
- **Dependency-light.** The library has 1 runtime dependency, a string-transform package.

The preceding recording shows the default look, a padded rounded border. The following recording shows the same form with `Border::None` and `Spacing::Normal`:

<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="docs/assets/borderless-panels-dark-animated.svg">
    <img src="docs/assets/borderless-panels-light-animated.svg" width="100%" alt="Terminal form without a border">
  </picture>
</p>

## 📖 Documentation

The full documentation is at **[phptui.dev](https://phptui.dev)**. A preview built from `main` is at **[main--phptui-docs.netlify.app](https://main--phptui-docs.netlify.app/)**, with changes that aren't released yet.

## Features

Each feature links to its documentation page and to its runnable, self-contained scripts in [`playground/`](playground):

- 🧭 **Full-screen TUI** · [docs](https://phptui.dev/panels) · [`03-panels-*`](playground)<br>
  The whole questionnaire is on screen at once. People look ahead, move between sections and revise an earlier answer without starting over. The keys that work right now are always on screen.

- 🪟 **Modal panels** · [docs](https://phptui.dev/panels#modal-panels) · [`03-panels-*`](playground)<br>
  A side question opens as a dialog over the form and closes back to the same place. Canceling the dialog restores the values it started with.

- 🧱 **Panel grids** · [docs](https://phptui.dev/panels#panel-layouts) · [`03-panels-*`](playground)<br>
  Sections sit side by side, so a long form fits on 1 screen and its shape is clear at a glance.

- 🗺️ **Layouts** · [docs](https://phptui.dev/layouts) · [`20-layouts-*`](playground)<br>
  Place columns, a header, a footer, borders and your own content beside the questions. Every form you write can reuse the same layout.

- 🖥️ **Fullscreen mode** · [docs](https://phptui.dev/panels#fullscreen) · [`03-panels-*`](playground)<br>
  The form fills the terminal or fits its content. It stays readable in a cramped window and doesn't sprawl across a very wide one.

- ⚡ **Inline editing** · [docs](https://phptui.dev/panels#inline-editing) · [`04-inline-editing`](playground/04-inline-editing.php)<br>
  People answer on the row itself, so the rest of the form stays visible while they type.

- 🧩 **Fields** · [docs](https://phptui.dev/fields) · [`02-fields-*`](playground)<br>
  15 kinds of question, from plain text to dates, ratings, file browsing and fuzzy search, so you rarely build an input yourself.

- 🏗️ **Builder-driven** · [docs](https://phptui.dev/configuration) · [`01-quickstart`](playground/01-quickstart.php)<br>
  Declare the form in a few lines of PHP. Each question's id comes from its label, so you write each name once.

- 🎛️ **Interactive or unattended** · [docs](https://phptui.dev/headless-collection) · [`08-headless-*`](playground)<br>
  The same form serves a person at a terminal and a CI job with no terminal at all. You write it once and keep 1 path through it.

- 🔗 **Derived values** · [docs](https://phptui.dev/configuration#derived-values) · [`05-form-logic-*`](playground)<br>
  An answer fills in another automatically, so nobody types the same thing twice.

- 🔀 **Conditional fields** · [docs](https://phptui.dev/configuration#conditional-fields) · [`05-form-logic-*`](playground)<br>
  A question appears only when earlier answers make it relevant, so the form stays as short as the situation allows.

- ⚙️ **Declared behavior** · [docs](https://phptui.dev/field-behaviour) · [`06-field-behaviour-*`](playground)<br>
  Declare what an answer has to look like, and the form enforces it while the person can still correct a mistake.

- 🔍 **Discovery** · [docs](https://phptui.dev/field-behaviour#discovery) · [`07-discovery`](playground/07-discovery.php)<br>
  Run the form again on an existing project, and the answers arrive pre-filled from what's already there. An update becomes a review of the answers.

- ⏳ **Progress** · [docs](https://phptui.dev/progress) · [`15-progress-*`](playground)<br>
  Slow work shows a spinner or a bar. When the output is piped, the indicator becomes a plain line.

- 📡 **Live screens** · [docs](https://phptui.dev/live-screens) · [`21-live-*`](playground)<br>
  The screen redraws on a timer, when a watched stream has output and at the new size after a resize. A live table, log, board or listing shows data that changes on its own, such as crates counted at a bench.

- 🎯 **Answer-driven options** · [docs](https://phptui.dev/field-behaviour#options-from-the-answers) · [`19-dynamic-options`](playground/19-dynamic-options.php)<br>
  A choice narrows itself from earlier answers, so nobody sees an option that can't apply to them.

- 🌐 **Remote-backed options** · [docs](https://phptui.dev/progress#options-from-a-query) · [`17-query-options`](playground/17-query-options.php)<br>
  Load choices from a live source as the reader types. A burst of keys sends 1 query, repeated queries come from a cache and the field shows `Loading…` while a query runs.

- 🧾 **Output** · [docs](https://phptui.dev/output) · [`18-output-*`](playground)<br>
  Draw the text around the form, such as boxes, tables, status lines and a banner, in the form's own theme. Your program reads as 1 piece from start to finish.

- 📦 **Self-describing answers** · [docs](https://phptui.dev/headless-collection#self-describing-answers) · [`08-headless-*`](playground)<br>
  Each answer records where it came from. Show the answers as a summary a person can check, or pass them to another program as JSON.

- 🎨 **Themes** · [docs](https://phptui.dev/themes) · [`09-themes-*`](playground)<br>
  Pick 1 of 6 built-in themes or write your own in a few lines. A theme changes the look and leaves the questions as they are.

- ⌨️ **Key bindings** · [docs](https://phptui.dev/key-bindings) · [`10-key-bindings-*`](playground)<br>
  Arrow keys by default, a vim preset or a scheme of your own. A clashing binding is reported when the form starts, before anyone reaches it.

- ✨ **Display modes** · [docs](https://phptui.dev/display-modes) · [`11-display-modes-*`](playground)<br>
  The form adapts to the terminal it finds: dark or light, Unicode or ASCII, color or none. It looks right with no configuration.

- 🧪 **Test harness** · [docs](https://phptui.dev/testing) · [`13-testing`](playground/13-testing.php)<br>
  Drive a whole form from a script and assert on what it collected and what it drew. The harness needs no terminal, so form logic runs in CI.

- 🌍 **Translations** · [docs](https://phptui.dev/translations) · [`12-translations`](playground/12-translations.php)<br>
  Present the form in another language. The library ships a Ukrainian catalog for its built-in wording and an English template for other languages.

## Installation

The library requires PHP 8.3 or later. Install it with Composer:

```bash
composer require drevops/phptui
```

## Quick start

Declare a form with the `Form` builder, then run it through the `Tui` facade. The facade connects collection, input resolution, the schema tools and the interactive screen:

```php
use DrevOps\PhpTui\Builder\Form;
use DrevOps\PhpTui\Builder\PanelBuilder;
use DrevOps\PhpTui\Tui;

$form = Form::create('Quick start')
  // Every block is declared by the label it draws, and the id it answers to is
  // derived from that label: "Order name" collects into "order_name". Declare
  // an id after the label - $p->text('Order name', 'name') - when it has to be
  // a particular string.
  ->panel('New order', function (PanelBuilder $p): void {
    // A required single-line text field.
    $p->text('Order name')->required();

    // A single choice, starting on "Banana".
    $p->select('Fruit')->default('banana')->options([
      'apple' => 'Apple',
      'banana' => 'Banana',
      'cherry' => 'Cherry',
    ]);

    // A multi-select, with one option pre-checked.
    $p->select('Vegetables')->multiple()->default(['carrot'])->options([
      'carrot' => 'Carrot',
      'tomato' => 'Tomato',
      'spinach' => 'Spinach',
    ]);

    // An integer bounded to a sensible quantity.
    $p->number('Quantity')->min(1)->max(99)->default(6);

    // A yes/no gate.
    $p->confirm('Organic only?')->default(FALSE);
  });

$tui = new Tui($form, handler_namespaces: ['App\\Handler']);

$answers = $tui->run();
```

On a terminal, `run()` opens the interactive form. Without one, it resolves the answers from `PHPTUI_<ID>` environment variables and defaults. Set `PHPTUI_ORDER_NAME` to supply the order name, because a required field with nothing supplied keeps its default. `handler_namespaces` lists the namespaces searched, in order, for per-field classes with reusable `validate()` and `transform()` methods.

The following table lists the facade's methods:

| Call | Purpose |
|---|---|
| `run($prompts, $version, $directory, $interactive, $update)` | Collect answers: interactive on a TTY when `$prompts` is empty, headless otherwise. `$interactive` forces the mode |
| `collect($prompts, $directory, $update, $version)` | Headless collection from JSON and the environment; `$update` enables discovery |
| `interact()` | The interactive panel TUI, explicitly |
| `progress($total, $caption, $work)` | Show slow work running around the form in a theme-drawn spinner with no total or a determinate bar with one |
| `output()` | Draw theme-drawn chrome around the form: boxes and cards, tables, status lines, definition lists, text, rules and a banner |
| `schema()` / `validate($answers)` / `agentHelp()` | Describe the questions as structured metadata, validate an answer payload and emit the agent-facing answer schema |
| `theme($theme)` / `option($option, $value)` | Select the theme by name or class, or pass a closure to patch individual elements; set a display option such as the border or spacing |
| `layout($layout)` / `place($region, $block)` / `flow($region, $axis)` | Arrange the screen into named regions, add a block to a region and run a region's blocks across or down |
| `keys($preset, $overrides)` / `hints($hints)` / `confirmQuit($ask)` | Select the key bindings, change the footer hints and decide whether the quit key ends the session |
| `live($tick, $interval)` / `fit($fit)` / `watch($stream, $callback)` / `unwatch($stream)` | Run a callback on a timer, size content to the room the panel is drawn into and run a callback when a stream has output |
| `color($bool)` / `unicode($bool)` / `markdown($bool)` / `fullscreen($bool)` / `footer($bool)` / `clearOnExit($bool)` / `translator($t)` | Display and runtime switches |
| `root()` / `registry()` | The declared block tree and the handler registry, for finer control |

Read the [full guide at phptui.dev](https://phptui.dev). For complete examples, run the numbered scripts in [`playground/`](playground), which cover each item in the [features](#features) list.

## Core concepts

A screen is built from 4 levels, and each level owns a fixed set of capabilities. When something doesn't obviously fit, ask **which level owns the capability it needs**.

```
Screen        the root; occupies the terminal, or fits its contents
└─ Layout     arranges; reusable by name; scrolls what it stacks
   └─ Region  holds blocks and flows them; declares whether it scrolls and whether it draws edges
      └─ Block   drawn in a region
```

The **panel** is the only block that contains a layout, so a panel starts the chain again. Nested panels give the screen its depth, and the model needs no fifth level. There are 11 kinds of block: `Panel`, `Field`, `Markup`, `Breadcrumb`, `Legend`, `Actions`, `Progress`, `Table`, `Log`, `Board` and `Listing`. Only a field collects, so only a field reaches the answers. Every other block shows, focuses or activates.

The rest of the library follows from 3 rules:

- **One tree.** The builder writes blocks directly. The interactive screen draws `$form->root()`, the headless collector reads it and the JSON schema describes it.
- **Blocks say what they can do.** Each block declares its capabilities as interfaces. A driver asks whether a block binds keys or collects, and never asks for its class.
- **Themes say how it looks.** A block asks the theme for 1 **element** at a time and passes it a plain string. Order and spacing belong to the block, and color and glyph belong to the theme.

**[phptui.dev/specification](https://phptui.dev/specification)** describes the whole model.

## Fields

The fields cover text entry, numbers and dates, single and multiple choice, fuzzy search, filesystem browsing and simple gates. Each heading links to the field's reference on [phptui.dev](https://phptui.dev/fields). Each recording plays back a real interaction in your light or dark color scheme.

### [Calendar](https://phptui.dev/fields/calendar)

A month calendar that returns a normalized ISO `YYYY-MM-DD` date. Arrows move by day and by week.

<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="docs/assets/field-calendar-dark-animated.svg">
    <img src="docs/assets/field-calendar-light-animated.svg" width="100%" alt="Calendar field">
  </picture>
</p>

### [Confirm](https://phptui.dev/fields/confirm)

A Yes/No toggle. Arrows or <kbd>Space</kbd> switch the choice, <kbd>y</kbd> and <kbd>n</kbd> set it directly and <kbd>Enter</kbd> accepts it.

<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="docs/assets/field-confirm-dark-animated.svg">
    <img src="docs/assets/field-confirm-light-animated.svg" width="100%" alt="Confirm field">
  </picture>
</p>

### [File picker](https://phptui.dev/fields/filepicker)

Browse the filesystem for a path. Arrows move, <kbd>→</kbd> enters a directory and <kbd>←</kbd> returns to its parent. Add `->multiple()` to collect several paths.

<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="docs/assets/field-filepicker-dark-animated.svg">
    <img src="docs/assets/field-filepicker-light-animated.svg" width="100%" alt="File picker field">
  </picture>
</p>

### [Number](https://phptui.dev/fields/number)

Integer entry accepted as an `int`, with an optional min, max and step. The field takes digits and an optional leading minus.

<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="docs/assets/field-number-dark-animated.svg">
    <img src="docs/assets/field-number-light-animated.svg" width="100%" alt="Number field">
  </picture>
</p>

### [Password](https://phptui.dev/fields/password)

Text shown as a mask in the editor, the field row and the summary. Your code receives the plain value, and the field can let the person reveal it.

<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="docs/assets/field-password-dark-animated.svg">
    <img src="docs/assets/field-password-light-animated.svg" width="100%" alt="Password field">
  </picture>
</p>

### [Pause](https://phptui.dev/fields/pause)

An acknowledgment gate that <kbd>Enter</kbd> or <kbd>Space</kbd> accepts. Unattended runs acknowledge it automatically, so it never blocks automation.

<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="docs/assets/field-pause-dark-animated.svg">
    <img src="docs/assets/field-pause-light-animated.svg" width="100%" alt="Pause field">
  </picture>
</p>

### [Progress](https://phptui.dev/progress-row)

A panel row that runs its work when activated and fills a bar or ticks a spinner in the row itself. It collects no value.

<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="docs/assets/progress-row-dark-animated.svg">
    <img src="docs/assets/progress-row-light-animated.svg" width="100%" alt="Progress row">
  </picture>
</p>

### [Rating](https://phptui.dev/fields/rating)

A graded answer picked from a scale of points and accepted as an `int`. Arrows walk the scale, a digit jumps to its point and each point can carry a caption.

<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="docs/assets/field-rating-dark-animated.svg">
    <img src="docs/assets/field-rating-light-animated.svg" width="100%" alt="Rating field">
  </picture>
</p>

### [Reorder](https://phptui.dev/fields/reorder)

Rank a list by moving its items into order. <kbd>Space</kbd> picks an item up, arrows carry it through the list and <kbd>Enter</kbd> accepts.

<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="docs/assets/field-reorder-dark-animated.svg">
    <img src="docs/assets/field-reorder-light-animated.svg" width="100%" alt="Reorder field">
  </picture>
</p>

### [Search](https://phptui.dev/fields/search)

A single choice with a visible filter line. Typing fuzzy-matches and ranks the labels, with exact and prefix matches first.

<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="docs/assets/field-search-dark-animated.svg">
    <img src="docs/assets/field-search-light-animated.svg" width="100%" alt="Search field">
  </picture>
</p>

### [Select](https://phptui.dev/fields/select)

A single choice from a list. Arrows move, <kbd>Enter</kbd> accepts the highlighted option and a long list pages around the cursor.

<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="docs/assets/field-select-dark-animated.svg">
    <img src="docs/assets/field-select-light-animated.svg" width="100%" alt="Select field">
  </picture>
</p>

### [Suggest](https://phptui.dev/fields/suggest)

Free text with autocomplete over a fixed option set. As you type, suggestions are fuzzy-matched and ranked by relevance.

<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="docs/assets/field-suggest-dark-animated.svg">
    <img src="docs/assets/field-suggest-light-animated.svg" width="100%" alt="Suggest field">
  </picture>
</p>

### [Template](https://phptui.dev/fields/template)

Fill the named slots of a fixed shape. The fixed text gives context, <kbd>Tab</kbd> steps between slots and each slot validates on its own.

<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="docs/assets/field-template-dark-animated.svg">
    <img src="docs/assets/field-template-light-animated.svg" width="100%" alt="Template field">
  </picture>
</p>

### [Text](https://phptui.dev/fields/text)

Single-line input with a movable caret. Type to insert, arrows move, <kbd>Backspace</kbd> deletes and <kbd>Enter</kbd> accepts.

<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="docs/assets/field-text-dark-animated.svg">
    <img src="docs/assets/field-text-light-animated.svg" width="100%" alt="Text field">
  </picture>
</p>

### [Textarea](https://phptui.dev/fields/textarea)

Multi-line input. <kbd>Enter</kbd> inserts a newline, arrows move between lines and <kbd>Tab</kbd> accepts. With `externalEditor()` on, <kbd>Ctrl-E</kbd> opens the text in an external editor.

<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="docs/assets/field-textarea-dark-animated.svg">
    <img src="docs/assets/field-textarea-light-animated.svg" width="100%" alt="Textarea field">
  </picture>
</p>

### [Toggle](https://phptui.dev/fields/toggle)

An inline switch between 2 labeled values. Arrows or <kbd>Space</kbd> flip it, and the first letter of each label sets it directly.

<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="docs/assets/field-toggle-dark-animated.svg">
    <img src="docs/assets/field-toggle-light-animated.svg" width="100%" alt="Toggle field">
  </picture>
</p>

## Themes

The library ships 6 themes. Select one with a `ThemeName` case on the `Tui` facade:

```php
$tui = (new Tui($form))->theme(ThemeName::Midnight);
```

Dark or light is a separate display option, `ThemeOption::Mode`, detected from the terminal background, so every adaptive theme serves both. Each theme renders every field and falls back to plain text without ANSI. Each preview shows the dark palette on the left and the light palette on the right. The [themes docs](https://phptui.dev/themes) also show every theme inside the rounded border frame.

### `default`

Cyan accents on a dark or light base detected from the terminal. It's the out-of-the-box look, and it has no preview of its own: every other recording in this README uses it.

### `midnight`

Violet accents, green values, pink highlights.

<p>
  <img src="docs/assets/theme-midnight-dark-static.svg" width="48%" alt="midnight theme, dark mode">
  <img src="docs/assets/theme-midnight-light-static.svg" width="48%" alt="midnight theme, light mode">
</p>

### `frost`

Arctic frost-blue accents, sage values, sand highlights.

<p>
  <img src="docs/assets/theme-frost-dark-static.svg" width="48%" alt="frost theme, dark mode">
  <img src="docs/assets/theme-frost-light-static.svg" width="48%" alt="frost theme, light mode">
</p>

### `ember`

Burnt-orange accents, olive values, gold highlights.

<p>
  <img src="docs/assets/theme-ember-dark-static.svg" width="48%" alt="ember theme, dark mode">
  <img src="docs/assets/theme-ember-light-static.svg" width="48%" alt="ember theme, light mode">
</p>

### `mono`

No hue. It uses bold weight, gray levels and reverse video, so it suits terminals with limited color.

<p>
  <img src="docs/assets/theme-mono-dark-static.svg" width="48%" alt="mono theme, dark mode">
  <img src="docs/assets/theme-mono-light-static.svg" width="48%" alt="mono theme, light mode">
</p>

### `dos`

Retro MS-DOS: the bright white, cyan and yellow CGA palette in a double-line window. It paints its own blue screen whatever the terminal background.

<p>
  <img src="docs/assets/theme-dos-dark-static.svg" width="48%" alt="dos theme, dark terminal">
  <img src="docs/assets/theme-dos-light-static.svg" width="48%" alt="dos theme, light terminal">
</p>

To write your own theme, subclass `DefaultTheme` and override only the elements your palette changes. The [theming guide](https://phptui.dev/themes) and the playground's [`OceanTheme`](playground/themes/OceanTheme.php) show how. To change a few glyphs, pass a closure in place of a class. `->theme(fn(ThemeBuilder $t) => $t->field(fn(FieldOverrides $f) => $f->selector('▶', '=>')))` patches the selected theme in place, and every element the closure doesn't name keeps that theme's look.

## Security

The library treats every value it collects as untrusted input:

- It strips the control bytes a terminal acts on from every string value before drawing or returning it, and keeps newlines and tabs. The stripping covers the JSON payload, environment variables, defaults, discovered values, transform results and text typed or pasted into a field. Array keys keep their original bytes.
- It checks every supplied value against its field's declaration and validator. In headless collection, a value that fails throws a `CollectException`. A failing value of a hidden field is left out.
- It asks the terminal to mark pasted text, so a paste goes only into an open field that holds text and never runs a key binding. A <kbd>Ctrl-C</kbd> byte in a paste still ends the session. A terminal without bracketed paste sends a paste as key presses.
- It links only `http`, `https`, `mailto` and `tel` addresses. A link text that reads as another address shows its target too.
- It runs the editor command from `$VISUAL` or `$EDITOR` as written, so the variable can carry arguments, and shell-escapes the temp file path it appends. It strips control bytes from the saved file too.
- It runs `stty`, `ps` and `mode CON` with fixed arguments to read and set the terminal state.

To report a vulnerability, follow [`SECURITY.md`](SECURITY.md).

## Contributing

The [Contributing guide](https://main--phptui-docs.netlify.app/contributing) covers the development workflow, the quality gates and how to build the documentation and the SVG assets.

---
_This repository was created using the [Scaffold](https://getscaffold.dev/) project template_
