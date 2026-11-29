<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Theme;

/**
 * The display options a theme is built from.
 *
 * Immutable: every change returns a copy. An option is identified by its enum
 * case, so 2 option enums that share a backing value stay apart.
 *
 * @code
 * $options = ThemeOptions::create()
 *   ->with(ThemeOption::Border, Border::None)
 *   ->with(ThemeOption::Color, FALSE);
 * @endcode
 *
 * @package DrevOps\PhpTui\Theme
 */
final class ThemeOptions {

  /**
   * The stated options and their values, keyed by option identity.
   *
   * @var array<string,array{\DrevOps\PhpTui\Theme\ThemeOptionInterface,mixed}>
   */
  protected array $entries = [];

  /**
   * An empty set of options.
   *
   * @return self
   *   The options.
   */
  public static function create(): self {
    return new self();
  }

  /**
   * A copy with an option set.
   *
   * @param \DrevOps\PhpTui\Theme\ThemeOptionInterface $option
   *   The option.
   * @param mixed $value
   *   The value; the theme validates it against the option.
   *
   * @return self
   *   The copy.
   */
  public function with(ThemeOptionInterface $option, mixed $value): self {
    $copy = clone $this;
    $copy->entries[self::key($option)] = [$option, $value];

    return $copy;
  }

  /**
   * A copy with an option set only when it is not set already.
   *
   * @param \DrevOps\PhpTui\Theme\ThemeOptionInterface $option
   *   The option.
   * @param mixed $value
   *   The value.
   *
   * @return self
   *   The copy.
   */
  public function withDefault(ThemeOptionInterface $option, mixed $value): self {
    return $this->has($option) ? $this : $this->with($option, $value);
  }

  /**
   * A copy holding these options over a base set.
   *
   * @param self $base
   *   The options to fall back to; an option set here wins.
   *
   * @return self
   *   The copy.
   */
  public function over(self $base): self {
    $copy = clone $this;
    $copy->entries += $base->entries;

    return $copy;
  }

  /**
   * Whether an option is set.
   *
   * @param \DrevOps\PhpTui\Theme\ThemeOptionInterface $option
   *   The option.
   *
   * @return bool
   *   TRUE when it is set.
   */
  public function has(ThemeOptionInterface $option): bool {
    return array_key_exists(self::key($option), $this->entries);
  }

  /**
   * The value of an option.
   *
   * @param \DrevOps\PhpTui\Theme\ThemeOptionInterface $option
   *   The option.
   *
   * @return mixed
   *   The value, or NULL when it is not set.
   */
  public function get(ThemeOptionInterface $option): mixed {
    return $this->entries[self::key($option)][1] ?? NULL;
  }

  /**
   * Every option that is set, with its value, in the order it was first set.
   *
   * @return list<array{\DrevOps\PhpTui\Theme\ThemeOptionInterface,mixed}>
   *   The option and value pairs.
   */
  public function entries(): array {
    return array_values($this->entries);
  }

  /**
   * The key an option is stored under.
   *
   * @param \DrevOps\PhpTui\Theme\ThemeOptionInterface $option
   *   The option.
   *
   * @return string
   *   The key.
   */
  protected static function key(ThemeOptionInterface $option): string {
    return $option::class . '::' . $option->name;
  }

}
