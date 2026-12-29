<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Field;

use DrevOps\PhpTui\Block\FieldType;
use DrevOps\PhpTui\Block\NumberBounds;
use DrevOps\PhpTui\Field\Capability\PlaceholderCapableInterface;
use DrevOps\PhpTui\Field\Capability\PlaceholderCapableTrait;
use DrevOps\PhpTui\Field\Capability\StepCapableInterface;
use DrevOps\PhpTui\Field\Capability\TextEditCapableInterface;
use DrevOps\PhpTui\Field\Capability\TextEditCapableTrait;
use DrevOps\PhpTui\Input\Action;
use DrevOps\PhpTui\Input\Hint;
use DrevOps\PhpTui\Input\Key;
use DrevOps\PhpTui\Input\Scope;
use DrevOps\PhpTui\Theme\ThemeInterface;
use DrevOps\PhpTui\Utils\Strings;

/**
 * Integer input: digits with an optional leading minus, accepted as an int.
 *
 * With bounds supplied, Up/Down adjust the value by the step clamped to the
 * range; without bounds the field is a plain integer text entry with the arrow
 * keys inert. The bounds step the value here and never refuse one: the answer
 * is validated where it is held.
 *
 * @package DrevOps\PhpTui\Field
 */
class Number extends AbstractField implements TextEditCapableInterface, StepCapableInterface, PlaceholderCapableInterface {

  use TextEditCapableTrait {
    insert as protected insertText;
  }
  use PlaceholderCapableTrait;

  /**
   * Construct a number field.
   *
   * @param string $default
   *   The initial value (and live input buffer).
   * @param \DrevOps\PhpTui\Block\NumberBounds|null $bounds
   *   Optional bounds and step; NULL for a plain integer entry.
   */
  public function __construct(string $default = '', protected ?NumberBounds $bounds = NULL) {
    $this->initTextBuffer($default);
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function keyScope(): Scope {
    return Scope::field(FieldType::Number);
  }

  /**
   * {@inheritdoc}
   */
  public function handle(Key $key): void {
    $keys = $this->bindings();

    if ($this->bounds instanceof NumberBounds) {
      if ($keys->matches($key, Action::Increment)) {
        $this->stepBy(1);

        return;
      }

      if ($keys->matches($key, Action::Decrement)) {
        $this->stepBy(-1);

        return;
      }
    }

    if ($this->handleCancel($key)) {
      return;
    }

    if ($this->handleAccept($key)) {
      return;
    }

    if ($key->isPasted) {
      $this->paste((string) $key->char);

      return;
    }

    $this->handleTextEditKey($key);
  }

  /**
   * Insert the digits of pasted text, and the minus it opens with.
   *
   * @param string $text
   *   The text.
   */
  protected function paste(string $text): void {
    $text = (string) preg_replace('/[^0-9\-]+/', '', $text);

    if (str_starts_with($text, '-')) {
      $this->insert('-');
    }

    $this->insert(str_replace('-', '', $text));
  }

  /**
   * {@inheritdoc}
   *
   * Only digits after any minus, or a leading minus not yet present, enter the
   * buffer.
   */
  public function insert(string $text): void {
    if ($text === '-') {
      if ($this->cursor !== 0 || str_contains($this->buffer, '-')) {
        return;
      }
    }
    elseif (!ctype_digit($text) || str_contains($this->caretSegments()[1], '-')) {
      return;
    }

    $this->insertText($text);
  }

  /**
   * {@inheritdoc}
   */
  protected function liveValue(): mixed {
    return (int) $this->buffer;
  }

  /**
   * {@inheritdoc}
   *
   * Each position is 1 bounds step, clamped to the range; without bounds the
   * value has no step to move by, so the call is inert.
   */
  public function stepBy(int $delta): void {
    if (!$this->bounds instanceof NumberBounds || $delta === 0) {
      return;
    }

    $this->buffer = (string) $this->bounds->step((int) $this->buffer, $delta);
    $this->cursor = Strings::length($this->buffer);
    $this->error = NULL;
  }

  /**
   * {@inheritdoc}
   */
  protected function renderBody(ThemeInterface $theme): string {
    return $this->renderInputLine($theme, $this->placeholderText($this->buffer));
  }

  /**
   * {@inheritdoc}
   *
   * Nothing else signals that the step keys adjust the value, so their hint
   * leads when bounds are set.
   */
  #[\Override]
  public function hints(): array {
    if (!$this->bounds instanceof NumberBounds) {
      return parent::hints();
    }

    return [new Hint('adjust', Action::Increment, Action::Decrement), ...parent::hints()];
  }

}
