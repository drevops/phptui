<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Field;

use DrevOps\PhpTui\Block\Field;
use DrevOps\PhpTui\Block\FieldType;
use DrevOps\PhpTui\Block\FilePickerConstraints;
use DrevOps\PhpTui\Block\FilePickerMode;
use DrevOps\PhpTui\Block\SelectionBounds;
use DrevOps\PhpTui\Field\Capability\FilterCapableInterface;
use DrevOps\PhpTui\Field\Capability\PagingCapableInterface;
use DrevOps\PhpTui\Field\Capability\PagingCapableTrait;
use DrevOps\PhpTui\Field\Capability\RevealCapableInterface;
use DrevOps\PhpTui\Field\Capability\SelectionBoundedCapableInterface;
use DrevOps\PhpTui\Field\Capability\SelectionBoundedCapableTrait;
use DrevOps\PhpTui\Input\Action;
use DrevOps\PhpTui\Input\Hint;
use DrevOps\PhpTui\Input\Key;
use DrevOps\PhpTui\Input\Scope;
use DrevOps\PhpTui\Terminal\Ansi;
use DrevOps\PhpTui\Theme\ThemeInterface;
use DrevOps\PhpTui\Translation\Translator;
use DrevOps\PhpTui\Utils\Paths;
use DrevOps\PhpTui\Utils\Strings;

/**
 * A filesystem browser that selects a path, or several in multiple mode.
 *
 * Navigation walks directories from a start directory that also bounds the
 * browse: the browser never ascends above it. Printable characters filter
 * the current directory; Tab reveals or hides dot-entries.
 *
 * The constraints govern which entries may be selected (any, files or
 * directories) and which files pass the extension filter. Directories stay
 * navigable regardless, so files beneath them remain reachable.
 *
 * In multiple mode Space toggles the highlighted selectable entry, and
 * selections accumulate across directories. The value is the chosen path
 * (single) or the list of chosen paths (multiple).
 *
 * The size limit is checked against the final value by the block holding the
 * answer, so an oversized file can still be picked here.
 *
 * @package DrevOps\PhpTui\Field
 */
class FilePicker extends AbstractField implements FilterCapableInterface, RevealCapableInterface, PagingCapableInterface, SelectionBoundedCapableInterface {

  use PagingCapableTrait;
  use SelectionBoundedCapableTrait;

  /**
   * The start directory: the browser opens here and cannot ascend above it.
   */
  protected string $root;

  /**
   * The directory currently being browsed.
   */
  protected string $cwd;

  /**
   * The selected paths as a set (path => TRUE), used in multiple mode.
   *
   * @var array<string,bool>
   */
  protected array $selected = [];

  /**
   * The type, extension and size limits on a valid pick.
   */
  protected FilePickerConstraints $constraints;

  /**
   * The current type-to-filter text applied to the browsed directory.
   */
  protected string $filter = '';

  /**
   * The highlighted index within the visible entries.
   */
  protected int $cursor = 0;

  /**
   * The visible entries as last drawn, or NULL when they must be read again.
   *
   * @var list<string>|null
   */
  protected ?array $listing = NULL;

  /**
   * Construct a file picker field.
   *
   * @param string $start
   *   The start directory; the browser opens here and cannot ascend above it.
   *   Empty falls back to the current working directory.
   * @param string|list<string> $default
   *   The pre-selected path (single) or paths (multiple). A single path opens
   *   the browser at its directory with the entry highlighted; in multiple mode
   *   every path seeds the selection.
   * @param \DrevOps\PhpTui\Block\FilePickerConstraints|null $constraints
   *   The type, extension and size limits on a valid pick; NULL leaves the
   *   picker unconstrained.
   * @param bool $isShowingHidden
   *   Whether dot-entries are shown when the browser opens.
   * @param bool $isMultiple
   *   Whether several paths may be selected (Space toggles, Enter accepts).
   * @param int|null $page_size
   *   The number of entry rows shown at once before the list pages; NULL uses
   *   the default.
   * @param \DrevOps\PhpTui\Block\SelectionBounds|null $selection_bounds
   *   The minimum/maximum selection counts drawn as the constraint hint, or
   *   NULL for no count limit.
   */
  public function __construct(
    string $start = '',
    string|array $default = '',
    ?FilePickerConstraints $constraints = NULL,
    protected bool $isShowingHidden = FALSE,
    protected bool $isMultiple = FALSE,
    ?int $page_size = NULL,
    ?SelectionBounds $selection_bounds = NULL,
  ) {
    $this->constraints = $constraints ?? new FilePickerConstraints();
    $this->root = $this->trimTrailingSlash($start !== '' ? $start : $this->currentDirectory());
    $this->cwd = $this->root;
    $this->pageSize = $this->resolvePageSize($page_size);
    $this->selectionBounds = $selection_bounds;

    $this->seed($default);
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function keyScope(): Scope {
    return Scope::field(FieldType::FilePicker, $this->isMultiple);
  }

  /**
   * {@inheritdoc}
   */
  public function handle(Key $key): void {
    $keys = $this->bindings();

    if ($this->handleCancel($key)) {
      return;
    }

    if ($keys->matches($key, Action::Accept)) {
      $this->handleEnter();

      return;
    }

    if ($keys->matches($key, Action::MoveUp)) {
      $this->moveCursor(-1);

      return;
    }

    if ($keys->matches($key, Action::MoveDown)) {
      $this->moveCursor(1);

      return;
    }

    if ($keys->matches($key, Action::MoveRight)) {
      $this->descend();

      return;
    }

    if ($keys->matches($key, Action::MoveLeft)) {
      $this->ascend();

      return;
    }

    if ($keys->matches($key, Action::Reveal)) {
      $this->toggleReveal();

      return;
    }

    if ($keys->matches($key, Action::Toggle)) {
      $this->toggleSelection();

      return;
    }

    if ($keys->matches($key, Action::DeleteBack)) {
      $this->handleBackspace();

      return;
    }

    if ($key->isChar()) {
      // Filtered with the text before it, because 1 character can arrive split
      // across 2 reads.
      $this->filter = Ansi::sanitize($this->filter . $key->char);
      $this->listing = NULL;
      $this->resetFilterCursor();
    }
  }

  /**
   * {@inheritdoc}
   */
  public function filter(): string {
    return $this->filter;
  }

  /**
   * {@inheritdoc}
   */
  public function resetFilterCursor(): void {
    $this->cursor = 0;
    $this->offset = 0;
  }

  /**
   * {@inheritdoc}
   */
  protected function liveValue(): mixed {
    if ($this->isMultiple) {
      return array_keys($this->selected);
    }

    $name = $this->currentName();

    return $name === '' ? '' : $this->join($name);
  }

  /**
   * {@inheritdoc}
   */
  protected function renderBody(ThemeInterface $theme): string {
    $elements = $this->elements($theme);
    $lines = [$elements->fieldCaption($this->crumb())];

    if ($this->filter !== '') {
      $lines[] = $elements->fieldDraft($this->filter) . $elements->fieldCaret();
    }

    $this->refresh();
    $entries = $this->entries();

    if ($entries === []) {
      $lines[] = $elements->fieldOptionNote(Translator::t('(empty)'));
    }

    $viewport = $this->pageViewport(count($entries), $this->cursor);

    $rows = [];

    foreach (array_slice($entries, $viewport->offset, $this->pageSize) as $slot => $name) {
      $rows[] = $this->renderRow($theme, $name, $viewport->offset + $slot === $this->cursor);
    }

    return implode("\n", array_merge($lines, $this->wrapScrolled($theme, $rows, $viewport)));
  }

  /**
   * The themed constraint hint line, or an empty string when not shown.
   *
   * The active type, extension and size limits render as 1 persistent line,
   * so they are visible before a pick violates them. While an error is
   * showing the line is suppressed, so the hint and the error never stack.
   *
   * @param \DrevOps\PhpTui\Theme\ThemeInterface $theme
   *   The theme.
   *
   * @return string
   *   The constraint line (e.g. "Files only. Max 2 MB."), or '' when the
   *   picker is unconstrained or an error is already showing.
   */
  protected function constraintHint(ThemeInterface $theme): string {
    $describe = $this->constraints->describe();
    if ($describe === '' || $this->error !== NULL) {
      return '';
    }

    return $this->elements($theme)->fieldConstraint($describe);
  }

  /**
   * {@inheritdoc}
   *
   * The picker has 2 limit lines: what may be picked, and how many. Either
   * may appear without the other.
   */
  #[\Override]
  protected function renderConstraint(ThemeInterface $theme): string {
    return implode("\n", array_filter([$this->constraintHint($theme), $this->selectionHint($theme)]));
  }

  /**
   * {@inheritdoc}
   *
   * The Toggle hint renders only in multiple mode, where Space is bound to
   * it.
   */
  #[\Override]
  public function hints(): array {
    return [
      new Hint('select', Action::Toggle),
      new Hint('move', Action::MoveUp, Action::MoveDown),
      new Hint('open', Action::MoveRight),
      new Hint('go up', Action::MoveLeft),
      new Hint('show hidden', Action::Reveal),
      ...parent::hints(),
    ];
  }

  /**
   * {@inheritdoc}
   *
   * A single pick is made by accepting, so the hint reads "select". The
   * browse hints come first and fill a narrow legend, so this one is kept.
   */
  #[\Override]
  protected function acceptHint(): Hint {
    return (new Hint($this->isMultiple ? 'accept' : 'select', Action::Accept))->keep();
  }

  /**
   * Seed the initial selection and browse location from the default.
   *
   * @param string|list<string> $default
   *   The default path or paths.
   */
  protected function seed(string|array $default): void {
    $paths = is_array($default) ? Field::stringList($default) : ($default === '' ? [] : [$default]);

    if ($this->isMultiple) {
      foreach ($paths as $path) {
        if ($path !== '') {
          $this->selected[$path] = TRUE;
        }
      }
    }

    $primary = $paths[0] ?? '';
    if (!str_starts_with($primary, $this->withTrailingSlash($this->root))) {
      return;
    }

    if ($this->browse($this->parentOf($primary))) {
      $this->highlight($this->baseName($primary));
    }
  }

  /**
   * Browse a directory, or the start directory when it leads to a share.
   *
   * @param string $directory
   *   The directory path.
   *
   * @return bool
   *   TRUE when the directory itself is browsed.
   */
  protected function browse(string $directory): bool {
    $is_safe = !$this->leadsToShare($directory);
    $this->cwd = $is_safe ? $directory : $this->root;
    $this->resetView();

    return $is_safe;
  }

  /**
   * Whether a directory leads to a network share that is not trusted.
   *
   * The answer holds for this directory alone. Its parent can lead to a share
   * that a `..` part hides here.
   *
   * @param string $directory
   *   The directory path.
   *
   * @return bool
   *   TRUE when it does, or when the path is too long to decide; always FALSE
   *   outside Windows.
   */
  protected function leadsToShare(string $directory): bool {
    if (!$this->isWindows()) {
      return FALSE;
    }

    // Paths::reachesShare() reads no path this long.
    return strlen($directory) >= PHP_MAXPATHLEN || Paths::reachesShare($directory, $this->root, TRUE);
  }

  /**
   * Accept the highlighted entry, the accumulated selection, or descend.
   */
  protected function handleEnter(): void {
    if ($this->isMultiple) {
      $this->accept($this->liveValue());

      return;
    }

    $name = $this->currentName();
    if ($name === '' || !$this->stands($name)) {
      return;
    }

    if ($this->permits($name)) {
      $this->accept($this->join($name));

      return;
    }

    if ($this->pointsToDir($name)) {
      $this->descend();
    }
  }

  /**
   * The directory the browser roots at when no start directory is declared.
   *
   * A subclass overrides this to supply a fallback other than the process
   * working directory (e.g. a virtual filesystem).
   *
   * @return string
   *   The current working directory.
   */
  protected function currentDirectory(): string {
    // @codeCoverageIgnoreStart
    return (string) getcwd();
    // @codeCoverageIgnoreEnd
  }

  /**
   * Delete the last filter character, or ascend when the filter is empty.
   */
  protected function handleBackspace(): void {
    if ($this->filter !== '') {
      $this->filter = Strings::substr($this->filter, 0, -1);
      $this->listing = NULL;
      $this->resetFilterCursor();

      return;
    }

    $this->ascend();
  }

  /**
   * Move the highlight by a delta, clamped to the visible entries.
   *
   * @param int $delta
   *   The direction (negative up, positive down).
   */
  protected function moveCursor(int $delta): void {
    $count = count($this->entries());
    if ($count === 0) {
      $this->cursor = 0;

      return;
    }

    $this->cursor = max(0, min($count - 1, $this->cursor + $delta));
  }

  /**
   * Descend into the highlighted directory.
   */
  protected function descend(): void {
    $name = $this->currentName();
    if ($name === '' || !$this->stands($name) || !$this->pointsToDir($name)) {
      return;
    }

    $this->browse($this->join($name));
  }

  /**
   * Ascend to the parent directory, never above the start directory.
   */
  protected function ascend(): void {
    if ($this->cwd === $this->root) {
      return;
    }

    $left = $this->baseName($this->cwd);
    if ($this->browse($this->parentOf($this->cwd))) {
      $this->highlight($left);
    }
  }

  /**
   * {@inheritdoc}
   */
  public function toggleReveal(): void {
    $this->isShowingHidden = !$this->isShowingHidden;
    $this->listing = NULL;
    $this->cursor = 0;
    $this->offset = 0;
  }

  /**
   * Toggle the highlighted entry in the selection, when it is selectable.
   */
  protected function toggleSelection(): void {
    $name = $this->currentName();
    if ($name === '' || !$this->stands($name) || !$this->permits($name)) {
      return;
    }

    $path = $this->join($name);
    if (isset($this->selected[$path])) {
      unset($this->selected[$path]);

      return;
    }

    $this->selected[$path] = TRUE;
  }

  /**
   * Reset the filter, highlight and scroll after changing directory.
   */
  protected function resetView(): void {
    $this->filter = '';
    $this->listing = NULL;
    $this->cursor = 0;
    $this->offset = 0;
  }

  /**
   * Move the highlight to a named entry, or the top when it is not visible.
   *
   * @param string $name
   *   The entry name.
   */
  protected function highlight(string $name): void {
    $index = array_search($name, $this->entries(), TRUE);
    $this->cursor = $index === FALSE ? 0 : $index;
  }

  /**
   * The visible entry names, as they were last read.
   *
   * The highlight is a position in this list, so the list stays the same
   * between a frame and the key that answers it.
   *
   * @return list<string>
   *   The entry names.
   */
  protected function entries(): array {
    return $this->listing ??= $this->scan();
  }

  /**
   * Read the browsed directory again, and keep the highlight on its entry.
   */
  protected function refresh(): void {
    $name = $this->currentName();
    $this->listing = $this->scan();
    $index = array_search($name, $this->listing, TRUE);
    $this->cursor = $index === FALSE ? max(0, min(count($this->listing) - 1, $this->cursor)) : $index;
  }

  /**
   * Whether an entry is still in the browsed directory.
   *
   * @param string $name
   *   The entry name.
   *
   * @return bool
   *   TRUE when it is; the list is read again when it is not.
   */
  protected function stands(string $name): bool {
    if (in_array($name, $this->scan(), TRUE)) {
      return TRUE;
    }

    $this->refresh();

    return FALSE;
  }

  /**
   * Whether the directory is browsed on Windows.
   *
   * @return bool
   *   TRUE on Windows.
   */
  protected function isWindows(): bool {
    return DIRECTORY_SEPARATOR === '\\';
  }

  /**
   * The visible entry names in the browsed directory, directories first.
   *
   * @return list<string>
   *   The entry names, sorted case-insensitively with directories before files.
   */
  protected function scan(): array {
    if (!is_dir($this->cwd)) {
      return [];
    }

    $raw = scandir($this->cwd);
    // @codeCoverageIgnoreStart
    if ($raw === FALSE) {
      return [];
    }
    // @codeCoverageIgnoreEnd
    $dirs = [];
    $files = [];
    foreach ($raw as $name) {
      if ($name === '.') {
        continue;
      }
      if ($name === '..') {
        continue;
      }
      // An accepted path is sanitized, so a name holding control bytes would
      // come back naming a different file.
      if (Ansi::sanitize($name) !== $name) {
        continue;
      }

      if (!$this->isShowingHidden && str_starts_with($name, '.')) {
        continue;
      }

      // Reading the type of an entry follows its link.
      if (Paths::reachesShare($this->join($name), $this->root, $this->isWindows())) {
        continue;
      }

      if ($this->pointsToDir($name)) {
        $dirs[] = $name;

        continue;
      }
      if ($this->constraints->mode === FilePickerMode::Directory) {
        continue;
      }
      if (!$this->constraints->allowsExtension($name)) {
        continue;
      }

      $files[] = $name;
    }

    return array_merge($this->sortFilter($dirs), $this->sortFilter($files));
  }

  /**
   * Apply the type-to-filter query and case-insensitive sort to a name list.
   *
   * @param list<string> $names
   *   The entry names.
   *
   * @return list<string>
   *   The filtered, sorted names.
   */
  protected function sortFilter(array $names): array {
    if ($this->filter !== '') {
      $needle = Strings::lower($this->filter);
      $names = array_filter($names, static fn(string $name): bool => str_contains(Strings::lower($name), $needle));
    }

    usort($names, static fn(string $a, string $b): int => strcmp(Strings::lower($a), Strings::lower($b)));

    return $names;
  }

  /**
   * The highlighted entry name, or an empty string when there is none.
   *
   * @return string
   *   The entry name.
   */
  protected function currentName(): string {
    $entries = $this->entries();

    return $entries[$this->cursor] ?? '';
  }

  /**
   * Whether an entry may be selected under the current mode.
   *
   * @param string $name
   *   The entry name.
   *
   * @return bool
   *   TRUE when the entry is selectable.
   */
  protected function permits(string $name): bool {
    return $this->constraints->allowsType($this->pointsToDir($name));
  }

  /**
   * Whether a browsed-directory entry is itself a directory.
   *
   * @param string $name
   *   The entry name.
   *
   * @return bool
   *   TRUE when the entry is a directory.
   */
  protected function pointsToDir(string $name): bool {
    return is_dir($this->join($name));
  }

  /**
   * Render a single entry row.
   *
   * @param \DrevOps\PhpTui\Theme\ThemeInterface $theme
   *   The theme.
   * @param string $name
   *   The entry name.
   * @param bool $current
   *   Whether the row holds the highlight.
   *
   * @return string
   *   The rendered row.
   */
  protected function renderRow(ThemeInterface $theme, string $name, bool $current): string {
    $label = Ansi::sanitizeLine($this->pointsToDir($name) ? $name . '/' : $name);
    $elements = $this->elements($theme);
    $row = $elements->fieldOptionSelector($current) . ' ';
    $chosen = FALSE;

    if ($this->isMultiple) {
      $chosen = isset($this->selected[$this->join($name)]);
      $box = $this->permits($name) ? $elements->fieldOptionMarker($chosen) : $this->blankBox($theme);
      $row .= $box . ' ';
    }

    return $row . $this->optionLabel($theme, $label, $current, $chosen);
  }

  /**
   * A spacer the width of a checkbox, for options that cannot be selected.
   *
   * @param \DrevOps\PhpTui\Theme\ThemeInterface $theme
   *   The theme.
   *
   * @return string
   *   The spacer.
   */
  protected function blankBox(ThemeInterface $theme): string {
    return str_repeat(' ', Strings::length(Ansi::strip($this->elements($theme)->fieldOptionMarker(FALSE))));
  }

  /**
   * The breadcrumb of the browsed directory, relative to the start directory.
   *
   * @return string
   *   The breadcrumb.
   */
  protected function crumb(): string {
    $base = $this->baseName($this->root);
    if ($base === '') {
      $base = $this->root;
    }

    return Ansi::sanitizeLine($base . substr($this->cwd, strlen($this->root)));
  }

  /**
   * Join an entry name onto the browsed directory.
   *
   * @param string $name
   *   The entry name.
   *
   * @return string
   *   The full path.
   */
  protected function join(string $name): string {
    return $this->withTrailingSlash($this->cwd) . $name;
  }

  /**
   * The parent of a path, never shorter than the start directory.
   *
   * @param string $path
   *   The path.
   *
   * @return string
   *   The parent path, clamped to the start directory.
   */
  protected function parentOf(string $path): string {
    $pos = strrpos($path, '/');
    // @codeCoverageIgnoreStart
    if ($pos === FALSE) {
      return $this->root;
    }
    // @codeCoverageIgnoreEnd
    $parent = $pos === 0 ? '/' : substr($path, 0, $pos);

    return strlen($parent) < strlen($this->root) ? $this->root : $parent;
  }

  /**
   * The last segment of a path.
   *
   * @param string $path
   *   The path.
   *
   * @return string
   *   The last segment.
   */
  protected function baseName(string $path): string {
    $pos = strrpos($path, '/');

    return $pos === FALSE ? $path : substr($path, $pos + 1);
  }

  /**
   * A directory path that an entry name can be appended to.
   *
   * @param string $directory
   *   The start directory, or one below it.
   *
   * @return string
   *   The path and its separator.
   */
  protected function withTrailingSlash(string $directory): string {
    // A root such as `/` or `C:/` ends in its separator. Any other directory
    // keeps a doubled slash, so its entries match the paths already selected.
    return $directory === $this->root && str_ends_with($directory, '/') ? $directory : $directory . '/';
  }

  /**
   * Trim a trailing slash, keeping the root of a filesystem or a drive.
   *
   * @param string $path
   *   The path.
   *
   * @return string
   *   The trimmed path.
   */
  protected function trimTrailingSlash(string $path): string {
    // On Windows, `C:` is the working directory of the drive, not its root.
    if ($this->isWindows() && preg_match('#^[a-z]:[/\\\\]+$#i', $path) === 1) {
      return substr($path, 0, 2) . '/';
    }

    $trimmed = rtrim($path, '/');

    return $trimmed === '' ? '/' : $trimmed;
  }

}
