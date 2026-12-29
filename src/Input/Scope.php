<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Input;

use DrevOps\PhpTui\Block\FieldType;

/**
 * The binding context a key resolves in: base, navigation, or one field type.
 *
 * Bindings are layered. The base scope holds the defaults shared by every
 * field; navigation and per-field-type scopes override the base for the few
 * keys that mean something different there (Enter inserts a newline in a
 * textarea, Space toggles an option in a checkbox list, and so on). A scope is
 * a value, not an enum, so it can wrap a {@see FieldType} without duplicating
 * that enum's cases. A choice or file-picker type carries the same bindings
 * single or multiple, except where collecting several values adds a key (Space
 * toggles, Left/Right select none/all), so the scope also carries a `multiple`
 * flag to keep those 2 binding sets apart.
 *
 * @package DrevOps\PhpTui\Input
 */
final readonly class Scope {

  /**
   * The field types whose fields consume printable characters as input.
   *
   * In these scopes a letter or digit is the value the user is typing, so a
   * binding may not claim a printable character for an action - that would make
   * the character un-typeable. Enforced by {@see isConsumingText()}. A single
   * select is absent: it navigates by cursor and does not filter, so it takes
   * typed characters only in its multiple variant (handled in
   * {@see isConsumingText()}).
   */
  protected const array TEXT_ENTRY = [
    FieldType::Text,
    FieldType::Template,
    FieldType::Number,
    FieldType::Password,
    FieldType::Textarea,
    FieldType::Search,
    FieldType::Suggest,
    FieldType::Toggle,
    FieldType::Rating,
    FieldType::FilePicker,
  ];

  /**
   * The token for the base scope, kept distinct from any field-scope token.
   */
  protected const string BASE_TOKEN = '@base';

  /**
   * The token for the navigation scope, distinct from any field-scope token.
   */
  protected const string NAVIGATION_TOKEN = '@navigation';

  /**
   * The prefix for a field-scope token, distinct from the constants above.
   *
   * Uses the field type's case name rather than its serialized value, keeping
   * the token an internal identity separate from any rendering boundary.
   */
  protected const string FIELD_PREFIX = 'field:';

  /**
   * The suffix marking the multiple variant of a field scope.
   */
  protected const string MULTIPLE_SUFFIX = '#multiple';

  /**
   * Construct a scope.
   *
   * @param \DrevOps\PhpTui\Block\FieldType|null $fieldType
   *   The field type this scope targets, or NULL for the base and navigation
   *   scopes.
   * @param bool $isNavigation
   *   Whether this is the navigation scope.
   * @param bool $isMultiple
   *   Whether this is the multiple-collecting variant of the field scope.
   */
  protected function __construct(
    public ?FieldType $fieldType = NULL,
    public bool $isNavigation = FALSE,
    public bool $isMultiple = FALSE,
  ) {
  }

  /**
   * The base scope holding the defaults shared by every field.
   *
   * @return self
   *   The base scope.
   */
  public static function base(): self {
    return new self();
  }

  /**
   * The panel-navigation scope.
   *
   * @return self
   *   The navigation scope.
   */
  public static function navigation(): self {
    return new self(isNavigation: TRUE);
  }

  /**
   * The scope for a single field type.
   *
   * @param \DrevOps\PhpTui\Block\FieldType $type
   *   The field type.
   * @param bool $multiple
   *   Whether the multiple-collecting variant of the type is targeted.
   *
   * @return self
   *   The field-type scope.
   */
  public static function field(FieldType $type, bool $multiple = FALSE): self {
    return new self($type, isMultiple: $multiple);
  }

  /**
   * A stable token identifying this scope, usable as an array key.
   *
   * @return string
   *   The token.
   */
  public function token(): string {
    if ($this->isNavigation) {
      return self::NAVIGATION_TOKEN;
    }

    if (!$this->fieldType instanceof FieldType) {
      return self::BASE_TOKEN;
    }

    return self::FIELD_PREFIX . $this->fieldType->name . ($this->isMultiple ? self::MULTIPLE_SUFFIX : '');
  }

  /**
   * Whether this scope's field consumes printable characters as typed input.
   *
   * @return bool
   *   TRUE when a printable character is reserved for typing and may not be
   *   bound to an action.
   */
  public function isConsumingText(): bool {
    if (!$this->fieldType instanceof FieldType) {
      return FALSE;
    }

    if (in_array($this->fieldType, self::TEXT_ENTRY, TRUE)) {
      return TRUE;
    }

    // A single select navigates by cursor; only its multiple variant filters
    // by typed text, so only that variant reserves printable characters.
    return $this->isMultiple && $this->fieldType === FieldType::Select;
  }

  /**
   * Whether typed characters go into text rather than pick an answer.
   *
   * A toggle and a rating reserve printable characters too, and there each
   * character picks a state or a point.
   *
   * @return bool
   *   TRUE when what is typed is held as text.
   */
  public function isHoldingText(): bool {
    return $this->isConsumingText() && !in_array($this->fieldType, [FieldType::Toggle, FieldType::Rating], TRUE);
  }

  /**
   * Whether this scope's typed characters only narrow a list of options.
   *
   * The multiple select filters its options by typed text, but the answer is
   * the options checked rather than the text. A printable binding there only
   * removes that character from the filter, so {@see KeyMap} accepts one.
   *
   * @return bool
   *   TRUE when typed text filters the list rather than forming the answer.
   */
  public function isFiltering(): bool {
    return $this->isMultiple && $this->fieldType === FieldType::Select;
  }

  /**
   * A human-readable label for this scope, used in error messages.
   *
   * @return string
   *   The label.
   */
  public function labelText(): string {
    if ($this->isNavigation) {
      return 'navigation';
    }

    return $this->fieldType instanceof FieldType ? $this->fieldType->value : 'base';
  }

}
