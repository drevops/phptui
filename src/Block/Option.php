<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Block;

use DrevOps\PhpTui\Terminal\Ansi;

/**
 * A single row in a select, search or suggest option list.
 *
 * A row is an Option, a Separator or a Heading (see {@see OptionType}). Only
 * an Option row is selectable, and only when it is not disabled; Separator and
 * Heading rows, and disabled Option rows, are visual structure that navigation
 * skips and collection never returns.
 *
 * Every row reaches this constructor, whether a field declares it or a loader,
 * a resolver or a query source returns it. Row text is filtered here only.
 *
 * @package DrevOps\PhpTui\Block
 */
final readonly class Option {

  /**
   * The value collected when the option is selected.
   */
  public string $value;

  /**
   * The displayed label.
   */
  public string $label;

  /**
   * What the option means, shown beside the list and in the machine schema.
   */
  public string $description;

  /**
   * The reason shown beside a disabled option.
   */
  public string $disabledReason;

  /**
   * Construct an option row.
   *
   * @param string $value
   *   The value collected when the option is selected (empty for structural
   *   rows).
   * @param string $label
   *   The displayed label.
   * @param string $description
   *   The option's description. Shown for the highlighted option as a secondary
   *   line beneath the choice list, and carried into the machine schema.
   * @param \DrevOps\PhpTui\Block\OptionType $type
   *   The row kind.
   * @param bool $isDisabled
   *   Whether a selectable Option row is shown but cannot be selected.
   * @param string $disabled_reason
   *   The reason shown beside a disabled option.
   */
  public function __construct(
    string $value,
    string $label,
    string $description = '',
    public OptionType $type = OptionType::Option,
    public bool $isDisabled = FALSE,
    string $disabled_reason = '',
  ) {
    $this->value = Ansi::sanitize($value);
    $this->label = Ansi::sanitize($label);
    $this->description = Ansi::sanitize($description);
    $this->disabledReason = Ansi::sanitize($disabled_reason);
  }

  /**
   * Whether this row can hold the cursor and be selected.
   *
   * @return bool
   *   TRUE for an enabled Option row; FALSE for separators, headings and
   *   disabled options.
   */
  public function isSelectable(): bool {
    return $this->type === OptionType::Option && !$this->isDisabled;
  }

  /**
   * The key the label marks as this option's hotkey.
   *
   * The first bracketed ASCII letter or digit in the label is the hotkey, so
   * "[A]pple" claims "a". Headings and separators claim none.
   *
   * @return string
   *   The lowercased hotkey character, or '' when the row claims none.
   */
  public function hotkey(): string {
    if ($this->type !== OptionType::Option || preg_match('/\[([a-z0-9])\]/i', $this->label, $matches) !== 1) {
      return '';
    }

    return strtolower($matches[1]);
  }

  /**
   * Normalize a value => label map or a list of options into a list of options.
   *
   * The map form (`['standard' => 'Standard']`) is the shorthand for simple
   * selectable options; richer rows (separators, headings, disabled
   * options) are passed as {@see Option} instances. A label defaults to its
   * value when empty.
   *
   * @param array<int|string,\DrevOps\PhpTui\Block\Option|string> $options
   *   Either a value => label map, a list of options, or a mix.
   *
   * @return list<\DrevOps\PhpTui\Block\Option>
   *   The normalized option list.
   */
  public static function list(array $options): array {
    $out = [];

    foreach ($options as $key => $value) {
      if ($value instanceof self) {
        $out[] = $value;

        continue;
      }

      $out[] = new self((string) $key, $value === '' ? (string) $key : (string) $value);
    }

    return $out;
  }

  /**
   * Normalize the return value of an option-returning callable.
   *
   * An option loader and a query source are each declared to return a
   * value => label map, but both are consumer code running mid-session. A
   * mistyped result degrades to no options rather than erroring where there
   * is no good way to report it.
   *
   * @param mixed $result
   *   The callable's return value.
   *
   * @return list<\DrevOps\PhpTui\Block\Option>
   *   The normalized option list; empty when the result was not a map of
   *   strings.
   */
  public static function resolved(mixed $result): array {
    return self::list(array_filter(is_array($result) ? $result : [], is_string(...)));
  }

  /**
   * The hotkeys the rows claim, each with every row that claims it.
   *
   * @param list<\DrevOps\PhpTui\Block\Option> $options
   *   The option rows.
   *
   * @return array<string,list<int>>
   *   The row indices claiming each hotkey, keyed by the hotkey character. A
   *   key with more than 1 index is contested.
   */
  public static function hotkeys(array $options): array {
    $claims = [];

    foreach ($options as $index => $option) {
      $hotkey = $option->hotkey();

      if ($hotkey !== '') {
        $claims[$hotkey][] = $index;
      }
    }

    return $claims;
  }

  /**
   * The values of the selectable rows, in display order.
   *
   * @param list<\DrevOps\PhpTui\Block\Option> $options
   *   The option rows.
   *
   * @return list<string>
   *   The selectable option values (excludes separators, headings and disabled
   *   options).
   */
  public static function selectableValues(array $options): array {
    $out = [];

    foreach ($options as $option) {
      if ($option->isSelectable()) {
        $out[] = $option->value;
      }
    }

    return $out;
  }

}
