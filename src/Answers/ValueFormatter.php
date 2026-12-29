<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Answers;

use DrevOps\PhpTui\Translation\Translator;

/**
 * Renders an answer value readably.
 *
 * A boolean reads as a translated yes/no, and any other scalar casts to its
 * string. A list casts each item to its string and joins them with commas.
 * Anything else renders empty, and so does a list item that is not a scalar.
 *
 * The fixed-length mask conceals both a secret's value and its length, whatever
 * glyph the surface masks with.
 *
 * @package DrevOps\PhpTui\Answers
 */
final class ValueFormatter {

  /**
   * The fixed mask length for secret values, concealing their real length.
   */
  public const int MASK_LENGTH = 8;

  /**
   * Render a value readably.
   *
   * @param mixed $value
   *   The value.
   *
   * @return string
   *   The rendered value.
   */
  public static function format(mixed $value): string {
    if (is_bool($value)) {
      return $value ? Translator::t('yes') : Translator::t('no');
    }

    if (is_array($value)) {
      return implode(', ', array_map(static fn(mixed $item): string => is_scalar($item) ? (string) $item : '', $value));
    }

    return is_scalar($value) ? (string) $value : '';
  }

  /**
   * A fixed-length mask concealing a secret value.
   *
   * @param string $glyph
   *   The masking glyph (e.g. "*" or the theme's mask symbol).
   *
   * @return string
   *   The mask.
   */
  public static function mask(string $glyph): string {
    return str_repeat($glyph, self::MASK_LENGTH);
  }

}
