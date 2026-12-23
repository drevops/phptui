<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Field;

use DrevOps\PhpTui\Block\FieldType;
use DrevOps\PhpTui\Block\Option;
use DrevOps\PhpTui\Field\Capability\CompletionCapableInterface;
use DrevOps\PhpTui\Field\Capability\CompletionCapableTrait;
use DrevOps\PhpTui\Field\Capability\PagingCapableInterface;
use DrevOps\PhpTui\Field\Capability\PagingCapableTrait;
use DrevOps\PhpTui\Field\Capability\PlaceholderCapableInterface;
use DrevOps\PhpTui\Field\Capability\PlaceholderCapableTrait;
use DrevOps\PhpTui\Field\Capability\QueryOptionsCapableInterface;
use DrevOps\PhpTui\Field\Capability\QueryOptionsCapableTrait;
use DrevOps\PhpTui\Field\Capability\SearchCapableInterface;
use DrevOps\PhpTui\Field\Capability\TextEditCapableInterface;
use DrevOps\PhpTui\Input\Action;
use DrevOps\PhpTui\Input\Hint;
use DrevOps\PhpTui\Input\Key;
use DrevOps\PhpTui\Input\Scope;
use DrevOps\PhpTui\Terminal\Ansi;
use DrevOps\PhpTui\Theme\ThemeInterface;
use DrevOps\PhpTui\Utils\Strings;

/**
 * An autocomplete text input over a set of candidate values.
 *
 * A declared set is ranked locally against the buffer.
 *
 * A query source replaces the values as its queries settle. Those values
 * already answer the buffer, so they are shown in the order given.
 *
 * @package DrevOps\PhpTui\Field
 */
class Suggest extends AbstractField implements
  SearchCapableInterface,
  TextEditCapableInterface,
  QueryOptionsCapableInterface,
  PagingCapableInterface,
  PlaceholderCapableInterface,
  CompletionCapableInterface {

  use PagingCapableTrait;
  use QueryOptionsCapableTrait;
  use PlaceholderCapableTrait;
  use CompletionCapableTrait;

  /**
   * The highlighted suggestion index, or -1 for none.
   */
  protected int $cursor = -1;

  /**
   * The live input buffer.
   */
  protected string $buffer = '';

  /**
   * The buffer the memoized ranking was computed for, or NULL for none yet.
   */
  protected ?string $rankedFor = NULL;

  /**
   * The memoized ranking for {@see $rankedFor}.
   *
   * @var list<string>
   */
  protected array $ranked = [];

  /**
   * Construct a suggest field.
   *
   * @param list<string> $values
   *   The suggestion values.
   * @param string $default
   *   The initial input.
   * @param int|null $page_size
   *   The number of suggestions shown at once before the list pages; NULL uses
   *   the default.
   * @param array<string,string> $descriptions
   *   The description shown for a highlighted suggestion, keyed by value; a
   *   value with no entry shows none.
   * @param bool $isGhost
   *   Whether the leading prefix match is previewed as inline ghost-text after
   *   the caret; FALSE leaves the ranked list as the only completion.
   */
  public function __construct(protected array $values, string $default = '', ?int $page_size = NULL, protected array $descriptions = [], protected bool $isGhost = FALSE) {
    $this->buffer = $default;
    $this->pageSize = $this->resolvePageSize($page_size);
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function keyScope(): Scope {
    return Scope::field(FieldType::Suggest);
  }

  /**
   * {@inheritdoc}
   */
  public function handle(Key $key): void {
    $keys = $this->bindings();

    if ($this->handleCancel($key)) {
      return;
    }

    if ($this->handleAccept($key)) {
      return;
    }

    if ($keys->matches($key, Action::Complete)) {
      $this->applyCompletion();

      return;
    }

    // Right applies the completion like Tab; with nothing to complete, or
    // with ghost-text off, it does nothing.
    if ($keys->matches($key, Action::MoveRight) && $this->bestMatch() !== NULL) {
      $this->applyCompletion();

      return;
    }

    if ($keys->matches($key, Action::MoveDown)) {
      $this->cursor = min(count($this->visible()) - 1, $this->cursor + 1);

      return;
    }

    if ($keys->matches($key, Action::MoveUp)) {
      $this->cursor = max(-1, $this->cursor - 1);

      return;
    }

    if ($keys->matches($key, Action::DeleteBack)) {
      $this->backspace();

      return;
    }

    if ($keys->matches($key, Action::InsertSpace)) {
      $this->insert(' ');

      return;
    }

    if ($key->isChar()) {
      $this->insert($key->char ?? '');
    }
  }

  /**
   * {@inheritdoc}
   */
  public function buffer(): string {
    return $this->buffer;
  }

  /**
   * {@inheritdoc}
   *
   * The buffer is append-only, so the text is appended and the suggestion
   * highlight resets.
   */
  public function insert(string $text): void {
    // Filtered with the text before it, because 1 character can arrive split
    // across 2 reads.
    $this->buffer = Ansi::sanitize($this->buffer . $text);
    $this->resetFilterCursor();
  }

  /**
   * {@inheritdoc}
   */
  public function backspace(): void {
    $this->buffer = Strings::substr($this->buffer, 0, -1);
    $this->resetFilterCursor();
  }

  /**
   * Reset the highlight and paging when the query changes.
   */
  protected function resetFilterCursor(): void {
    $this->cursor = -1;
    $this->offset = 0;
  }

  /**
   * Whether a completion is offered in the field's current state.
   *
   * The buffer is append-only, so the caret is always at its end and never
   * gates the preview. A highlighted suggestion, not the buffer, is the live
   * value, so a completion of the buffer would contradict it.
   *
   * While a query is in flight the candidates are the previous query's and
   * their list has been replaced by the loading indicator; none is previewed.
   *
   * @return bool
   *   TRUE when the ghost-text preview applies.
   */
  protected function isCompletionAvailable(): bool {
    return $this->isGhost && $this->cursor < 0 && !$this->isQueryLoading;
  }

  /**
   * The candidates the buffer is completed against.
   *
   * The candidates are the displayed list, not the declared order. The
   * preview is always the leading prefix match of the list shown beneath it,
   * whether the order came from local ranking or a query source.
   *
   * @return list<string>
   *   The suggestion values in display order.
   */
  protected function completionCandidates(): array {
    return $this->visible();
  }

  /**
   * Apply an accepted completion to the query.
   *
   * The completion is a new query, not a selection: the list re-filters
   * against it, stays open and highlights nothing.
   *
   * @param string $match
   *   The candidate to complete the query to.
   */
  protected function completeBuffer(string $match): void {
    $this->buffer = $match;
    $this->resetFilterCursor();
  }

  /**
   * The suggestions matching the current buffer, ranked by fuzzy relevance.
   *
   * Suggestions from a query source already answer the buffer, so ranking
   * them locally would drop the ones that do not literally match it.
   *
   * Only the locally ranked path is memoized: the values are fixed for the
   * field's life, so the buffer alone determines the ranking. 1 ranking
   * covers the several reads a frame makes - the list, the highlighted
   * description, the live value and the ghost-text preview.
   *
   * A query source replaces the values as queries settle, which a query-keyed
   * memo would not see, so that path reads them directly.
   *
   * @return list<string>
   *   The matching suggestion values, most relevant first.
   */
  protected function visible(): array {
    if ($this->buffer === '' || $this->isQueryDriven) {
      return $this->values;
    }

    if ($this->rankedFor === $this->buffer) {
      return $this->ranked;
    }

    $this->rankedFor = $this->buffer;

    return $this->ranked = $this->matcher()->rankValues($this->values, $this->buffer);
  }

  /**
   * {@inheritdoc}
   */
  public function query(): string {
    return $this->buffer;
  }

  /**
   * {@inheritdoc}
   */
  protected function adoptQueryRows(array $rows): void {
    $this->values = Option::selectableValues($rows);

    $this->descriptions = [];
    foreach ($rows as $row) {
      if ($row->isSelectable()) {
        $this->descriptions[$row->value] = $row->description;
      }
    }

    $this->resetFilterCursor();
  }

  /**
   * {@inheritdoc}
   */
  protected function liveValue(): mixed {
    if ($this->cursor >= 0) {
      $visible = $this->visible();

      return $visible[$this->cursor] ?? $this->buffer;
    }

    return $this->buffer;
  }

  /**
   * {@inheritdoc}
   */
  protected function renderBody(ThemeInterface $theme): string {
    $state = $this->queryStateLine($theme);
    if ($state !== NULL) {
      return $this->queryLine($theme) . "\n" . $state;
    }

    $visible = $this->visible();
    $viewport = $this->pageViewport(count($visible), $this->cursor);

    $rows = [];

    foreach (array_slice($visible, $viewport->offset, $this->pageSize) as $slot => $value) {
      $current = $viewport->offset + $slot === $this->cursor;
      $rows[] = $this->elements($theme)->fieldOptionSelector($current) . ' ' . $this->renderMatchedLabel($theme, $value, $this->matchPositions($value), $current);
    }

    return implode("\n", [$this->queryLine($theme), ...$this->wrapScrolled($theme, $rows, $viewport)]);
  }

  /**
   * The description of the highlighted suggestion, empty when none is active.
   *
   * @return string
   *   The highlighted suggestion's description.
   */
  #[\Override]
  protected function currentDescription(): string {
    if ($this->cursor < 0) {
      return '';
    }

    $visible = $this->visible();

    return $this->descriptions[$visible[$this->cursor] ?? ''] ?? '';
  }

  /**
   * {@inheritdoc}
   *
   * The completion suffix and the placeholder share the single ghost slot
   * after the caret. The completion needs a typed query and the placeholder
   * an empty one, so at most 1 of them is ever set.
   */
  public function queryLine(ThemeInterface $theme): string {
    $completion = $this->ghostSuffix();
    $elements = $this->elements($theme);

    return $elements->fieldDraft($this->buffer) . $elements->fieldCaret() . ($completion === '' ? $this->placeholderGhost($theme, $this->buffer) : $elements->fieldGhost($completion));
  }

  /**
   * {@inheritdoc}
   */
  public function matchPositions(string $label): array {
    return $this->buffer === '' ? [] : $this->matcher()->positions($label, $this->buffer);
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function hints(): array {
    return [new Hint('move', Action::MoveUp, Action::MoveDown), ...parent::hints()];
  }

}
