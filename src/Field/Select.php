<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Field;

use DrevOps\PhpTui\Block\FieldType;
use DrevOps\PhpTui\Block\Option;
use DrevOps\PhpTui\Block\OptionType;
use DrevOps\PhpTui\Block\SelectionBounds;
use DrevOps\PhpTui\Field\Capability\FilterCapableInterface;
use DrevOps\PhpTui\Field\Capability\FilterCapableTrait;
use DrevOps\PhpTui\Field\Capability\OptionsCapableInterface;
use DrevOps\PhpTui\Field\Capability\OptionsCapableTrait;
use DrevOps\PhpTui\Field\Capability\PagingCapableInterface;
use DrevOps\PhpTui\Field\Capability\PagingCapableTrait;
use DrevOps\PhpTui\Field\Capability\SelectionBoundedCapableInterface;
use DrevOps\PhpTui\Field\Capability\SelectionBoundedCapableTrait;
use DrevOps\PhpTui\Field\Capability\SelectionCapableInterface;
use DrevOps\PhpTui\Field\Capability\SelectionCapableTrait;
use DrevOps\PhpTui\Input\Action;
use DrevOps\PhpTui\Input\Key;
use DrevOps\PhpTui\Theme\ThemeInterface;
use DrevOps\PhpTui\Utils\Strings;

/**
 * A single-choice or multiple-choice list of options.
 *
 * A single-choice radio list, or a multiple-choice checkbox list with
 * type-to-filter and select-all/none.
 *
 * @package DrevOps\PhpTui\Field
 */
class Select extends AbstractField implements OptionsCapableInterface, SelectionCapableInterface, SelectionBoundedCapableInterface, FilterCapableInterface, PagingCapableInterface {

  use OptionsCapableTrait;
  use SelectionCapableTrait {
    handle as handleChoice;
  }
  use SelectionBoundedCapableTrait;
  use FilterCapableTrait;
  use PagingCapableTrait;

  /**
   * The option row each hotkey selects, keyed by the hotkey character.
   *
   * @var array<string,int>
   */
  protected array $hotkeys = [];

  /**
   * Construct a select field.
   *
   * @param array<int|string,\DrevOps\PhpTui\Block\Option|string> $options
   *   Option rows in display order - a list of options or the value => label
   *   shorthand map.
   * @param string|list<string> $default
   *   The initially highlighted value (single) or selected values (multiple).
   * @param bool $multiple
   *   Whether several options are collected as a list.
   * @param int|null $page_size
   *   The number of option rows shown at once before the list pages; NULL uses
   *   the default.
   * @param \DrevOps\PhpTui\Block\SelectionBounds|null $selection_bounds
   *   The minimum/maximum selection counts drawn as the constraint hint, or
   *   NULL for no count limit.
   * @param bool $hotkeys
   *   Whether a bracketed letter in an option label selects that option.
   */
  public function __construct(array $options, string|array $default = '', bool $multiple = FALSE, ?int $page_size = NULL, ?SelectionBounds $selection_bounds = NULL, bool $hotkeys = FALSE) {
    $this->initChoice($options, $default, $multiple);
    $this->pageSize = $this->resolvePageSize($page_size);
    $this->selectionBounds = $selection_bounds;

    if ($hotkeys) {
      $this->initHotkeys();
    }
  }

  /**
   * {@inheritdoc}
   */
  public function handle(Key $key): void {
    if ($this->handleHotkey($key)) {
      return;
    }

    $this->handleChoice($key);
  }

  /**
   * Map each uncontested hotkey to the option row that claims it.
   *
   * The builder rejects contested hotkeys among declared options. Rows from a
   * loader or resolver arrive mid-session, so a contested key is dropped for
   * every row claiming it.
   */
  protected function initHotkeys(): void {
    foreach (Option::hotkeys($this->options) as $hotkey => $indices) {
      if (count($indices) === 1) {
        $this->hotkeys[$hotkey] = $indices[0];
      }
    }
  }

  /**
   * Select the option a hotkey claims.
   *
   * A key bound to an action in this field's scope keeps its action. A single
   * select moves to the option and accepts it; a multiple select toggles it
   * and moves to it when the filter shows it.
   *
   * @param \DrevOps\PhpTui\Input\Key $key
   *   The key to handle.
   *
   * @return bool
   *   TRUE when the key is a hotkey, including one for a disabled option.
   */
  protected function handleHotkey(Key $key): bool {
    // Pasted text only filters the list.
    if (!$key->isChar() || $key->isPasted || $this->bindings()->action($key) instanceof Action) {
      return FALSE;
    }

    $index = $this->hotkeys[strtolower((string) $key->char)] ?? NULL;

    if ($index === NULL) {
      return FALSE;
    }

    $option = $this->options[$index];

    if (!$option->isSelectable()) {
      return TRUE;
    }

    if (!$this->isMultiple) {
      $this->cursor = $index;
      $this->accept($option->value);

      return TRUE;
    }

    $visible = array_search($option, $this->visible(), TRUE);

    if (is_int($visible)) {
      $this->cursor = $visible;
    }

    $this->toggleValue($option->value);

    return TRUE;
  }

  /**
   * The field type this field binds its keys under.
   *
   * @return \DrevOps\PhpTui\Block\FieldType
   *   The select field type.
   */
  protected function choiceType(): FieldType {
    return FieldType::Select;
  }

  /**
   * Filter the options by case-insensitive substring over the labels.
   *
   * @param string $needle
   *   The query.
   *
   * @return list<\DrevOps\PhpTui\Block\Option>
   *   The matching option rows.
   */
  protected function filterOptions(string $needle): array {
    $lower = Strings::lower($needle);

    return array_values(array_filter($this->options, static fn(Option $option): bool => $option->type === OptionType::Option && str_contains(Strings::lower($option->label), $lower)));
  }

  /**
   * The matched-character positions: a plain choice list highlights none.
   *
   * @param string $label
   *   The option label.
   *
   * @return list<int>
   *   The matched indices (always empty).
   */
  protected function matchPositions(string $label): array {
    return [];
  }

  /**
   * {@inheritdoc}
   */
  protected function renderBody(ThemeInterface $theme): string {
    return $this->renderChoiceList($theme);
  }

}
