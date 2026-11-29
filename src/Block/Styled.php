<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Block;

use DrevOps\PhpTui\Theme\Tone;

/**
 * Text a board draws in a tone, weighted or not.
 *
 * The theme maps the tone to a colour and the weight to bold, so neither
 * shows when the theme draws no colour.
 *
 * @package DrevOps\PhpTui\Block
 */
final readonly class Styled {

  /**
   * Construct styled text.
   *
   * @param string $text
   *   The text.
   * @param \DrevOps\PhpTui\Theme\Tone|null $tone
   *   The tone, or NULL for the theme's plain text colour.
   * @param bool $isStrong
   *   Whether the text is weighted above the text around it.
   */
  public function __construct(
    public string $text,
    public ?Tone $tone = NULL,
    public bool $isStrong = FALSE,
  ) {
  }

  /**
   * Create text weighted above the text around it.
   *
   * @param string $text
   *   The text.
   * @param \DrevOps\PhpTui\Theme\Tone|null $tone
   *   The tone, or NULL for the theme's plain text colour.
   *
   * @return self
   *   The styled text.
   */
  public static function strong(string $text, ?Tone $tone = NULL): self {
    return new self($text, $tone, TRUE);
  }

  /**
   * Create text quieter than the text around it.
   *
   * @param string $text
   *   The text.
   *
   * @return self
   *   The styled text.
   */
  public static function muted(string $text): self {
    return new self($text, Tone::Muted);
  }

}
