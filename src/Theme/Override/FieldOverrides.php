<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Theme\Override;

/**
 * The field's elements, as a consumer patches them.
 *
 * The group implies the block's prefix, so `selector()` patches the field's
 * selector only. The option's selector has its own call, because the 2 marks
 * differ.
 *
 * @package DrevOps\PhpTui\Theme\Override
 */
final class FieldOverrides {

  /**
   * Construct a group over the patch it writes into.
   *
   * @param \DrevOps\PhpTui\Theme\Override\Overrides $overrides
   *   The patch being collected.
   */
  public function __construct(
    protected Overrides $overrides,
  ) {
  }

  /**
   * Draw the mark for the focused field with this glyph.
   *
   * @param string $glyph
   *   The glyph.
   * @param string $ascii
   *   Its ASCII stand-in.
   *
   * @return $this
   *   The group.
   */
  public function selector(string $glyph, string $ascii): static {
    $this->overrides->setGlyph(ThemeElement::FieldSelector, $glyph, $ascii);

    return $this;
  }

  /**
   * Draw the mark for a field that has help with this glyph.
   *
   * @param string $glyph
   *   The glyph.
   * @param string $ascii
   *   Its ASCII stand-in.
   *
   * @return $this
   *   The group.
   */
  public function helpMarker(string $glyph, string $ascii): static {
    $this->overrides->setGlyph(ThemeElement::FieldHelpMarker, $glyph, $ascii);

    return $this;
  }

  /**
   * Place this text between the parts of an answer that has more than 1.
   *
   * Takes 1 argument, not 2: the separator is text the reader parses, not a
   * glyph a terminal may fail to draw.
   *
   * @param string $text
   *   The separator.
   *
   * @return $this
   *   The group.
   */
  public function valueSeparator(string $text): static {
    $this->overrides->setText(ThemeElement::FieldValueSeparator, $text);

    return $this;
  }

  /**
   * Draw the mark for the focused option with this glyph.
   *
   * @param string $glyph
   *   The glyph.
   * @param string $ascii
   *   Its ASCII stand-in.
   *
   * @return $this
   *   The group.
   */
  public function optionSelector(string $glyph, string $ascii): static {
    $this->overrides->setGlyph(ThemeElement::FieldOptionSelector, $glyph, $ascii);

    return $this;
  }

  /**
   * Draw the mark for a picked option with this glyph.
   *
   * Applies to a picked option only. An unpicked option keeps the mark the
   * theme draws for it.
   *
   * @param string $glyph
   *   The glyph.
   * @param string $ascii
   *   Its ASCII stand-in.
   *
   * @return $this
   *   The group.
   */
  public function optionMarker(string $glyph, string $ascii): static {
    $this->overrides->setGlyph(ThemeElement::FieldOptionMarker, $glyph, $ascii);

    return $this;
  }

  /**
   * Draw the mark at the next keystroke's position with this glyph.
   *
   * @param string $glyph
   *   The glyph.
   * @param string $ascii
   *   Its ASCII stand-in.
   *
   * @return $this
   *   The group.
   */
  public function caret(string $glyph, string $ascii): static {
    $this->overrides->setGlyph(ThemeElement::FieldCaret, $glyph, $ascii);

    return $this;
  }

}
