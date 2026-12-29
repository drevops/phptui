# TUI playground

These scripts are runnable examples of the `drevops/phptui` library, 1 file per example. A numbered `NN-topic-` prefix groups them in the order of the [documentation](https://phptui.dev).

Every script is self-contained. It requires the Composer autoloader directly, declares its whole form inline and handles its own output, so you can copy one as a starting point. Some scripts also load a helper class or a fixture. Each script demonstrates 1 thing, and variants are separate scripts. Most scripts take no CLI options. [`03-panels-fullscreen.php`](03-panels-fullscreen.php) takes `--max-width` to narrow the frame and `--halign` to place it. Its `--valign` has no effect, because the script sets no maximum height.

The helper classes are in [`themes/`](themes), [`layouts/`](layouts), [`handlers/`](handlers) and [`marks/`](marks). The fixtures are in [`translations/`](translations) and in [`sample-project/`](sample-project), which the file-picker and discovery demos share.

To run the first example:

```bash
composer install
php playground/01-quickstart.php
```

Every interactive script also runs unattended. Pipe stdin or run it from CI, and the answers come from the defaults and the `PHPTUI_<ID>` environment variables, where `<ID>` is the uppercased field id.

## Examples

The following table lists every group and its scripts:

| Group | Feature | Scripts |
|---|---|---|
| `01-quickstart` | The documentation's quick-start form: the fluent builder, 1 panel and 5 fields. `run()` picks interactive or unattended. | [`01-quickstart.php`](01-quickstart.php) |
| `01-field-ids` | The id a field answers to: derived from the label, or declared after it. | [`01-field-ids.php`](01-field-ids.php) |
| `02-fields-*` | Every field as a 1-field form, plus the whole gallery on 1 panel. | 1 script per field (`02-fields-<name>.php`), plus [`02-fields-all-fields.php`](02-fields-all-fields.php) |
| `02-markup*` | Markup: formatted content in the form flow that collects nothing, as prose, a bordered card and a grid. | [`02-markup.php`](02-markup.php), [`02-markup-table.php`](02-markup-table.php) |
| `02-progress-row` | The progress block: a panel row that runs work when activated and fills a bar in place. For work around a form, see `15-progress-*`. | [`02-progress-row.php`](02-progress-row.php) |
| `03-panels-*` | The full-screen panel browser: drill-in hubs, modal dialogs and the border frame. The layout script shows a grid of windows with 1 row over it and 1 under it, and the fullscreen script takes alignment flags. | [`03-panels-nested.php`](03-panels-nested.php), [`03-panels-modal.php`](03-panels-modal.php), [`03-panels-bordered.php`](03-panels-bordered.php), [`03-panels-borderless.php`](03-panels-borderless.php), [`03-panels-layout.php`](03-panels-layout.php), [`03-panels-fullscreen.php`](03-panels-fullscreen.php) |
| `04-inline-editing` | Editors that open in place on the panel row, and a field that opens full-screen with `->standalone()`. | [`04-inline-editing.php`](04-inline-editing.php) |
| `05-form-logic-*` | Answers that react to other answers: derived values, conditional fields, fix-up rules and a whole section that appears and disappears with everything it holds. | [`05-form-logic-derived-values.php`](05-form-logic-derived-values.php), [`05-form-logic-conditional-fields.php`](05-form-logic-conditional-fields.php), [`05-form-logic-conditional-section.php`](05-form-logic-conditional-section.php), [`05-form-logic-conditional-indent.php`](05-form-logic-conditional-indent.php), [`05-form-logic-fixup-rules.php`](05-form-logic-fixup-rules.php) |
| `06-field-behaviour-*` | Required fields with a derived or declared message, dynamic defaults, validation and transforms, as field closures and as reusable handler classes. | [`06-field-behaviour-closures.php`](06-field-behaviour-closures.php), [`06-field-behaviour-handlers.php`](06-field-behaviour-handlers.php) (loads [`handlers/OrderCode.php`](handlers/OrderCode.php)) |
| `07-discovery` | Update-mode discovery against the bundled `sample-project/` directory: the dotenv, JSON dot-path, path-exists and directory-scan rules, plus a custom environment variable prefix. | [`07-discovery.php`](07-discovery.php) |
| `08-headless-*` | Unattended collection from a JSON payload and environment variables. Also the JSON schema, answer validation, the generated agent help and a command-line tool that includes that help in its own. | [`08-headless-collect.php`](08-headless-collect.php), [`08-headless-schema.php`](08-headless-schema.php), [`08-headless-agent-help.php`](08-headless-agent-help.php), [`08-headless-agent-cli.php`](08-headless-agent-cli.php) |
| `09-themes-*` | The built-in themes, a custom theme class, a theme that declares no capability, per-element overrides without a class, theme options and the field input styles. | 1 script per built-in theme except `default` (`09-themes-<name>.php`), plus [`09-themes-custom.php`](09-themes-custom.php), [`09-themes-floor.php`](09-themes-floor.php), [`09-themes-elements.php`](09-themes-elements.php), [`09-themes-options.php`](09-themes-options.php), [`09-themes-field-boxed.php`](09-themes-field-boxed.php), [`09-themes-field-underline.php`](09-themes-field-underline.php) (load [`themes/OceanTheme.php`](themes/OceanTheme.php), [`themes/PlainTheme.php`](themes/PlainTheme.php), [`themes/AccentTheme.php`](themes/AccentTheme.php)) |
| `10-key-bindings-*` | The `vim` preset, per-binding overrides on top of a preset, your own commands and a hint line chosen at runtime. | [`10-key-bindings-vim.php`](10-key-bindings-vim.php), [`10-key-bindings-custom.php`](10-key-bindings-custom.php), [`10-key-bindings-commands.php`](10-key-bindings-commands.php), [`10-key-bindings-hints.php`](10-key-bindings-hints.php) |
| `11-display-modes-*` | Dark or light mode detected and forced, ASCII glyphs, color off, a static gallery of Unicode and ASCII glyphs and rich text (markdown and clickable links) in each display mode. | [`11-display-modes-mode-auto.php`](11-display-modes-mode-auto.php), [`11-display-modes-mode-forced.php`](11-display-modes-mode-forced.php), [`11-display-modes-ascii.php`](11-display-modes-ascii.php), [`11-display-modes-no-color.php`](11-display-modes-no-color.php), [`11-display-modes-glyph-gallery.php`](11-display-modes-glyph-gallery.php), [`11-display-modes-markdown.php`](11-display-modes-markdown.php) |
| `12-translations` | The library's own wording and the questions translated through a consumer catalog, with an English fallback, both interactively and with no terminal. | [`12-translations.php`](12-translations.php), `translations/es.php`, `translations/uk.php` |
| `12-specification-screen` | The [specification](https://phptui.dev/specification) as a script. It shows the levels a screen is built from, sends keys inward to the innermost block that binds them and collects the same tree with no screen. | [`12-specification-screen.php`](12-specification-screen.php) |
| `13-testing` | The scripted-keystroke harness, which drives the real TUI without a terminal and returns the answers and the rendered frames. | [`13-testing.php`](13-testing.php) |
| `14-produce-box` | The capstone: panels, fields, derived values, conditions and declared behavior in 1 real form. | [`14-produce-box.php`](14-produce-box.php) |
| `15-progress-*` | The progress primitive, for slow work around a form. It draws a spinner when the length is unknown and a determinate bar when it's known. It animates on a TTY and prints a plain line when piped. | [`15-progress-spinner.php`](15-progress-spinner.php), [`15-progress-bar.php`](15-progress-bar.php) |
| `16-loading-data` | A panel's data loaded on demand. A field's `->options()` and a panel's `->preload()` take a callback that runs the first time the panel opens, and the field shows a themed `Loading…`. | [`16-loading-data.php`](16-loading-data.php) |
| `17-query-options` | Options that follow the query. `->optionsFrom()` runs again on every query change, with a themed `Loading…` and a cache per query. `->minQuery()` holds the call back until the query is long enough. | [`17-query-options.php`](17-query-options.php) |
| `18-output-*` | The output primitives, drawn in the theme around a form run: a titled box, an aligned table, the 5 status lines, a definition list, wrapped text, rules and a banner. They drop their color when piped or redirected. | [`18-output-box.php`](18-output-box.php), [`18-output-status.php`](18-output-status.php), [`18-output-definitions.php`](18-output-definitions.php), [`18-output-table.php`](18-output-table.php), [`18-output-text.php`](18-output-text.php) |
| `19-dynamic-options` | Options that follow the answers. An `->options()` callback that takes the run context runs again whenever the answers change, so 1 field's answer narrows another's choices. A choice the narrowed list no longer holds is dropped on screen and refused in headless collection. | [`19-dynamic-options.php`](19-dynamic-options.php) |
| `20-layouts-*` | Layouts: `AbstractLayout` subclasses registered by name for a panel and for the screen, your own blocks placed in the regions around the form and a grid that scrolls as 1 surface. The nested script puts 4 arrangements in 1 form with every region's edges drawn. | [`20-layouts-custom.php`](20-layouts-custom.php), [`20-layouts-region-flow.php`](20-layouts-region-flow.php), [`20-layouts-scrolling.php`](20-layouts-scrolling.php), [`20-layouts-nested.php`](20-layouts-nested.php) (load [`layouts/StallLayout.php`](layouts/StallLayout.php), [`layouts/MarketLayout.php`](layouts/MarketLayout.php), [`layouts/MarketHallLayout.php`](layouts/MarketHallLayout.php), [`layouts/StallFloorLayout.php`](layouts/StallFloorLayout.php)) |
| `21-live-screen*` | A live screen: `->live()` runs a tick callback each time the wait for a key times out, updating a counter beside the trail, and a resized terminal redraws at its new size. <kbd>Ctrl-Z</kbd> hands the terminal to the shell, `bg` keeps the counter going and `fg` brings the screen back. | [`21-live-screen.php`](21-live-screen.php), [`21-live-screen-detach.php`](21-live-screen-detach.php) |
| `21-live-streams` | Live streams: `->watch()` wakes the screen the moment a child process writes to its pipe, showing its latest report beside the trail. | [`21-live-streams.php`](21-live-streams.php) |
| `22-live-table-log` | A live table and a live log: each tick replaces the table rows and writes a line to the log. The selection stays on the same fruit as the rows reorder, the log follows its tail, and <kbd>n</kbd> and <kbd>p</kbd> move the selection. | [`22-live-table-log.php`](22-live-table-log.php) |
| `23-board` | A board: a borderless block that lines up text and marks in columns. Each tick rebuilds the packing bench, turns the spinner beside the crate being weighed and packs the next one. The marks come from an enum that implements `MarkInterface`. | [`23-board.php`](23-board.php) (loads [`marks/CrateMark.php`](marks/CrateMark.php)) |
| `24-live-listing` | A live listing: 1 row per crate under an aligned header, with a selection that <kbd>j</kbd> and <kbd>k</kbd> move. The region scrolls to keep the selected row in sight, and a markup shows the room `fit()` is given from the first frame. | [`24-live-listing.php`](24-live-listing.php) (loads [`marks/CrateMark.php`](marks/CrateMark.php)) |
| `25-live-columns` | Live columns: an inline sub-panel draws 2 listings side by side between a header board and a note. Crates sit under their pallets behind theme-drawn guides. <kbd>j</kbd> and <kbd>k</kbd> move the crate selection, <kbd>n</kbd> and <kbd>p</kbd> move the stall selection, and each column scrolls on its own. | [`25-live-columns.php`](25-live-columns.php) |

## Running the examples

The `@file` docblock of each script shows how to run it. The common patterns are:

```bash
# Interactive TUI (any interactive example).
php playground/14-produce-box.php

# Unattended: defaults and environment answer instead of a keyboard.
PHPTUI_NAME='Summer Box' php playground/14-produce-box.php < /dev/null

# Discovery uses its own env prefix, declared by the form.
BOX_SEASON=winter php playground/07-discovery.php
```

Display modes follow the terminal and the standard environment conventions, so no script needs flags for them:

```bash
NO_COLOR=1 php playground/02-fields-select.php       # color off
LC_ALL=C php playground/02-fields-select.php         # ASCII glyphs
COLORFGBG='0;15' php playground/02-fields-select.php # hint a light background
```

## How the TUI picks a theme

Set the theme on the `Tui` facade with `->theme(...)`, in 1 of 4 ways:

1. **Name the class** with `->theme(YourTheme::class)`. The class needs no registration, as in [`09-themes-custom.php`](09-themes-custom.php). It can declare no capability at all, as in [`09-themes-floor.php`](09-themes-floor.php).
2. **Register a name.** Declare an enum that implements `ThemeNameInterface`, call `ThemeManager::register(AccentThemeName::Accent, AccentTheme::class)`, then `->theme(AccentThemeName::Accent)`. See [`09-themes-options.php`](09-themes-options.php).
3. **Pick a built-in name**, such as `->theme(ThemeName::Midnight)`. The others are `ThemeName::Frost`, `ThemeName::Ember`, `ThemeName::Mono`, `ThemeName::Dos` and `ThemeName::Default`. Each one adapts to dark and light. The separate `ThemeOption::Mode` display option sets the mode. The `09-themes-<name>.php` scripts show every theme except the default one.
4. **Leave it unset**, or call `->theme(ThemeName::Auto)`, to use `ThemeName::Default`. The interactive TUI picks the dark or light mode from the terminal background. It tries an OSC 11 query, then `COLORFGBG`, then falls back to dark. Set `ThemeOption::Mode` to skip the detection. See [`11-display-modes-mode-auto.php`](11-display-modes-mode-auto.php).

To change a few elements of any theme, such as a separator, a selector or a caret, call `->theme(fn(ThemeBuilder $t) => ...)`. The closure groups the elements by block and takes each glyph with its ASCII stand-in. Every other element keeps the theme's own look. See [`09-themes-elements.php`](09-themes-elements.php).

## How the TUI picks a layout

A layout names its regions, sizes them and says which of them scroll. A layout can also scroll as a whole. Set it for the screen on the `Tui` facade with `->layout(...)`, or for a panel's own blocks with the builder's `->layout(...)`. Both take the same names:

1. **Pick a shipped name.** `LayoutName::Default` has a fixed header, a scrolling content region and a fixed footer. `LayoutName::TwoColumn` has 2 columns. `LayoutName::Panel` has 1 region, and a panel uses it when it names no layout.
2. **Register a name.** Declare an enum that implements `LayoutNameInterface`, call `LayoutManager::register(MarketLayoutName::Stall, StallLayout::class)`, then `->layout(MarketLayoutName::Stall)`.
3. **Name the class** with `->layout(YourLayout::class)`. The class needs no registration.

[`20-layouts-custom.php`](20-layouts-custom.php) registers its layouts. An unknown name throws where `->layout()` is written. A layout with no `RegionName::Header` shows no trail.

A grid has no name. To build one in a panel, pass the number of windows in each row, such as `->layout(1, 2)`. [`03-panels-layout.php`](03-panels-layout.php) shows a grid beside a panel with no layout of its own.

To put your own blocks in the regions around the form, call the facade. [`20-layouts-region-flow.php`](20-layouts-region-flow.php) uses all 3 calls:

- `->place(RegionName::Header, $block)` puts a block in a named region, after the trail or the key hints the region already holds.
- `->place(..., tail: TRUE)` packs the block from the end of the region.
- `->flow(RegionName::Header, Axis::Columns)` runs the region's blocks across.

To draw a border around the screen, a region or any block, call `->border(BorderSide::ALL, Border::Rounded, 'Caption')`. Leave out the style to use the theme's. Combine sides with a bitwise or, so a top and a bottom edge make a pair of rules. Each horizontal edge takes 1 row from the bordered block or region, and each vertical edge takes 1 column. See [`20-layouts-nested.php`](20-layouts-nested.php).

## How the TUI sets key bindings

Set the key bindings on the `Tui` facade with `->keys(...)`, in 1 of 4 ways:

1. **Name a preset**, such as `->keys('vim')` for vim navigation, or a name you registered with `KeyMapManager::register('name', MyKeyMap::class)`. See [`10-key-bindings-vim.php`](10-key-bindings-vim.php).
2. **Name a preset class** with `->keys('\Your\KeyMapClass')`. The class needs no registration.
3. **Override single bindings** on top of a preset, as in `->keys('default', [new Binding(Scope::field(FieldType::Select), Action::Accept, KeyName::Tab)])`. A binding names a scope (the base, navigation or a field type), an action and its keys. See [`10-key-bindings-custom.php`](10-key-bindings-custom.php).
4. **Leave it unset** to use the built-in bindings, as most examples do.

To bind keys to a handler of your own, add an instance of the `Command` class to the list of bindings. The command runs from the panels, and the hint line lists it. See [`10-key-bindings-commands.php`](10-key-bindings-commands.php), and [`10-key-bindings-hints.php`](10-key-bindings-hints.php) for a hint line chosen at runtime.

`->keys()` throws when a binding conflicts with another or takes a character that a text field needs.
