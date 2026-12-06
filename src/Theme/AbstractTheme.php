<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Theme;

use DrevOps\PhpTui\Block\Element\ActionsElementsInterface;
use DrevOps\PhpTui\Block\Element\BoardElementsInterface;
use DrevOps\PhpTui\Block\Element\BorderElementsInterface;
use DrevOps\PhpTui\Block\Element\BreadcrumbElementsInterface;
use DrevOps\PhpTui\Block\Element\ChromeElementsInterface;
use DrevOps\PhpTui\Block\Element\FieldElementsInterface;
use DrevOps\PhpTui\Block\Element\LegendElementsInterface;
use DrevOps\PhpTui\Block\Element\MarkupElementsInterface;
use DrevOps\PhpTui\Block\Element\PanelElementsInterface;
use DrevOps\PhpTui\Block\Element\ProgressElementsInterface;
use DrevOps\PhpTui\Block\Guide;
use DrevOps\PhpTui\Input\KeyName;
use DrevOps\PhpTui\Translation\Translator;

/**
 * The floor a theme starts from: every element, drawn with no capability.
 *
 * It declares no support capability, so it applies no colour and draws no
 * glyph outside ASCII. It returns the strings it was given and ASCII
 * stand-ins, so a form renders in a terminal that supports nothing.
 *
 * A theme adds what its terminal supports on top of this floor.
 *
 * A theme extends this and overrides the elements it styles, declaring
 * {@see \DrevOps\PhpTui\Theme\Capability\ColorSchemeCapableInterface} or
 * {@see \DrevOps\PhpTui\Theme\Capability\UnicodeCapableInterface} for the
 * facilities those elements need.
 *
 * @package DrevOps\PhpTui\Theme
 */
abstract class AbstractTheme implements ThemeInterface, ActionsElementsInterface, BoardElementsInterface, BorderElementsInterface, BreadcrumbElementsInterface, ChromeElementsInterface, FieldElementsInterface, LegendElementsInterface, MarkupElementsInterface, PanelElementsInterface, ProgressElementsInterface {

  /**
   * The spinner animation frames that need no glyph outside ASCII.
   */
  protected const array SPINNER_FRAMES_ASCII = ['|', '/', '-', '\\'];

  /**
   * Construct a theme.
   *
   * A theme cannot derive the frame width or the consumer's display options, so
   * both are passed in. This class measures no terminal; a theme that knows its
   * own frame uses that width instead.
   *
   * This class reads no option. A theme that declares an option reads it from
   * $options.
   *
   * @param int $width
   *   The columns available for the content it lays out.
   * @param \DrevOps\PhpTui\Theme\ThemeOptions $options
   *   Display options, as a consumer stated them.
   */
  public function __construct(protected int $width = 0, protected ThemeOptions $options = new ThemeOptions()) {
  }

  /**
   * {@inheritdoc}
   */
  public function contentWidth(): int {
    return $this->width;
  }

  /**
   * {@inheritdoc}
   */
  public function keyGlyph(KeyName|string $key): string {
    // The floor returns the key's name. An arrow glyph is outside ASCII, and a
    // shorthand is vocabulary left to a theme with more capability.
    return $key instanceof KeyName ? $key->name : $key;
  }

  /**
   * {@inheritdoc}
   */
  public function chromeBorder(string $text): string {
    return $text;
  }

  /**
   * {@inheritdoc}
   */
  public function chromeOverflowMarker(bool $above): string {
    return $this->overflowMarker($above);
  }

  /**
   * {@inheritdoc}
   *
   * 1 column, the minimum that separates 2 windows. The floor draws no
   * decoration, but 2 windows with no gap between them read as 1.
   */
  public function chromeGutter(): int {
    return 1;
  }

  /**
   * {@inheritdoc}
   */
  public function chromeIndent(int $depth): string {
    return '';
  }

  /**
   * {@inheritdoc}
   */
  public function breadcrumbLabel(string $text): string {
    return $text;
  }

  /**
   * {@inheritdoc}
   */
  public function breadcrumbSeparator(): string {
    return '>';
  }

  /**
   * {@inheritdoc}
   */
  public function legendKey(string $text): string {
    return $text;
  }

  /**
   * {@inheritdoc}
   */
  public function legendDescription(string $text): string {
    return $text;
  }

  /**
   * {@inheritdoc}
   */
  public function legendSeparator(): string {
    return '*';
  }

  /**
   * {@inheritdoc}
   */
  public function fieldSelector(bool $selected): string {
    return $selected ? '>' : ' ';
  }

  /**
   * {@inheritdoc}
   */
  public function fieldLabel(string $text): string {
    return $text;
  }

  /**
   * {@inheritdoc}
   */
  public function fieldHelpMarker(): string {
    return '[?]';
  }

  /**
   * {@inheritdoc}
   */
  public function fieldValue(string $text): string {
    return $text;
  }

  /**
   * {@inheritdoc}
   */
  public function fieldValueSeparator(): string {
    return ', ';
  }

  /**
   * {@inheritdoc}
   */
  public function fieldMask(): string {
    return '*';
  }

  /**
   * {@inheritdoc}
   */
  public function fieldBadge(string $text): string {
    return $text;
  }

  /**
   * {@inheritdoc}
   */
  public function fieldDescription(string $text): string {
    return $text;
  }

  /**
   * {@inheritdoc}
   */
  public function fieldOption(string $text, bool $chosen, bool $focused = FALSE): string {
    return $text;
  }

  /**
   * {@inheritdoc}
   */
  public function fieldOptionMatch(string $text): string {
    return $text;
  }

  /**
   * {@inheritdoc}
   */
  public function fieldOptionSelector(bool $selected): string {
    return $selected ? '>' : ' ';
  }

  /**
   * {@inheritdoc}
   */
  public function fieldOptionMarker(bool $chosen, bool $exclusive = FALSE): string {
    if ($exclusive) {
      return $chosen ? '(*)' : '( )';
    }

    return $chosen ? '[x]' : '[ ]';
  }

  /**
   * {@inheritdoc}
   */
  public function fieldOptionNote(string $text): string {
    return $text;
  }

  /**
   * {@inheritdoc}
   */
  public function fieldOptionDescription(string $text): string {
    return $text;
  }

  /**
   * {@inheritdoc}
   */
  public function fieldOptionSeparator(): string {
    return str_repeat('-', max(1, $this->contentWidth()));
  }

  /**
   * {@inheritdoc}
   */
  public function fieldOverflowMarker(bool $above): string {
    return $this->overflowMarker($above);
  }

  /**
   * {@inheritdoc}
   */
  public function fieldConstraint(string $text): string {
    // The floor has no colour or italic to distinguish this line, so the line
    // opens with a mark. No display mode strips a character.
    return '> ' . $text;
  }

  /**
   * {@inheritdoc}
   */
  public function fieldError(string $text): string {
    return $text;
  }

  /**
   * {@inheritdoc}
   */
  public function fieldCaret(): string {
    return '|';
  }

  /**
   * {@inheritdoc}
   */
  public function fieldDraft(string $text): string {
    return $text;
  }

  /**
   * {@inheritdoc}
   */
  public function fieldGhost(string $text): string {
    // Ghost text reads as typed text unless styling distinguishes it, and the
    // floor has no styling.
    return '';
  }

  /**
   * {@inheritdoc}
   */
  public function fieldInput(string $before, string $after, string $ghost = ''): string {
    return $this->fieldDraft($before) . $this->fieldCaret() . $this->fieldDraft($after) . $this->fieldGhost($ghost);
  }

  /**
   * {@inheritdoc}
   */
  public function fieldScale(int $current, int $min, int $max, string $caption): string {
    // Clamp onto the scale, so a point outside it does not produce a run of
    // negative length.
    $points = max(1, $max - $min + 1);
    $filled = max(1, min($points, $current - $min + 1));

    $line = str_repeat('*', $filled) . str_repeat('-', $points - $filled) . ' ' . $current . '/' . $max;

    return $caption === '' ? $line : $line . ' ' . $caption;
  }

  /**
   * {@inheritdoc}
   */
  public function fieldLoading(): string {
    // The word alone: the trailing ellipsis is a mark a theme adds, so the
    // floor leaves it out.
    return Translator::t('Loading');
  }

  /**
   * {@inheritdoc}
   */
  public function fieldState(string $text): string {
    return $text;
  }

  /**
   * {@inheritdoc}
   */
  public function fieldCaption(string $text): string {
    return $text;
  }

  /**
   * {@inheritdoc}
   */
  public function panelSelector(bool $selected): string {
    return $selected ? '>' : ' ';
  }

  /**
   * {@inheritdoc}
   */
  public function panelTitle(string $text): string {
    return $text;
  }

  /**
   * {@inheritdoc}
   */
  public function panelDescend(): string {
    return '>';
  }

  /**
   * {@inheritdoc}
   */
  public function panelDescription(string $text): string {
    return $text;
  }

  /**
   * {@inheritdoc}
   */
  public function panelSummary(string $text): string {
    return $text;
  }

  /**
   * {@inheritdoc}
   */
  public function panelSummarySeparator(): string {
    return '-';
  }

  /**
   * {@inheritdoc}
   */
  public function markupTitle(string $text): string {
    return $text;
  }

  /**
   * {@inheritdoc}
   */
  public function markupLine(string $text): string {
    return $text;
  }

  /**
   * {@inheritdoc}
   */
  public function markupStrong(string $text): string {
    return $text;
  }

  /**
   * {@inheritdoc}
   */
  public function markupEmphasis(string $text): string {
    return $text;
  }

  /**
   * {@inheritdoc}
   */
  public function markupCode(string $text): string {
    return $text;
  }

  /**
   * {@inheritdoc}
   */
  public function markupLink(string $text, string $url): string {
    // The floor cannot make the target followable, but the target is still an
    // address, so the URL is written beside the label and not dropped.
    return $text . ' (' . $url . ')';
  }

  /**
   * {@inheritdoc}
   */
  public function markupBullet(): string {
    return '-';
  }

  /**
   * {@inheritdoc}
   */
  public function actionSelector(bool $selected): string {
    return $selected ? '>' : ' ';
  }

  /**
   * {@inheritdoc}
   */
  public function actionButton(string $label): string {
    return '[ ' . $label . ' ]';
  }

  /**
   * {@inheritdoc}
   */
  public function actionSelected(string $label): string {
    // The same frame as every other button: focus is shown by colour, and the
    // floor has none.
    return $this->actionButton($label);
  }

  /**
   * {@inheritdoc}
   */
  public function actionSeparator(): string {
    return '  ';
  }

  /**
   * {@inheritdoc}
   */
  public function actionRefusal(string $reason): string {
    return $reason;
  }

  /**
   * {@inheritdoc}
   */
  public function borderTopLeft(Border $style): string {
    return '+';
  }

  /**
   * {@inheritdoc}
   */
  public function borderTopRight(Border $style): string {
    return '+';
  }

  /**
   * {@inheritdoc}
   */
  public function borderBottomLeft(Border $style): string {
    return '+';
  }

  /**
   * {@inheritdoc}
   */
  public function borderBottomRight(Border $style): string {
    return '+';
  }

  /**
   * {@inheritdoc}
   */
  public function borderLeftJunction(Border $style): string {
    return '+';
  }

  /**
   * {@inheritdoc}
   */
  public function borderRightJunction(Border $style): string {
    return '+';
  }

  /**
   * {@inheritdoc}
   */
  public function borderHorizontal(Border $style): string {
    return match ($style) {
      Border::Double => '=',
      Border::None, Border::Line, Border::Rounded => '-',
    };
  }

  /**
   * {@inheritdoc}
   */
  public function borderVertical(Border $style): string {
    return '|';
  }

  /**
   * {@inheritdoc}
   */
  public function borderPaint(string $text): string {
    return $text;
  }

  /**
   * {@inheritdoc}
   */
  public function progressSelector(bool $selected): string {
    return $selected ? '>' : ' ';
  }

  /**
   * {@inheritdoc}
   */
  public function progressCaption(string $text): string {
    return $text;
  }

  /**
   * {@inheritdoc}
   */
  public function progressSpinner(int $frame): string {
    return self::SPINNER_FRAMES_ASCII[abs($frame) % count(self::SPINNER_FRAMES_ASCII)];
  }

  /**
   * {@inheritdoc}
   */
  public function progressTrack(int $filled, int $width): string {
    $filled = max(0, min($width, $filled));

    return '[' . str_repeat('#', $filled) . str_repeat('-', $width - $filled) . ']';
  }

  /**
   * {@inheritdoc}
   */
  public function progressCount(int $current, int $total): string {
    return $current . '/' . $total;
  }

  /**
   * {@inheritdoc}
   */
  public function boardText(string $text, ?Tone $tone = NULL, bool $strong = FALSE): string {
    return $text;
  }

  /**
   * {@inheritdoc}
   */
  public function boardMark(string $glyph, string $ascii, ?Tone $tone = NULL): string {
    return $ascii;
  }

  /**
   * {@inheritdoc}
   */
  public function boardSpinner(int $frame): string {
    return $this->progressSpinner($frame);
  }

  /**
   * {@inheritdoc}
   */
  public function boardDivider(): string {
    return '|';
  }

  /**
   * {@inheritdoc}
   */
  public function boardSelector(bool $selected): string {
    return $selected ? '>' : ' ';
  }

  /**
   * {@inheritdoc}
   */
  public function boardRule(): string {
    return str_repeat('-', max(1, $this->contentWidth()));
  }

  /**
   * {@inheritdoc}
   */
  public function boardEllipsis(): string {
    return '...';
  }

  /**
   * {@inheritdoc}
   */
  public function boardGuide(Guide $guide): string {
    return match ($guide) {
      Guide::Branch => '|-',
      Guide::Last => '`-',
      Guide::Through => '|',
    };
  }

  /**
   * Draw the mark that says content continues above or below.
   *
   * Both overflow elements draw this mark, and each can still be overridden on
   * its own.
   *
   * @param bool $above
   *   TRUE for content above, FALSE for content below.
   *
   * @return string
   *   The marker.
   */
  protected function overflowMarker(bool $above): string {
    return $above ? '^' : 'v';
  }

}
