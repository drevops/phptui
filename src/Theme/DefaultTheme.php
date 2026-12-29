<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Theme;

use DrevOps\PhpTui\Block\Guide;
use DrevOps\PhpTui\FormException;
use DrevOps\PhpTui\Input\KeyName;
use DrevOps\PhpTui\Primitive\Element\PrimitiveElementsInterface;
use DrevOps\PhpTui\Primitive\Status;
use DrevOps\PhpTui\Terminal\Ansi;
use DrevOps\PhpTui\Terminal\Box;
use DrevOps\PhpTui\Terminal\Markup;
use DrevOps\PhpTui\Terminal\MarkupSegment;
use DrevOps\PhpTui\Terminal\MarkupType;
use DrevOps\PhpTui\Terminal\Table;
use DrevOps\PhpTui\Theme\Capability\ColorSchemeCapableInterface;
use DrevOps\PhpTui\Theme\Capability\ColorSchemeCapableTrait;
use DrevOps\PhpTui\Theme\Capability\DimCapableInterface;
use DrevOps\PhpTui\Theme\Capability\MarkdownCapableInterface;
use DrevOps\PhpTui\Theme\Capability\OccupyCapableInterface;
use DrevOps\PhpTui\Theme\Capability\OverrideCapableInterface;
use DrevOps\PhpTui\Theme\Capability\UnicodeCapableInterface;
use DrevOps\PhpTui\Theme\Capability\UnicodeCapableTrait;
use DrevOps\PhpTui\Theme\Override\Glyph;
use DrevOps\PhpTui\Theme\Override\Overrides;
use DrevOps\PhpTui\Theme\Override\ThemeElement;
use DrevOps\PhpTui\Translation\Translator;
use DrevOps\PhpTui\Utils\Strings;

/**
 * The theme that ships: every element painted, and the pieces built from them.
 *
 * It extends {@see AbstractTheme} and declares colour, a scheme, Unicode,
 * markdown, dimming and occupancy. Each element therefore draws with a palette
 * and a glyph, not the plain string the floor returns.
 *
 * It also draws the pieces a primitive uses - cards, grids, status lines.
 * These take plain strings and arrays and no form state, so the same piece
 * draws standalone and inside a form.
 *
 * Elements that share 1 colour read it from a small protected palette. The
 * palette is not API; it is the single place each hue is defined, so a
 * subclass repaints a family of elements in 1 line.
 *
 * @code
 * class OceanTheme extends DefaultTheme {
 *   protected function accent(): string { return Sgr::of(Sgr::Bold, Sgr::BrightCyan); }
 *   public function fieldConstraint(string $text): string { return $this->paint(Sgr::of(Sgr::Cyan), $text); }
 * }
 * @endcode
 *
 * @package DrevOps\PhpTui\Theme
 */
class DefaultTheme extends AbstractTheme implements PrimitiveElementsInterface, ColorSchemeCapableInterface, DimCapableInterface, MarkdownCapableInterface, OccupyCapableInterface, OverrideCapableInterface, UnicodeCapableInterface {

  use ColorSchemeCapableTrait;
  use UnicodeCapableTrait;

  /**
   * The nominal width of a boxed or underlined input field, in columns.
   */
  protected const int FIELD_WIDTH = 40;

  /**
   * The minimum width of a boxed or underlined input field, in columns.
   */
  protected const int FIELD_MIN_WIDTH = 12;

  /**
   * The default minimum terminal height for fullscreen mode, in rows.
   *
   * Vertical overflow scrolls, so a small minimum is enough: the chrome and a
   * few body lines.
   */
  protected const int MIN_HEIGHT = 10;

  /**
   * The Unicode spinner animation frames, 1 glyph per tick.
   */
  protected const array SPINNER_FRAMES_UNICODE = ['⠋', '⠙', '⠹', '⠸', '⠼', '⠴', '⠦', '⠧', '⠇', '⠏'];

  /**
   * The determinate progress bar's width in cells.
   */
  protected const int PROGRESS_WIDTH = 24;

  /**
   * The columns 1 condition of nesting indents a block by.
   *
   * Equal to the gutter of an unbordered note card, so an indented row and a
   * card align on the same steps.
   */
  protected const int CONDITIONAL_INDENT = 2;

  /**
   * The columns left clear between 2 things drawn side by side.
   */
  protected const int GUTTER = 2;

  /**
   * The left indent of a definition list, in columns.
   */
  protected const int DEFINITION_INDENT = 2;

  /**
   * The gap between a definition's label column and its value, in columns.
   */
  protected const int DEFINITION_GAP = 2;

  /**
   * The chrome a box spends per line: a border column and a gutter, each side.
   */
  protected const int BOX_CHROME = 4;

  /**
   * The columns an unbordered card indents its content by.
   */
  protected const int CARD_INDENT = 2;

  /**
   * The columns a grid with a selection spends on its selector mark.
   */
  protected const int SELECTOR_GUTTER = 2;

  /**
   * Whether markdown in descriptions and notes is rendered, from "markdown".
   */
  protected bool $isMarkdown;

  /**
   * Whether conditional blocks are indented, from "indent_conditional".
   */
  protected bool $isIndentingConditional;

  /**
   * The consumer's overrides, read before every element is drawn.
   */
  protected Overrides $overrides;

  /**
   * Construct a theme.
   *
   * @param int $width
   *   The frame width used for right-aligned badges and the border.
   * @param \DrevOps\PhpTui\Theme\ThemeOptions $options
   *   Display options. Each option is one of a type optionTypes() lists, and
   *   its value is one its allowed() accepts ("color" and "unicode" default
   *   on when unset).
   */
  public function __construct(int $width = ThemeInterface::DEFAULT_WIDTH, ThemeOptions $options = new ThemeOptions()) {
    parent::__construct($width, $options);
    $this->validateOptions();

    $this->overrides = new Overrides();
    $this->isColor = $this->boolOption(ThemeOption::Color, TRUE);
    $this->isUnicode = $this->boolOption(ThemeOption::Unicode, TRUE);
    $this->isMarkdown = $this->boolOption(ThemeOption::Markdown, FALSE);
    $this->isIndentingConditional = $this->boolOption(ThemeOption::IndentConditional, FALSE);
    $this->isDark = $this->mode() === Mode::Dark;

    // In fullscreen the given width is the whole terminal's; a max-width cap
    // keeps the frame readable on very wide terminals (0 leaves it uncapped).
    if ($this->isFullscreen() && $this->maxWidth() > 0) {
      $this->width = min($this->width, $this->maxWidth());
    }

    // A border consumes 2 frame columns plus a 1-column gutter each side.
    // Lay rows out that much narrower to keep right-aligned badges inside it.
    if ($this->borderStyle() !== Border::None) {
      $this->width = max(1, $this->width - self::BOX_CHROME);
    }
  }

  /**
   * Validate the options against their types, failing loudly on a mistake.
   *
   * @throws \DrevOps\PhpTui\FormException
   *   When an option is not one this theme reads or its value is not allowed.
   */
  protected function validateOptions(): void {
    $types = $this->optionTypes();

    foreach ($this->options->entries() as [$option, $value]) {
      if (!in_array($option::class, $types, TRUE)) {
        throw new FormException(Translator::t('Unknown theme option "@key". Known: @known.', [
          '@key' => $option->value,
          '@known' => implode(', ', $this->knownOptions($types)),
        ]));
      }

      $allowed = $option->allowed();

      if ($allowed === NULL) {
        if (!is_int($value) || $value < 0) {
          throw new FormException(Translator::t('@value is not a valid "@key". Use a non-negative integer.', [
            '@value' => $this->showValue($value),
            '@key' => $option->value,
          ]));
        }

        continue;
      }

      if (!in_array($value, $allowed, TRUE)) {
        throw new FormException(Translator::t('@value is not a valid "@key". Allowed: @allowed.', [
          '@value' => $this->showValue($value),
          '@key' => $option->value,
          '@allowed' => implode(', ', array_map($this->showValue(...), $allowed)),
        ]));
      }
    }

    // An explicit minimum above an explicit maximum can never be satisfied:
    // fail at declaration rather than dead-ending the session behind an
    // unresolvable resize notice.
    $bounds = [
      [ThemeOption::MinWidth, ThemeOption::MaxWidth],
      [ThemeOption::MinHeight, ThemeOption::MaxHeight],
    ];

    foreach ($bounds as [$min, $max]) {
      if ($this->options->has($min) && $this->integerOption($max, 0) > 0 && $this->integerOption($min, 0) > $this->integerOption($max, 0)) {
        throw new FormException(Translator::t('"@min" must not exceed "@max".', [
          '@min' => $min->value,
          '@max' => $max->value,
        ]));
      }
    }
  }

  /**
   * The option enums this theme reads.
   *
   * A concrete theme adds its own by merging over the base -
   * `return [AccentOption::class, ...parent::optionTypes()];`.
   *
   * @return list<class-string<\DrevOps\PhpTui\Theme\ThemeOptionInterface>>
   *   The option enum classes.
   */
  protected function optionTypes(): array {
    return [ThemeOption::class];
  }

  /**
   * The names of every option the given option enums declare.
   *
   * @param list<class-string<\DrevOps\PhpTui\Theme\ThemeOptionInterface>> $types
   *   The option enum classes.
   *
   * @return list<string>
   *   The option names.
   */
  protected function knownOptions(array $types): array {
    $names = [];

    foreach ($types as $type) {
      foreach ($type::cases() as $option) {
        $names[] = (string) $option->value;
      }
    }

    return $names;
  }

  /**
   * Render an option value for an error message.
   *
   * @param mixed $value
   *   The value.
   *
   * @return string
   *   A readable representation.
   */
  protected function showValue(mixed $value): string {
    if (is_bool($value)) {
      return $value ? 'true' : 'false';
    }

    if ($value instanceof \BackedEnum) {
      return '"' . $value->value . '"';
    }

    return is_scalar($value) ? '"' . $value . '"' : gettype($value);
  }

  /**
   * A boolean display option, or a default when unset.
   *
   * @param \DrevOps\PhpTui\Theme\ThemeOptionInterface $option
   *   The option (e.g. ThemeOption::Color, or a theme's own).
   * @param bool $default
   *   The value to use when the option is unset.
   *
   * @return bool
   *   The option value.
   */
  protected function boolOption(ThemeOptionInterface $option, bool $default): bool {
    $value = $this->options->get($option);

    return is_bool($value) ? $value : $default;
  }

  /**
   * An integer display option, or a default when unset.
   *
   * @param \DrevOps\PhpTui\Theme\ThemeOptionInterface $option
   *   The option (e.g. ThemeOption::MinWidth).
   * @param int $default
   *   The value to use when the option is unset.
   *
   * @return int
   *   The option value.
   */
  protected function integerOption(ThemeOptionInterface $option, int $default): int {
    $value = $this->options->get($option);

    return is_int($value) ? $value : $default;
  }

  /**
   * An enum display option, or a default when unset.
   *
   * @param \DrevOps\PhpTui\Theme\ThemeOptionInterface $option
   *   The option (e.g. ThemeOption::Spacing, or a theme's own).
   * @param class-string<T> $enum
   *   The enum the option's values belong to.
   * @param T $default
   *   The case to use when the option is unset.
   *
   * @return T
   *   The option case.
   *
   * @template T of \UnitEnum
   */
  protected function enumOption(ThemeOptionInterface $option, string $enum, \UnitEnum $default): \UnitEnum {
    $value = $this->options->get($option);

    return $value instanceof $enum ? $value : $default;
  }

  /**
   * The colour-mode option.
   *
   * @return \DrevOps\PhpTui\Theme\Mode
   *   The mode; dark when unset.
   */
  protected function mode(): Mode {
    return $this->enumOption(ThemeOption::Mode, Mode::class, Mode::Dark);
  }

  /**
   * Whether the markdown subset is drawn, from "markdown".
   *
   * @return bool
   *   TRUE when it is drawn rather than left as literal text.
   */
  public function isMarkdown(): bool {
    return $this->isMarkdown;
  }

  /**
   * {@inheritdoc}
   *
   * A rounded box when unset: a form is framed unless it explicitly asks for
   * no border.
   */
  public function borderStyle(): Border {
    return $this->enumOption(ThemeOption::Border, Border::class, Border::Rounded);
  }

  /**
   * The field-input style option.
   *
   * @return \DrevOps\PhpTui\Theme\FieldStyle
   *   The field style; flat when unset.
   */
  protected function field(): FieldStyle {
    return $this->enumOption(ThemeOption::Field, FieldStyle::class, FieldStyle::Flat);
  }

  /**
   * {@inheritdoc}
   */
  public function isFullscreen(): bool {
    return $this->boolOption(ThemeOption::Fullscreen, FALSE);
  }

  /**
   * {@inheritdoc}
   */
  public function halign(): HAlign {
    return $this->enumOption(ThemeOption::HAlign, HAlign::class, HAlign::Left);
  }

  /**
   * {@inheritdoc}
   */
  public function valign(): VAlign {
    return $this->enumOption(ThemeOption::VAlign, VAlign::class, VAlign::Top);
  }

  /**
   * {@inheritdoc}
   */
  public function minWidth(): int {
    return $this->integerOption(ThemeOption::MinWidth, 0);
  }

  /**
   * {@inheritdoc}
   */
  public function minHeight(): int {
    return $this->integerOption(ThemeOption::MinHeight, self::MIN_HEIGHT);
  }

  /**
   * {@inheritdoc}
   */
  public function maxWidth(): int {
    return $this->integerOption(ThemeOption::MaxWidth, 0);
  }

  /**
   * {@inheritdoc}
   */
  public function maxHeight(): int {
    return $this->integerOption(ThemeOption::MaxHeight, 0);
  }

  /**
   * {@inheritdoc}
   */
  public function spacing(): Spacing {
    return $this->enumOption(ThemeOption::Spacing, Spacing::class, Spacing::Padded);
  }

  /**
   * {@inheritdoc}
   *
   * A styled span closes with a full reset, so a background opened once would
   * not survive it. The driver instead re-opens this background on every line
   * and after every reset and erases each line to its end, so the whole screen
   * fills with it.
   */
  public function background(): ?string {
    return NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function dim(string $text): string {
    return $this->paint(Sgr::of(Sgr::Dim), $text);
  }

  /**
   * {@inheritdoc}
   */
  public function overrides(Overrides $overrides): static {
    $this->overrides = $overrides;

    return $this;
  }

  /**
   * The glyph a consumer stated for an element, resolved for the display mode.
   *
   * @param \DrevOps\PhpTui\Theme\Override\ThemeElement $element
   *   The element.
   *
   * @return string|null
   *   The glyph, or NULL when nobody stated one.
   */
  protected function overriddenGlyph(ThemeElement $element): ?string {
    $override = $this->overrides->glyphOf($element);

    return $override instanceof Glyph ? $this->glyph($override->glyph, $override->ascii) : NULL;
  }

  /**
   * The hue for what is current, in progress or picked.
   *
   * It is the 1 colour a theme is recognised by, so it is defined once. The
   * cursor, the caret, an exclusive mark and every in-progress indicator use
   * it, and a subclass repaints them all by overriding this.
   *
   * @return string
   *   The SGR parameters.
   */
  protected function accent(): string {
    return $this->isDark ? Sgr::of(Sgr::Bold, Sgr::Cyan) : Sgr::of(Sgr::Bold, Sgr::Blue);
  }

  /**
   * Draw text in the accent hue.
   *
   * @param string $text
   *   The text.
   *
   * @return string
   *   The painted text.
   */
  protected function highlight(string $text): string {
    return $this->paint($this->accent(), $text);
  }

  /**
   * The hue of guidance text.
   *
   * A step along the grey ramp, not a hue of its own. A coloured guidance line
   * reads as output the field produced, not as chrome describing what the
   * field expects.
   *
   * @return string
   *   The SGR parameters.
   */
  protected function guidance(): string {
    return Sgr::of(Sgr::Italic, Sgr::Pewter);
  }

  /**
   * The hue of prose.
   *
   * Never bold: bold gives an explanation the same weight as the thing it
   * explains.
   *
   * @return string
   *   The SGR parameters.
   */
  protected function descriptionHue(): string {
    return Sgr::of(Sgr::Grey);
  }

  /**
   * The hue of a heading over a run of rows.
   *
   * @return string
   *   The SGR parameters.
   */
  protected function headingHue(): string {
    return Sgr::of(Sgr::Bold, Sgr::Grey);
  }

  /**
   * Draw a heading: a name for what follows it.
   *
   * @param string $text
   *   The text.
   *
   * @return string
   *   The painted text.
   */
  protected function title(string $text): string {
    return $this->paint($this->accent(), $this->linkify($text));
  }

  /**
   * Draw a name: what something is called, rather than what it holds.
   *
   * @param string $text
   *   The text.
   * @param bool $emphatic
   *   Whether it is weighted above the names around it.
   *
   * @return string
   *   The painted text.
   */
  protected function label(string $text, bool $emphatic = FALSE): string {
    return $this->paint($this->emphasize('', $emphatic), $this->linkify($text));
  }

  /**
   * Draw an answer: what something holds, rather than what it is called.
   *
   * @param string $text
   *   The text.
   * @param bool $emphatic
   *   Whether it is weighted above the answers around it.
   *
   * @return string
   *   The painted text.
   */
  protected function value(string $text, bool $emphatic = FALSE): string {
    return $this->paint($this->emphasize(Sgr::of(Sgr::Green), $emphatic), $text);
  }

  /**
   * Draw prose: what explains something, rather than what it says.
   *
   * A subclass that changes only the colour overrides descriptionHue(), so the
   * links in the text still resolve.
   *
   * @param string $text
   *   The text.
   *
   * @return string
   *   The painted text.
   */
  protected function description(string $text): string {
    return $this->paint($this->descriptionHue(), $this->linkify($text));
  }

  /**
   * Draw an aside, quieter than prose.
   *
   * @param string $text
   *   The text.
   *
   * @return string
   *   The painted text.
   */
  protected function footer(string $text): string {
    return $this->paint(Sgr::of(Sgr::Grey), $text);
  }

  /**
   * Draw a heading over a run of rows.
   *
   * A subclass that changes only the colour overrides headingHue(), so the
   * links in the text still resolve.
   *
   * @param string $text
   *   The text.
   *
   * @return string
   *   The painted text.
   */
  protected function heading(string $text): string {
    return $this->paint($this->headingHue(), $this->linkify($text));
  }

  /**
   * Draw box-drawing characters.
   *
   * @param string $text
   *   The run of glyphs.
   *
   * @return string
   *   The painted run.
   */
  protected function border(string $text): string {
    return $this->paint($this->isDark ? Sgr::of(Sgr::Cyan) : Sgr::of(Sgr::Blue), $text);
  }

  /**
   * Draw a mark that needs attention but does not report a failure.
   *
   * @param string $text
   *   The text.
   *
   * @return string
   *   The painted text.
   */
  protected function indicator(string $text): string {
    return $this->paint($this->isDark ? Sgr::of(Sgr::Bold, Sgr::Yellow) : Sgr::of(Sgr::Magenta), $text);
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function overflowMarker(bool $above): string {
    return $this->indicator($above ? $this->glyph('▲', '^') : $this->glyph('▼', 'v'));
  }

  /**
   * Draw a statement that something failed.
   *
   * @param string $text
   *   The text.
   *
   * @return string
   *   The painted text.
   */
  protected function error(string $text): string {
    return $this->paint(Sgr::of(Sgr::Red), $text);
  }

  /**
   * The cursor mark, or a space in its place.
   *
   * @param bool $selected
   *   Whether the cursor rests here.
   *
   * @return string
   *   The mark.
   */
  protected function marker(bool $selected): string {
    return $selected ? $this->highlight($this->glyph('❯', '>')) : ' ';
  }

  /**
   * Resolve any `[text](url)` links in a single line of chrome text.
   *
   * @param string $text
   *   The text.
   *
   * @return string
   *   The text with links resolved to the terminal's capability.
   */
  protected function linkify(string $text): string {
    return Markup::links($text, $this->isColor);
  }

  /**
   * The visible text of a single line once its links are resolved.
   *
   * @param string $text
   *   The text.
   *
   * @return string
   *   The text each link shows in place of its source; text without a link is
   *   returned as it is.
   */
  protected function linkText(string $text): string {
    $linked = $this->linkify($text);

    return $linked === $text ? $text : Ansi::strip($linked);
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function keyGlyph(KeyName|string $key): string {
    if (!$key instanceof KeyName) {
      return $key;
    }

    return match ($key) {
      KeyName::Up, KeyName::MouseWheelUp => $this->glyph('↑', '^'),
      KeyName::Down, KeyName::MouseWheelDown => $this->glyph('↓', 'v'),
      KeyName::Left => $this->glyph('←', '<'),
      KeyName::Right => $this->glyph('→', '>'),
      KeyName::Enter => $this->glyph('↵', '<'),
      KeyName::Escape => Translator::t('esc'),
      KeyName::Interrupt => Translator::t('ctrl-c'),
      KeyName::Suspend => Translator::t('ctrl-z'),
      KeyName::Tab => Translator::t('tab'),
      KeyName::Space => Translator::t('space'),
      KeyName::Backspace => $this->glyph('⌫', Translator::t('bksp')),
      KeyName::Delete => Translator::t('del'),
      KeyName::Home => Translator::t('home'),
      KeyName::End => Translator::t('end'),
      KeyName::PageUp => Translator::t('pgup'),
      KeyName::PageDown => Translator::t('pgdn'),
    };
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function chromeBorder(string $text): string {
    return $this->border($text);
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function chromeGutter(): int {
    return self::GUTTER;
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function chromeIndent(int $depth): string {
    if (!$this->isIndentingConditional) {
      return '';
    }

    return str_repeat(' ', self::CONDITIONAL_INDENT * max(0, $depth));
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function breadcrumbLabel(string $text): string {
    return $this->paint(Sgr::of(Sgr::Grey), $text);
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function breadcrumbSeparator(): string {
    return $this->overriddenGlyph(ThemeElement::BreadcrumbSeparator) ?? $this->glyph('›', '>');
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function legendKey(string $text): string {
    // Uppercase distinguishes a key from its description, so the key needs no
    // bold. Uppercasing here and not at each source also uppercases a
    // translated key name.
    return $this->paint($this->overrides->styleOf(ThemeElement::LegendKey) ?? Sgr::of(Sgr::Grey), Strings::upper($text));
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function legendDescription(string $text): string {
    return $this->paint(Sgr::of(Sgr::Grey), $text);
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function legendSeparator(): string {
    return $this->paint(Sgr::of(Sgr::Ash), $this->overriddenGlyph(ThemeElement::LegendSeparator) ?? $this->glyph('·', '*'));
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function fieldSelector(bool $selected): string {
    $glyph = $this->overriddenGlyph(ThemeElement::FieldSelector);

    // An override replaces the glyph and not the colour, so the cursor keeps
    // the accent of every other accented element.
    if ($glyph === NULL || !$selected) {
      return $this->marker($selected);
    }

    return $this->highlight($glyph);
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function fieldLabel(string $text): string {
    return $this->label($text);
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function fieldHelpMarker(): string {
    // The label's own colour and never bold: the mark is part of the label it
    // follows, and bold would make it compete with the label.
    //
    // A superscript, not an enclosed glyph. An enclosed question mark can have
    // no glyph in a monospace font (⍰ renders as a missing-character box).
    // Others (ⓘ, ℹ) are wider than 1 cell and are distorted by a surface that
    // fixes each cell's advance. A superscript is narrow, so it renders
    // correctly on both.
    return $this->overriddenGlyph(ThemeElement::FieldHelpMarker) ?? $this->paint('', $this->glyph('ⁱ', '[?]'));
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function fieldValue(string $text): string {
    return $this->value($text);
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function fieldValueSeparator(): string {
    return $this->overrides->textOf(ThemeElement::FieldValueSeparator) ?? ', ';
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function fieldMask(): string {
    return $this->glyph('•', '*');
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function fieldBadge(string $text): string {
    return $this->paint(Sgr::of(Sgr::Reverse), $text);
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function fieldDescription(string $text): string {
    return $this->description($text);
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function fieldOption(string $text, bool $chosen, bool $focused = FALSE): string {
    // Focus is the more prominent of the 2 states and the only one that moves,
    // so focus takes the accent and a picked option takes bold.
    if ($focused) {
      return $this->highlight($text);
    }

    return $this->label($text, $chosen);
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function fieldOptionMatch(string $text): string {
    return $this->paint($this->isDark ? Sgr::of(Sgr::Bold, Sgr::Yellow) : Sgr::of(Sgr::Bold, Sgr::Magenta), $text);
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function fieldOptionSelector(bool $selected): string {
    $glyph = $this->overriddenGlyph(ThemeElement::FieldOptionSelector);

    if ($glyph === NULL || !$selected) {
      return $this->marker($selected);
    }

    return $this->highlight($glyph);
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function fieldOptionMarker(bool $chosen, bool $exclusive = FALSE): string {
    $glyph = $this->overriddenGlyph(ThemeElement::FieldOptionMarker);

    // An override states only the picked mark, so an unpicked option keeps the
    // mark the theme draws for it.
    if ($glyph !== NULL && $chosen) {
      return $exclusive ? $this->paint($this->accent(), $glyph) : $this->value($glyph);
    }

    // A round mark for a question that takes 1 answer and a square mark for a
    // question that takes several, so the shape shows how many before anything
    // is picked.
    if ($exclusive) {
      return $chosen ? $this->paint($this->accent(), $this->glyph('●', '(*)')) : $this->glyph('○', '( )');
    }

    return $chosen ? $this->value($this->glyph('◼', '[x]')) : $this->glyph('◻', '[ ]');
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function fieldOptionNote(string $text): string {
    return $this->paint(Sgr::of(Sgr::Grey), $text);
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function fieldOptionDescription(string $text): string {
    // Italic in the description's grey: the text describes an option and not
    // the field, and the italic marks it as belonging to the option above.
    return $this->paint(Sgr::of(Sgr::Italic, Sgr::Grey), $this->linkify($text));
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function fieldOptionSeparator(): string {
    return $this->renderRule();
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function fieldConstraint(string $text): string {
    // Guidance is less prominent than the question but distinct from an
    // option's description, which sits directly above it. Italic reinforces
    // the hue where the surface renders it. Where neither renders, the line
    // opens with a mark, which no display mode strips.
    $marked = $this->isColor() ? $text : $this->glyph('› ', '> ') . $text;

    return $this->paint($this->guidance(), $this->linkify($marked));
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function fieldError(string $text): string {
    return $this->error($text);
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function fieldCaret(): string {
    $glyph = $this->overriddenGlyph(ThemeElement::FieldCaret);

    return $this->highlight($glyph ?? $this->glyph('█', '|'));
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function fieldDraft(string $text): string {
    // The draft takes no colour: the caret marks the position in it, and
    // painted text would read as an accepted answer.
    return $text;
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function fieldGhost(string $text): string {
    return $this->isColor ? $this->paint(Sgr::of(Sgr::Grey), $text) : '';
  }

  /**
   * {@inheritdoc}
   *
   * The flat style is the draft with a plain caret. The boxed and underline
   * styles wrap it in a fixed-width filled or underlined field, so the entry
   * area reads as an input the way an MS-DOS form marked its fields.
   *
   * The fill extends behind the value text. A reverse-video caret is drawn
   * over the character at its position, so the letter stays visible.
   */
  #[\Override]
  public function fieldInput(string $before, string $after, string $ghost = ''): string {
    if (!$this->isColor || $this->field() === FieldStyle::Flat) {
      return $this->fieldDraft($before) . $this->fieldCaret() . $this->fieldDraft($after) . ($ghost === '' ? '' : $this->fieldGhost($ghost));
    }

    // The caret reverses the character it sits on (a space at the line end), so
    // the cursor highlights the letter rather than hiding it behind a block.
    $cursor_char = $after === '' ? ' ' : Strings::substr($after, 0, 1);
    $tail = $after === '' ? '' : Strings::substr($after, 1);

    $target = max(self::FIELD_MIN_WIDTH, min($this->width, self::FIELD_WIDTH));
    $visible = Strings::length($before) + 1 + Strings::length($tail) + Strings::length($ghost);
    $pad = str_repeat(' ', max(0, $target - $visible));

    // The caret (reverse) and ghost (dim) toggle off again (27, 22) instead of
    // resetting, so the field fill runs unbroken behind the whole value - the
    // only reset is Ansi::style()'s closing one.
    $cursor = Ansi::sgr(Sgr::of(Sgr::Reverse)) . $cursor_char . Ansi::sgr(Sgr::of(Sgr::ReverseOff));
    $suffix = $ghost === '' ? '' : Ansi::sgr(Sgr::of(Sgr::Dim)) . $ghost . Ansi::sgr(Sgr::of(Sgr::DimOff));

    // Underline styles draw the value colour; a box fills it - light on dark
    // (black on grey), dark on light (white on blue) - so the field reads
    // against either terminal background.
    $fill = $this->field() === FieldStyle::Underline ? Sgr::of(Sgr::Underline, Sgr::Green) : ($this->isDark ? Sgr::of(Sgr::Black, Sgr::OnGrey) : Sgr::of(Sgr::BrightWhite, Sgr::OnBlue));

    return Ansi::style($before . $cursor . $tail . $suffix . $pad, $fill);
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function fieldScale(int $current, int $min, int $max, string $caption): string {
    // The filled run carries the theme's accent; the empty remainder and the
    // readout stay plain, so the scale reads with colour off and in ASCII
    // alike.
    [$on, $off] = $this->isUnicode ? ['●', '○'] : ['*', '-'];
    $caption = $this->oneLine($caption);

    // Clamp onto the scale, so a point outside the range does not produce a
    // run of negative length. The lowest point still fills 1 cell, as every
    // point does. The frame width bounds the run because nothing wider can be
    // drawn, so a huge range yields a truncated line and does not exhaust
    // memory.
    $points = max(1, min($this->width, $max - $min + 1));
    $filled = max(1, min($points, $current - $min + 1));

    $line = $this->highlight(str_repeat($on, $filled)) . str_repeat($off, $points - $filled) . ' ' . $current . '/' . $max;

    return $caption === '' ? $line : $line . ' ' . $caption;
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function fieldLoading(): string {
    // The word precedes the ellipsis: an ellipsis alone shows activity without
    // naming it, and the reader must learn the field is fetching, not broken.
    // Dim marks the text as the field's own aside. It is steady because
    // terminals that render blink are rarer than those that do not.
    return $this->paint(Sgr::of(Sgr::Dim, Sgr::Grey), Translator::t('Loading') . $this->glyph('…', '...'));
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function fieldState(string $text): string {
    return $this->footer($text);
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function fieldCaption(string $text): string {
    // A caption and a constraint both describe the list and are not part of
    // it. Bold steel against the italic grey of guidance separates them, and
    // separates the caption from the panel's own trail.
    return $this->paint(Sgr::of(Sgr::Bold, Sgr::Steel), $text);
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function panelSelector(bool $selected): string {
    return $this->marker($selected);
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function panelTitle(string $text): string {
    return $this->title($text);
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function panelDescend(): string {
    return $this->description($this->glyph('›', '>'));
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function panelDescription(string $text): string {
    return $this->description($text);
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function panelSummary(string $text): string {
    return $this->value($text);
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function panelSummarySeparator(): string {
    return $this->description($this->glyph('·', '*'));
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function markupTitle(string $text): string {
    return $this->title($text);
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function markupLine(string $text): string {
    return $this->description($text);
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function markupStrong(string $text): string {
    return $this->paint(Sgr::of(Sgr::Bold), $text);
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function markupEmphasis(string $text): string {
    return $this->paint(Sgr::of(Sgr::Italic), $text);
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function markupCode(string $text): string {
    return $this->paint($this->isDark ? Sgr::of(Sgr::BrightYellow) : Sgr::of(Sgr::Magenta), $text);
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function markupLink(string $text, string $url): string {
    return Markup::hyperlink($text, $url, $this->isColor);
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function markupBullet(): string {
    return $this->glyph('•', '-');
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function actionSelector(bool $selected): string {
    return $this->marker($selected);
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function actionButton(string $label): string {
    return $this->value($this->frameAction($label));
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function actionSelected(string $label): string {
    return $this->paint(Sgr::of(Sgr::Bold, Sgr::Reverse), $this->frameAction($label));
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function actionSeparator(): string {
    return '  ';
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function actionRefusal(string $reason): string {
    return $this->error($reason);
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function borderTopLeft(Border $style): string {
    return match ($style) {
      Border::Rounded => $this->glyph('╭', '+'),
      Border::Double => $this->glyph('╔', '+'),
      Border::None, Border::Line => $this->glyph('┌', '+'),
    };
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function borderTopRight(Border $style): string {
    return match ($style) {
      Border::Rounded => $this->glyph('╮', '+'),
      Border::Double => $this->glyph('╗', '+'),
      Border::None, Border::Line => $this->glyph('┐', '+'),
    };
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function borderBottomLeft(Border $style): string {
    return match ($style) {
      Border::Rounded => $this->glyph('╰', '+'),
      Border::Double => $this->glyph('╚', '+'),
      Border::None, Border::Line => $this->glyph('└', '+'),
    };
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function borderBottomRight(Border $style): string {
    return match ($style) {
      Border::Rounded => $this->glyph('╯', '+'),
      Border::Double => $this->glyph('╝', '+'),
      Border::None, Border::Line => $this->glyph('┘', '+'),
    };
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function borderLeftJunction(Border $style): string {
    return match ($style) {
      Border::Double => $this->glyph('╠', '+'),
      Border::None, Border::Line, Border::Rounded => $this->glyph('├', '+'),
    };
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function borderRightJunction(Border $style): string {
    return match ($style) {
      Border::Double => $this->glyph('╣', '+'),
      Border::None, Border::Line, Border::Rounded => $this->glyph('┤', '+'),
    };
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function borderHorizontal(Border $style): string {
    return match ($style) {
      Border::Double => $this->glyph('═', '='),
      Border::None, Border::Line, Border::Rounded => $this->glyph('─', '-'),
    };
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function borderVertical(Border $style): string {
    return match ($style) {
      Border::Double => $this->glyph('║', '|'),
      Border::None, Border::Line, Border::Rounded => $this->glyph('│', '|'),
    };
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function borderPaint(string $text): string {
    return $this->chromeBorder($text);
  }

  /**
   * Frame an action's label.
   *
   * The theme owns the framing and the block holds only labels, so a subclass
   * that draws a button differently overrides this alone.
   *
   * @param string $label
   *   The label.
   *
   * @return string
   *   The framed label.
   */
  protected function frameAction(string $label): string {
    return '[ ' . $label . ' ]';
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function progressSelector(bool $selected): string {
    return $this->marker($selected);
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function progressCaption(string $text): string {
    return $this->oneLine($text);
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function progressSpinner(int $frame): string {
    $frames = $this->isUnicode ? self::SPINNER_FRAMES_UNICODE : self::SPINNER_FRAMES_ASCII;

    return $this->highlight($frames[abs($frame) % count($frames)]);
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function progressTrack(int $filled, int $width): string {
    [$fill, $track] = $this->isUnicode ? ['█', '░'] : ['#', '-'];
    $filled = max(0, min($width, $filled));

    return '[' . ($filled > 0 ? $this->highlight(str_repeat($fill, $filled)) : '') . str_repeat($track, $width - $filled) . ']';
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function progressCount(int $current, int $total): string {
    return $current . '/' . $total;
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function boardText(string $text, ?Tone $tone = NULL, bool $strong = FALSE): string {
    $text = $this->toned($tone, $text);

    // Bold wraps the toned run, so a strong run keeps the tone's hue.
    return $strong ? $this->paint(Sgr::of(Sgr::Bold), $text) : $text;
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function boardMark(string $glyph, string $ascii, ?Tone $tone = NULL): string {
    return $this->toned($tone, $this->glyph($glyph, $ascii));
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function boardDivider(): string {
    return $this->footer($this->glyph('│', '|'));
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function boardSelector(bool $selected): string {
    return $this->marker($selected);
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function boardRule(): string {
    return $this->renderRule();
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function boardEllipsis(): string {
    return $this->footer($this->glyph('…', '...'));
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function boardGuide(Guide $guide): string {
    return $this->footer(match ($guide) {
      Guide::Branch => $this->glyph('├', '|-'),
      Guide::Last => $this->glyph('└', '`-'),
      Guide::Through => $this->glyph('│', '|'),
    });
  }

  /**
   * Draw text in the hue a tone maps to.
   *
   * Each tone uses the helper of the role it names, so a theme that repaints
   * the helper repaints the tone too.
   *
   * @param \DrevOps\PhpTui\Theme\Tone|null $tone
   *   The tone, or NULL for plain text.
   * @param string $text
   *   The text.
   *
   * @return string
   *   The painted text.
   */
  protected function toned(?Tone $tone, string $text): string {
    return match ($tone) {
      NULL => $text,
      Tone::Accent => $this->highlight($text),
      Tone::Success => $this->value($text),
      Tone::Warning => $this->indicator($text),
      Tone::Error => $this->error($text),
      Tone::Muted => $this->footer($text),
    };
  }

  /**
   * {@inheritdoc}
   */
  public function renderSpinner(int $frame, string $caption): string {
    // Composed from the same elements the in-form indicator draws, so a theme
    // that restyles the glyph restyles it in every place it appears.
    $glyph = $this->progressSpinner($frame);
    $caption = $this->progressCaption($caption);

    return $caption === '' ? $glyph : $glyph . ' ' . $caption;
  }

  /**
   * {@inheritdoc}
   */
  public function renderProgressBar(int $current, int $total, string $caption, string $label): string {
    // Composed from the same elements the in-form bar draws, so a theme that
    // restyles the track or the count restyles both places it appears.
    $caption = $this->progressCaption($caption);
    $label = $this->oneLine($label);

    // A total of 0 has no ratio, so the bar draws full and not empty: no work
    // remains.
    $ratio = $total > 0 ? $current / $total : 1.0;
    $bar = $this->progressTrack((int) round($ratio * self::PROGRESS_WIDTH), self::PROGRESS_WIDTH);
    $line = ($caption === '' ? '' : $caption . ' ') . $bar . ' ' . $this->progressCount($current, $total);

    return $label === '' ? $line : $line . ' ' . $label;
  }

  /**
   * {@inheritdoc}
   */
  public function renderCard(string $title, array $body, array $headers = [], array $rows = [], bool $bordered = TRUE, int $reserved = 0): array {
    // A bordered card spends a border column and a gutter each side; an
    // unbordered one only its indent. Either way the content wraps to what is
    // left rather than being clipped against the chrome.
    $inner = max(1, $this->width - $reserved - ($bordered ? self::BOX_CHROME : self::CARD_INDENT));

    $content = [];

    if ($title !== '') {
      // Wrapped like the body: a title too long for the card would otherwise be
      // clipped against the border rather than carried onto the next row.
      foreach ($this->wrapLines($title, $inner) as $line) {
        $content[] = $this->heading($line);
      }
    }

    foreach ($body as $source) {
      foreach ($this->wrapMarkup($source, $inner) as $line) {
        $content[] = $line;
      }
    }

    foreach ($this->cardTable($headers, $rows, $inner, $content !== []) as $line) {
      $content[] = $line;
    }

    if ($content === []) {
      return [];
    }

    if (!$bordered) {
      return array_map(static fn(string $line): string => str_repeat(' ', self::CARD_INDENT) . $line, $content);
    }

    return $this->boxedNote($content, $reserved);
  }

  /**
   * {@inheritdoc}
   */
  public function renderText(string $text): array {
    return $this->wrapMarkup($text, max(1, $this->width));
  }

  /**
   * {@inheritdoc}
   */
  public function renderTable(array $headers, array $rows, ?int $selected = NULL): array {
    if ($selected === NULL) {
      return $this->tableLines($headers, $rows, $this->width);
    }

    $lines = $this->tableLines($headers, $rows, max(1, $this->width - self::SELECTOR_GUTTER), $selected);
    // A top rule opens the grid, and a header adds its row and a rule under it.
    $first = $headers === [] ? 1 : 3;
    // An index past the last row would land on the bottom rule.
    $selected = $selected < count($rows) ? $selected : -1;
    $marked = [];

    foreach ($lines as $index => $line) {
      // A grid already at its narrowest can still exceed the width the gutter
      // leaves it, so the marked line is cut to the frame.
      $marked[] = Ansi::slice($this->marker($selected >= 0 && $index - $first === $selected) . ' ' . $line, max(1, $this->width));
    }

    return $marked;
  }

  /**
   * {@inheritdoc}
   */
  public function renderRule(): string {
    return $this->footer(str_repeat($this->glyph('─', '-'), max(1, $this->width)));
  }

  /**
   * {@inheritdoc}
   */
  public function renderBanner(string $logo, string $version): array {
    $lines = [];

    foreach (explode("\n", $logo) as $line) {
      $lines[] = $this->title($line);
    }

    if ($version !== '') {
      $lines[] = '';
      $lines[] = $this->footer(Translator::t('Version: @version', ['@version' => $version]));
    }

    return $lines;
  }

  /**
   * {@inheritdoc}
   */
  public function renderStatus(Status $status, string $text): string {
    // The glyph and the message share 1 colour, so the line reads as a single
    // statement. Without colour the glyph alone distinguishes the 5 kinds.
    $line = rtrim($this->statusGlyph($status) . ' ' . $this->linkify($this->oneLine($text)));

    return match ($status) {
      Status::Note => $this->description($line),
      Status::Info => $this->highlight($line),
      Status::Success => $this->value($line),
      Status::Warning => $this->indicator($line),
      Status::Error => $this->error($line),
    };
  }

  /**
   * {@inheritdoc}
   */
  public function renderDefinitions(array $pairs): array {
    $rows = [];

    foreach ($pairs as $label => $value) {
      // A numeric-string label arrives as an integer array key; the cast keeps
      // the width maths and the styling working on strings either way.
      $rows[] = [$this->oneLine((string) $label), $this->oneLine($value)];
    }

    if ($rows === []) {
      return [];
    }

    $widest = 0;

    foreach ($rows as $row) {
      $widest = max($widest, Ansi::width($row[0]));
    }

    // A very long label would leave the values no room, so the label column
    // stops at half the frame and a longer label is clipped to it.
    $column = max(1, min($widest, intdiv($this->width, 2)));
    $value_width = max(1, $this->width - self::DEFINITION_INDENT - $column - self::DEFINITION_GAP);

    $lines = [];

    foreach ($rows as $row) {
      foreach ($this->definitionLines($row[0], $row[1], $column, $value_width) as $line) {
        $lines[] = $line;
      }
    }

    return $lines;
  }

  /**
   * The glyph that leads a status line.
   *
   * @param \DrevOps\PhpTui\Primitive\Status $status
   *   The kind of status.
   *
   * @return string
   *   The glyph, respecting the theme's Unicode mode.
   */
  protected function statusGlyph(Status $status): string {
    // Every glyph is 1 column wide in any terminal - none has an emoji
    // presentation or an East Asian width - so a run of status lines aligns.
    return match ($status) {
      Status::Note => $this->glyph('•', '-'),
      Status::Info => $this->glyph('›', '>'),
      Status::Success => $this->glyph('✓', '+'),
      Status::Warning => '!',
      Status::Error => $this->glyph('✗', 'x'),
    };
  }

  /**
   * Render 1 definition: its label, its value, and any wrapped continuation.
   *
   * @param string $label
   *   The label.
   * @param string $value
   *   The value.
   * @param int $column
   *   The width of the label column.
   * @param int $value_width
   *   The width available to the value.
   *
   * @return list<string>
   *   The pair's physical lines.
   */
  protected function definitionLines(string $label, string $value, int $column, int $value_width): array {
    $indent = str_repeat(' ', self::DEFINITION_INDENT);
    $gap = str_repeat(' ', self::DEFINITION_GAP);
    $chunks = Strings::wrap($value, $value_width);

    // A pair whose value is empty still shows its label.
    if ($chunks === []) {
      $chunks = [''];
    }

    $lines = [$indent . $this->label(Box::fit($label, $column)) . $gap . $this->value($chunks[0])];

    $continuation = str_repeat(' ', self::DEFINITION_INDENT + $column + self::DEFINITION_GAP);

    foreach (array_slice($chunks, 1) as $chunk) {
      $lines[] = $continuation . $this->value($chunk);
    }

    return $lines;
  }

  /**
   * A card's grid, set off from any title and body above it by a blank line.
   *
   * @param list<string> $headers
   *   The header cells.
   * @param list<list<string>> $rows
   *   The body rows.
   * @param int $width
   *   The width available inside the card's own chrome.
   * @param bool $spaced
   *   Whether a blank line precedes the grid; FALSE when the grid opens the
   *   card and so has nothing above to be set off from.
   *
   * @return list<string>
   *   The grid's lines, empty when there is no grid.
   */
  protected function cardTable(array $headers, array $rows, int $width, bool $spaced): array {
    if ($headers === [] && $rows === []) {
      return [];
    }

    $table = $this->tableLines($headers, $rows, $width);

    if ($table === [] || !$spaced) {
      return $table;
    }

    return array_merge([''], $table);
  }

  /**
   * Render a table at an explicit width cap, styled with the theme's palette.
   *
   * @param list<string> $headers
   *   The header cells.
   * @param list<list<string>> $rows
   *   The body rows.
   * @param int $max_width
   *   The widest the table may be, in columns.
   * @param int $selected
   *   The index of the body row highlighted as selected; -1 highlights none.
   *
   * @return list<string>
   *   The styled table lines.
   */
  protected function tableLines(array $headers, array $rows, int $max_width, int $selected = -1): array {
    // An explicit table always draws its grid, so a None frame falls back to
    // the single-line box, exactly as a bordered note does.
    $style = $this->borderStyle() === Border::None ? Border::Line : $this->borderStyle();

    // The grid measures a header by the text it shows, because the source of a
    // link has a different width.
    $sources = array_map(fn(string $header): string => str_replace("\t", ' ', $this->oneLine($header)), $headers);
    $shown = array_map($this->linkText(...), $sources);
    $column = 0;

    // The grid styles the header cells once each, in column order.
    $style_header = function (string $cell) use ($sources, $shown, &$column): string {
      $index = $column++;
      $text = $shown[$index] ?? '';

      // A clipped header stays plain text: its link could lose the part of the
      // text that names the target.
      if ($text === '' || !str_starts_with($cell, $text)) {
        return $this->heading($cell);
      }

      return $this->heading($sources[$index] . substr($cell, strlen($text)));
    };

    return Table::render(
      $shown,
      $rows,
      $style,
      $this->isUnicode,
      $max_width,
      $style_header,
      fn(string $cell): string => $this->value($cell),
      fn(string $glyphs): string => $this->border($glyphs),
      $selected,
      fn(string $cell): string => $this->highlight($cell),
    );
  }

  /**
   * Wrap a note's content lines in the theme's border box.
   *
   * The box is sized to its widest content line and capped at the frame width;
   * an explicit note border shows even when the frame itself is borderless, so
   * a None frame style falls back to the single-line box.
   *
   * @param list<string> $content
   *   The styled content lines (title and body).
   * @param int $reserved
   *   Columns the caller lays the box out after, kept out of the width cap so
   *   the box's right edge still lands inside the frame.
   *
   * @return list<string>
   *   The boxed lines.
   */
  protected function boxedNote(array $content, int $reserved = 0): array {
    $style = $this->borderStyle();
    if ($style === Border::None) {
      $style = Border::Line;
    }

    $chars = Box::chars($style, $this->isUnicode);

    $inner = 0;
    foreach ($content as $line) {
      $inner = max($inner, Ansi::width($line));
    }

    // boxLine adds a 1-column gutter and a border column each side, so the
    // outer width is the content width plus 4 columns of chrome.
    $outer = min(max(1, $this->width - $reserved), $inner + self::BOX_CHROME);

    $lines = [$this->border(Box::rule($chars['tl'], $chars['tr'], $chars['h'], $outer))];

    foreach ($content as $line) {
      $lines[] = $this->boxLine($line, $chars['v'], $outer);
    }

    $lines[] = $this->border(Box::rule($chars['bl'], $chars['br'], $chars['h'], $outer));

    return $lines;
  }

  /**
   * Wrap a content line in vertical borders with a 1-column gutter each side.
   *
   * @param string $content
   *   The content (may carry ANSI codes and be shorter than the inner width).
   * @param string $vertical
   *   The vertical border glyph.
   * @param int $outer_width
   *   The outer width the line is padded to, including the border columns.
   *
   * @return string
   *   The boxed line, padded to the outer width.
   */
  protected function boxLine(string $content, string $vertical, int $outer_width): string {
    $bar = $this->border($vertical);

    return $bar . ' ' . Box::fit($content, max(1, $outer_width - self::BOX_CHROME)) . ' ' . $bar;
  }

  /**
   * Wrap source text to a width and style each physical line as markup.
   *
   * @param string $text
   *   The source text; its own newlines split it into physical lines first.
   * @param int $width
   *   The width to wrap to.
   *
   * @return list<string>
   *   The styled lines, each fitting the width.
   */
  protected function wrapMarkup(string $text, int $width): array {
    $lines = [];

    foreach ($this->wrapLines($text, $width) as $chunk) {
      if ($chunk === '') {
        $lines[] = '';

        continue;
      }

      foreach ($this->markupBody($chunk) as $rendered) {
        $lines[] = $rendered;
      }
    }

    return $lines;
  }

  /**
   * Split source text into physical lines and word-wrap each to a width.
   *
   * @param string $text
   *   The source text; its own line endings split it first.
   * @param int $width
   *   The width to wrap to.
   *
   * @return list<string>
   *   The wrapped lines, unstyled.
   */
  protected function wrapLines(string $text, int $width): array {
    $lines = [];

    foreach (explode("\n", $this->normalizeLines($text)) as $physical) {
      $wrapped = Strings::wrap($physical, $width);

      // A line with no visible characters wraps to nothing; keeping it blank
      // lets a caller space the content out.
      foreach ($wrapped === [] ? [''] : $wrapped as $line) {
        $lines[] = $line;
      }
    }

    return $lines;
  }

  /**
   * Render passage text as themed physical lines.
   *
   * Links resolve on every terminal; the rest of the markdown subset - bold,
   * emphasis, inline code and bullet lists - is rendered only when the
   * "markdown" option is on, and otherwise left as literal text.
   *
   * @param string $source
   *   The source text; newlines separate physical lines.
   *
   * @return list<string>
   *   The rendered lines.
   */
  protected function markupBody(string $source): array {
    $lines = [];

    foreach (Markup::parse($source, $this->isMarkdown) as $line) {
      $rendered = $line->isBullet ? $this->markupLine($this->markupBullet() . ' ') : '';

      foreach ($line->segments as $segment) {
        $rendered .= $this->markupSegment($segment);
      }

      $lines[] = $rendered;
    }

    return $lines;
  }

  /**
   * Style 1 parsed markup span with its element.
   *
   * @param \DrevOps\PhpTui\Terminal\MarkupSegment $segment
   *   The span.
   *
   * @return string
   *   The styled span.
   */
  protected function markupSegment(MarkupSegment $segment): string {
    return match ($segment->type) {
      MarkupType::Bold => $this->markupStrong($segment->text),
      MarkupType::Emphasis => $this->markupEmphasis($segment->text),
      MarkupType::Code => $this->markupCode($segment->text),
      MarkupType::Link => $this->markupLink($segment->text, $segment->url),
      // The parser has already split every link into its own span, so the
      // element's own link resolution finds nothing left to do here.
      MarkupType::Text => $this->markupLine($segment->text),
    };
  }

  /**
   * Fold a caption or label to a single physical line for the indicators.
   *
   * The spinner and bar redraw in place with carriage returns, so a CR or LF
   * would reposition the cursor or leave a stale row behind; newlines collapse
   * to a space.
   *
   * @param string $text
   *   The text.
   *
   * @return string
   *   The text with its line breaks folded to spaces.
   */
  protected function oneLine(string $text): string {
    return str_replace(["\r\n", "\r", "\n"], ' ', $text);
  }

  /**
   * Normalize a value's line endings to newlines.
   *
   * A carriage return would send the terminal cursor back to the start of the
   * row and overprint what is already there, and it counts toward the visible
   * width that right-aligns a badge. Folding CRLF and CR endings - what an
   * external editor's save can carry in - to the newline the row layout splits
   * on keeps both correct.
   *
   * @param string $value
   *   The value.
   *
   * @return string
   *   The value with every line ending as a newline.
   */
  protected function normalizeLines(string $value): string {
    return str_replace(["\r\n", "\r"], "\n", $value);
  }

}
