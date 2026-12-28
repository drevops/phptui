<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Block;

use DrevOps\PhpTui\Answers\ValueFormatter;
use DrevOps\PhpTui\Block\Capability\BindCapableInterface;
use DrevOps\PhpTui\Block\Capability\BindCapableTrait;
use DrevOps\PhpTui\Block\Capability\CaptureCapableInterface;
use DrevOps\PhpTui\Block\Capability\CollectCapableInterface;
use DrevOps\PhpTui\Block\Capability\ConstrainCapableInterface;
use DrevOps\PhpTui\Block\Capability\DependCapableInterface;
use DrevOps\PhpTui\Block\Capability\DependCapableTrait;
use DrevOps\PhpTui\Block\Capability\FocusCapableInterface;
use DrevOps\PhpTui\Block\Capability\FocusCapableTrait;
use DrevOps\PhpTui\Block\Capability\RejectCapableInterface;
use DrevOps\PhpTui\Block\Element\ChromeElementsInterface;
use DrevOps\PhpTui\Block\Element\FieldElementsInterface;
use DrevOps\PhpTui\Block\Element\MarkupElementsInterface;
use DrevOps\PhpTui\Derive\Derive;
use DrevOps\PhpTui\Discovery\DiscoverInterface;
use DrevOps\PhpTui\Field\FieldFactory;
use DrevOps\PhpTui\Field\FieldInterface;
use DrevOps\PhpTui\FormException;
use DrevOps\PhpTui\Input\Action;
use DrevOps\PhpTui\Input\Key;
use DrevOps\PhpTui\Input\Scope;
use DrevOps\PhpTui\Input\ScopedKeyMap;
use DrevOps\PhpTui\Terminal\Ansi;
use DrevOps\PhpTui\Theme\Capability\OccupyCapableInterface;
use DrevOps\PhpTui\Theme\Spacing;
use DrevOps\PhpTui\Theme\ThemeInterface;
use DrevOps\PhpTui\Translation\Translator;
use DrevOps\PhpTui\Utils\Paths;

/**
 * The block that collects.
 *
 * It is the only kind that contributes to the collected result, and the only
 * kind that opens in place to capture one. 1 field owns both of its modes:
 * view mode draws 1 line carrying the answer, and edit mode collects a new
 * answer in the region right of the label.
 *
 * $draft holds input that has not been accepted and $value holds the accepted
 * answer, so closing a field without accepting leaves $value unchanged.
 *
 * 1 object holds both the field's declaration and its current state. The
 * declaration is grouped by capability: requiredness and value shape belong
 * to Collect, bounds belong to Constrain, and the condition for the field
 * being present belongs to Depend.
 *
 * The text around the row, and the per-kind switches a single kind of editor
 * honours, belong to the field itself.
 *
 * @package DrevOps\PhpTui\Block
 */
final class Field extends AbstractBlock implements
  BindCapableInterface,
  CaptureCapableInterface,
  CollectCapableInterface,
  ConstrainCapableInterface,
  DependCapableInterface,
  FocusCapableInterface,
  RejectCapableInterface {

  use BindCapableTrait;
  use DependCapableTrait;
  use FocusCapableTrait;

  /**
   * The shape a portable environment variable name has.
   *
   * Anything outside it cannot be set portably from a shell, so a name that
   * does not match would be declared but unreachable.
   */
  protected const string ENV_NAME_PATTERN = '/^[A-Za-z_]\w*$/';

  /**
   * The name it draws.
   */
  protected string $label;

  /**
   * Which of its 2 shapes it is drawing.
   */
  protected Mode $mode = Mode::View;

  /**
   * The accepted answer, or NULL until one is.
   */
  protected mixed $value = NULL;

  /**
   * The default this field was declared with.
   */
  protected mixed $declared = NULL;

  /**
   * The input that has not been accepted.
   */
  protected mixed $draft = NULL;

  /**
   * The editor, set while the field is open.
   */
  protected ?FieldInterface $editor = NULL;

  /**
   * The rows edit mode opens onto, in the order they were declared.
   *
   * @var list<\DrevOps\PhpTui\Block\Option>
   */
  protected array $options = [];

  /**
   * The closure that loads the field's 1 set of rows, resolved once.
   */
  protected ?\Closure $loader = NULL;

  /**
   * Whether a loader has run, so the options are the whole set it returned.
   */
  protected bool $isLoaded = FALSE;

  /**
   * What resolves the rows from the answers, run again as they change.
   */
  protected ?\Closure $resolver = NULL;

  /**
   * What resolves the rows from a live query, run again as it changes.
   */
  protected ?\Closure $source = NULL;

  /**
   * The options from before the first query, or NULL when no query ran.
   *
   * @var list<\DrevOps\PhpTui\Block\Option>|null
   */
  protected ?array $unqueried = NULL;

  /**
   * The query length below which a query source is not called at all.
   */
  protected int $queryMinLength = 0;

  /**
   * What this field will accept, stated before anything is refused.
   */
  protected ?string $constraint = NULL;

  /**
   * Why the last value was refused, until one is acceptable again.
   */
  protected ?string $refusal = NULL;

  /**
   * The explanatory text drawn under the field while it is open.
   */
  protected string $description = '';

  /**
   * The long-form text behind its help key.
   */
  protected string $help = '';

  /**
   * The ghost text shown in the editor while its buffer is empty.
   */
  protected string $placeholder = '';

  /**
   * The word for how the answer came to be, drawn beside it.
   */
  protected string $badge = '';

  /**
   * Whether an answer is owed.
   */
  protected bool $isRequired = FALSE;

  /**
   * What is said when a required answer is missing.
   */
  protected string $requiredMessage = '';

  /**
   * What refuses a value, and says why.
   *
   * @var \Closure(mixed): ?string|null
   */
  protected ?\Closure $validate = NULL;

  /**
   * What normalizes an accepted value before it is held.
   *
   * @var \Closure(mixed): mixed|null
   */
  protected ?\Closure $transform = NULL;

  /**
   * What refuses a value wherever this kind of answer is asked for.
   *
   * @var \Closure(mixed): ?string|null
   */
  protected ?\Closure $reusableValidate = NULL;

  /**
   * What normalizes this kind of answer wherever it is asked for.
   *
   * @var \Closure(mixed): mixed|null
   */
  protected ?\Closure $reusableTransform = NULL;

  /**
   * What computes this field's answer from the others, or NULL for none.
   */
  protected ?Derive $derive = NULL;

  /**
   * What detects an existing answer outside the form, or NULL for none.
   */
  protected DiscoverInterface|\Closure|null $discover = NULL;

  /**
   * How large a number may be, or NULL when its magnitude is unbounded.
   */
  protected ?NumberBounds $bounds = NULL;

  /**
   * How early or late a date may be, or NULL when its range is unbounded.
   */
  protected ?DateBounds $dateBounds = NULL;

  /**
   * How many values a list may hold, or NULL when its count is unbounded.
   */
  protected ?SelectionBounds $selectionBounds = NULL;

  /**
   * The type, extension and size limits on a valid pick.
   */
  protected FilePickerConstraints $pickerConstraints;

  /**
   * The directory a picker opens at and cannot ascend above.
   */
  protected string $pickerStart = '';

  /**
   * Whether a picker shows dot-entries when it opens.
   */
  protected bool $isShowingHidden = FALSE;

  /**
   * The fixed shape whose slots are filled in, or NULL when there is none.
   */
  protected ?Template $template = NULL;

  /**
   * The caption of a point on a scale, keyed by the point.
   *
   * @var array<int,string>
   */
  protected array $captions = [];

  /**
   * How many rows show at once before the list pages, or NULL for the default.
   */
  protected ?int $pageSize = NULL;

  /**
   * The inline completion candidates, or what computes them.
   *
   * @var list<string>|\Closure
   */
  protected array|\Closure $completion = [];

  /**
   * Whether the leading match is previewed as ghost text after the caret.
   */
  protected bool $isGhost = FALSE;

  /**
   * Whether the answer is several values rather than one.
   */
  protected bool $isMultiple = FALSE;

  /**
   * Whether the editor offers a reveal/hide toggle over a masked value.
   */
  protected bool $isRevealable = FALSE;

  /**
   * Whether the editor asks twice and refuses a mismatch.
   */
  protected bool $isConfirmation = FALSE;

  /**
   * Whether the editor may hand off to the user's own editor.
   */
  protected bool $isExternalEditor = FALSE;

  /**
   * Whether a bracketed letter in an option label selects that option.
   */
  protected bool $isHotkeys = FALSE;

  /**
   * Whether there is an editor of the reader's own to hand off to.
   */
  protected bool $isHandoff = FALSE;

  /**
   * Whether the answer it holds was accepted and not only settled.
   */
  protected bool $isAccepted = FALSE;

  /**
   * Where the editor is drawn: in place on the panel, or full-screen.
   */
  protected RenderMode $renderMode = RenderMode::Inline;

  /**
   * The environment variable answering this field, replacing the derived one.
   */
  protected string $envName = '';

  /**
   * The further environment variables it answers to, in precedence order.
   *
   * @var list<string>
   */
  protected array $envAliases = [];

  /**
   * The static default standing in for a computed one in machine output.
   */
  protected mixed $schemaDefault = NULL;

  /**
   * Whether a static default was declared, so a declared NULL is one.
   */
  protected bool $isSchemaDefault = FALSE;

  /**
   * Construct a field.
   *
   * @param string $id
   *   The id it is addressed by.
   * @param string $label
   *   The name it draws.
   * @param \DrevOps\PhpTui\Block\FieldType $fieldType
   *   The kind of answer it collects. It selects the editor and the keys that
   *   editor binds.
   */
  public function __construct(
    protected string $id,
    string $label,
    protected FieldType $fieldType = FieldType::Text,
  ) {
    $this->label = Ansi::sanitize($label);
    $this->pickerConstraints = new FilePickerConstraints();
  }

  /**
   * {@inheritdoc}
   */
  public function id(): string {
    return $this->id;
  }

  /**
   * The name this field draws.
   *
   * @return string
   *   The label.
   */
  public function labelText(): string {
    return $this->label;
  }

  /**
   * The kind of answer this field collects.
   *
   * @return \DrevOps\PhpTui\Block\FieldType
   *   The type.
   */
  public function type(): FieldType {
    return $this->fieldType;
  }

  /**
   * {@inheritdoc}
   */
  public function mode(): Mode {
    return $this->mode;
  }

  /**
   * {@inheritdoc}
   */
  public function open(): static {
    $this->mode = Mode::Edit;
    $this->draft = $this->value;
    $this->editor = $this->editorFor($this->value);
    $this->isAccepted = FALSE;

    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function close(): static {
    $this->mode = Mode::View;
    $this->draft = NULL;
    $this->editor = NULL;
    $this->refusal = NULL;

    return $this;
  }

  /**
   * {@inheritdoc}
   *
   * The editor offers a value and the field accepts or refuses it. A refused
   * value leaves the field open on the offered value, so the reason on its
   * error line describes the value still shown.
   */
  public function capture(Key $key): bool {
    if (!$this->editor instanceof FieldInterface) {
      return FALSE;
    }

    $this->editor->handle($key);

    if ($this->editor->isCancelled()) {
      $this->close();

      return TRUE;
    }

    if (!$this->editor->isComplete()) {
      $this->draft($this->editor->value());

      return TRUE;
    }

    $offered = $this->editor->value();

    if (!$this->accept($offered)) {
      $this->draft($offered);
      // Reopen the editor on the offered value, so editing resumes from the
      // refused input. The editor is given the reason, so it draws it.
      $this->editor = $this->editorFor($this->draft)->refused((string) $this->refusal);
    }

    return TRUE;
  }

  /**
   * What this field opened onto.
   *
   * @return \DrevOps\PhpTui\Field\FieldInterface|null
   *   The editor, or NULL while the field is settled.
   */
  public function editor(): ?FieldInterface {
    return $this->editor;
  }

  /**
   * {@inheritdoc}
   */
  public function draft(mixed $draft): static {
    $this->draft = Ansi::sanitizeValue($draft);

    return $this;
  }

  /**
   * {@inheritdoc}
   *
   * A default is declared by the form author and not offered as input, so
   * nothing is refused here.
   */
  public function default(mixed $value): static {
    $this->declared = Ansi::sanitizeValue($value);
    $this->value = $this->declared;

    return $this;
  }

  /**
   * The default this field was declared with.
   *
   * A session holds its answers on the field, and the declared default stays
   * what the next collection starts from.
   *
   * @return mixed
   *   The default, a closure when it is computed from the context.
   */
  public function declaredValue(): mixed {
    return $this->declared;
  }

  /**
   * Hold a settled value and keep the declared default.
   *
   * @param mixed $value
   *   The value.
   *
   * @return static
   *   The field.
   */
  public function hold(mixed $value): static {
    $this->value = Ansi::sanitizeValue($value);

    return $this;
  }

  /**
   * {@inheritdoc}
   *
   * A refused value leaves the answer where it was and the field open, with the
   * reason on its error line.
   */
  public function accept(mixed $value = NULL): bool {
    // $draft is filtered when it is set; a value passed in directly is not.
    $offered = func_num_args() === 0 ? $this->draft : Ansi::sanitizeValue($value);

    $transform = $this->transform ?? $this->reusableTransform;
    // Transformed before it is measured, as a headless collection does, so the
    // validator judges the value that is held.
    $settled = $this->normalizeValue($offered);

    // A transform expects the field's own type.
    if ($transform instanceof \Closure && $this->acceptsValue($settled)) {
      $settled = $this->normalizeValue(Ansi::sanitizeValue($transform($settled)));
    }

    $refusal = $this->refuses($settled, $this->reusableValidate);

    if ($refusal !== NULL) {
      $this->refusal = $refusal;

      return FALSE;
    }

    $this->refusal = NULL;
    $this->value = $settled;
    $this->draft = NULL;
    $this->mode = Mode::View;
    $this->editor = NULL;
    $this->isAccepted = TRUE;

    return TRUE;
  }

  /**
   * Whether the answer this field holds was accepted and not only settled.
   *
   * Accepting an unchanged answer still counts, so TRUE means an offer was
   * accepted and not that a value changed.
   *
   * @return bool
   *   TRUE when the last thing to happen here was an answer being taken.
   */
  public function isAccepted(): bool {
    return $this->isAccepted;
  }

  /**
   * {@inheritdoc}
   */
  public function value(): mixed {
    return $this->value;
  }

  /**
   * {@inheritdoc}
   */
  public function required(bool $required = TRUE, string $message = ''): static {
    $this->isRequired = $required;
    $this->requiredMessage = Ansi::sanitize($message);

    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function isRequired(): bool {
    return $this->isRequired;
  }

  /**
   * What is said when a required answer is missing.
   *
   * @return string
   *   The message, empty when one is derived from the label instead.
   */
  public function requiredMessage(): string {
    return $this->requiredMessage;
  }

  /**
   * {@inheritdoc}
   */
  public function requiredViolation(mixed $value): ?string {
    // Strict comparison, so a FALSE confirmation and a zero are answers rather
    // than omissions.
    if (!$this->isRequired || !in_array($value, ['', [], NULL], TRUE)) {
      return NULL;
    }

    if ($this->requiredMessage !== '') {
      return Translator::t($this->requiredMessage);
    }

    return Translator::t('@label is required.', ['@label' => Translator::t($this->label)]);
  }

  /**
   * Refuse values, and say why.
   *
   * @param \Closure $validate
   *   Given the offered value, returns the reason it is refused or NULL.
   *
   * @return static
   *   The field.
   */
  public function validate(\Closure $validate): static {
    $this->validate = $validate;

    return $this;
  }

  /**
   * What refuses a value, and says why.
   *
   * @return \Closure|null
   *   The validator, or NULL when nothing of its own refuses a value.
   */
  public function validator(): ?\Closure {
    return $this->validate;
  }

  /**
   * {@inheritdoc}
   */
  public function transform(\Closure $transform): static {
    $this->transform = $transform;

    return $this;
  }

  /**
   * What normalizes an accepted value before it is held.
   *
   * @return \Closure|null
   *   The transformer, or NULL when a value is held as it was offered.
   */
  public function transformer(): ?\Closure {
    return $this->transform;
  }

  /**
   * Offer behaviour written once for this kind of answer.
   *
   * A rule written for a kind of answer applies wherever that answer is asked
   * for. A declaration cannot know whether one exists, so it is offered here
   * and not declared.
   *
   * The field's own declaration takes precedence.
   *
   * @param \Closure|null $validate
   *   What refuses a value and says why, or NULL when nothing is reused.
   * @param \Closure|null $transform
   *   What normalizes an accepted value, or NULL when nothing is reused.
   *
   * @return static
   *   The field.
   */
  public function reuse(?\Closure $validate, ?\Closure $transform): static {
    $this->reusableValidate = $validate;
    $this->reusableTransform = $transform;

    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function multiple(bool $multiple = TRUE): static {
    $this->isMultiple = $multiple;

    return $this;
  }

  /**
   * Whether the answer is several values rather than one.
   *
   * @return bool
   *   TRUE when it is.
   */
  public function isMultiple(): bool {
    return $this->isMultiple;
  }

  /**
   * {@inheritdoc}
   */
  public function isCollectingList(): bool {
    return $this->isMultiple || $this->fieldType === FieldType::Reorder;
  }

  /**
   * Whether a value has the shape this field collects.
   *
   * @param mixed $value
   *   The candidate value.
   *
   * @return bool
   *   TRUE when the value's type is the one the kind answers with.
   */
  public function acceptsValue(mixed $value): bool {
    return match (TRUE) {
      $this->fieldType === FieldType::Confirm, $this->fieldType === FieldType::Pause => is_bool($value),
      $this->isCollectingList() => is_array($value) && array_is_list($value) && array_filter($value, is_string(...)) === $value,
      $this->fieldType === FieldType::Rating => is_int($value),
      // JSON has 1 number type, so a whole number can arrive as a float.
      $this->fieldType->isCollectingInteger() => is_int($value) || self::namesInteger($value),
      // An empty string is an unset date, left to the required check; any
      // other value must be a strict `Y-m-d` calendar date.
      $this->fieldType === FieldType::Calendar => is_string($value) && ($value === '' || DateBounds::parse($value) instanceof \DateTimeImmutable),
      default => is_string($value),
    };
  }

  /**
   * Whether a value is a float naming a whole number an integer can hold.
   *
   * @param mixed $value
   *   The candidate value.
   *
   * @return bool
   *   TRUE when casting it to an integer loses nothing.
   */
  protected static function namesInteger(mixed $value): bool {
    // PHP_INT_MAX rounds up as a float, so the upper bound is excluded.
    return is_float($value) && floor($value) === $value && $value >= (float) PHP_INT_MIN && $value < (float) PHP_INT_MAX;
  }

  /**
   * A value in the one form this field holds it in.
   *
   * A whole float becomes an integer, and a repeated list item is held once. A
   * ranking keeps its repeats, because they make it incomplete.
   *
   * @param mixed $value
   *   The value.
   *
   * @return mixed
   *   The value, unchanged when its shape is not the one this field collects.
   */
  public function normalizeValue(mixed $value): mixed {
    if (!$this->acceptsValue($value)) {
      return $value;
    }

    if (is_float($value)) {
      return (int) $value;
    }

    return is_array($value) && $this->fieldType !== FieldType::Reorder ? array_values(array_unique(array_filter($value, is_string(...)))) : $value;
  }

  /**
   * The human name of the shape this field collects, as a fragment.
   *
   * @return string
   *   The fragment (e.g. "a string", "a list"), translated.
   */
  public function valueType(): string {
    return match (TRUE) {
      $this->fieldType === FieldType::Confirm, $this->fieldType === FieldType::Pause => Translator::t('a boolean'),
      $this->isCollectingList() => Translator::t('a list of strings'),
      $this->fieldType->isCollectingInteger() => Translator::t('a whole number'),
      $this->fieldType === FieldType::Calendar => Translator::t('a date (YYYY-MM-DD)'),
      default => Translator::t('a string'),
    };
  }

  /**
   * A value restated against the options as they now stand.
   *
   * Options that follow the answers can narrow after a value was picked. The
   * value can then name an option no longer offered, a ranking can miss part
   * of the set, and a toggle can hold a state that was removed.
   *
   * Values the set no longer holds are dropped, a ranking is completed to a
   * full permutation and a toggle returns to its first state, so the value
   * always matches the current options.
   *
   * A suggest field's rows are hints rather than a closed set, so its value is
   * never restated against them.
   *
   * @param mixed $value
   *   The current value.
   *
   * @return mixed
   *   The value the current options can carry.
   */
  public function reconcileValue(mixed $value): mixed {
    if (!$this->fieldType->isOptionsSupported() || $this->fieldType === FieldType::Suggest) {
      return $value;
    }

    $selectable = $this->selectableValues();

    if ($this->fieldType === FieldType::Reorder) {
      return self::canonicalOrder($selectable, self::stringList($value));
    }

    if ($this->isMultiChoice()) {
      return array_values(array_filter(self::stringList($value), static fn(string $item): bool => in_array($item, $selectable, TRUE)));
    }

    $current = is_scalar($value) ? (string) $value : '';

    if (in_array($current, $selectable, TRUE)) {
      return $current;
    }

    // A toggle is always in one of its states, so a value the set no longer
    // offers falls back to the first row rather than to nothing.
    return $this->fieldType === FieldType::Toggle ? ($selectable[0] ?? '') : '';
  }

  /**
   * Whether the answer is several picks from the declared rows.
   *
   * Narrower than {@see isCollectingList()}: a multiple file picker collects a
   * list too, but its items come from the filesystem rather than from the rows.
   *
   * @return bool
   *   TRUE when it is.
   */
  public function isMultiChoice(): bool {
    return $this->fieldType === FieldType::Reorder || ($this->isMultiple && $this->fieldType->isConstrainedToOptions());
  }

  /**
   * Compute this field's answer from the others.
   *
   * @param \DrevOps\PhpTui\Derive\Derive $derive
   *   The rule.
   *
   * @return static
   *   The field.
   */
  public function derive(Derive $derive): static {
    $this->derive = $derive;

    return $this;
  }

  /**
   * What computes this field's answer from the others.
   *
   * @return \DrevOps\PhpTui\Derive\Derive|null
   *   The rule, or NULL when the answer is not computed.
   */
  public function derivation(): ?Derive {
    return $this->derive;
  }

  /**
   * Detect an answer that already exists outside the form.
   *
   * @param \DrevOps\PhpTui\Discovery\DiscoverInterface|\Closure $discover
   *   The rule, or an `fn (string $directory): mixed` detector of its own.
   *
   * @return static
   *   The field.
   */
  public function discover(DiscoverInterface|\Closure $discover): static {
    $this->discover = $discover;

    return $this;
  }

  /**
   * What detects an answer that already exists outside the form.
   *
   * @return \DrevOps\PhpTui\Discovery\DiscoverInterface|\Closure|null
   *   The rule, or NULL when nothing is detected.
   */
  public function discovery(): DiscoverInterface|\Closure|null {
    return $this->discover;
  }

  /**
   * Set the environment variable that answers this field.
   *
   * Absolute, so a name published elsewhere is reproduced exactly rather than
   * carrying the form's prefix.
   *
   * @param string $name
   *   The variable name.
   *
   * @return static
   *   The field.
   *
   * @throws \DrevOps\PhpTui\FormException
   *   When the name could not be set portably from a shell.
   */
  public function env(string $name): static {
    $this->assertEnvName($name);
    $this->envName = $name;

    return $this;
  }

  /**
   * The environment variable that answers this field.
   *
   * @return string
   *   The name, empty when the mechanical one stands.
   */
  public function envName(): string {
    return $this->envName;
  }

  /**
   * Set the further environment variables this field also answers to.
   *
   * Consulted in order after the canonical name, so a naming scheme can change
   * without breaking the variables already published.
   *
   * @param array<array-key,string> $names
   *   The alias names, most preferred first.
   *
   * @return static
   *   The field.
   *
   * @throws \DrevOps\PhpTui\FormException
   *   When a name could not be set portably from a shell, or an alias repeats
   *   a name it would never be reached behind.
   */
  public function envAliases(array $names): static {
    $aliases = array_values($names);
    $seen = [];

    foreach ($aliases as $alias) {
      $this->assertEnvName($alias);

      if ($alias === $this->envName || isset($seen[$alias])) {
        throw new FormException(Translator::t('Field "@id" declares the environment variable "@alias" twice; only the first would ever be reached, so declare it once.', [
          '@id' => $this->id,
          '@alias' => $alias,
        ]));
      }

      $seen[$alias] = TRUE;
    }

    $this->envAliases = $aliases;

    return $this;
  }

  /**
   * The further environment variables this field also answers to.
   *
   * @return list<string>
   *   The names, in precedence order.
   */
  public function envAliasesList(): array {
    return $this->envAliases;
  }

  /**
   * Advertise a static default where the declared one cannot be resolved.
   *
   * A default computed from the answers has no value until there are some, so
   * machine-readable output stands this in for it rather than resolving it.
   *
   * @param mixed $value
   *   The static value.
   *
   * @return static
   *   The field.
   */
  public function schemaDefault(mixed $value): static {
    $this->schemaDefault = $value;
    $this->isSchemaDefault = TRUE;

    return $this;
  }

  /**
   * The static default advertised in machine-readable output.
   *
   * @return mixed
   *   The value; meaningful only when one was declared.
   */
  public function schemaDefaultValue(): mixed {
    return $this->schemaDefault;
  }

  /**
   * Whether a static default was declared, so a declared NULL reads as one.
   *
   * @return bool
   *   TRUE when it was.
   */
  public function isSchemaDefault(): bool {
    return $this->isSchemaDefault;
  }

  /**
   * Offer an option for edit mode to open onto.
   *
   * Declaring a value twice replaces the row in place, so the set stays unique
   * and stays in the order it was first declared in.
   *
   * @param string $value
   *   The value it stands for.
   * @param string $label
   *   The label it draws; empty draws the value.
   * @param string $description
   *   What the option means, shown beside the list.
   * @param bool $disabled
   *   Whether the option is drawn but cannot be picked.
   * @param string $disabled_reason
   *   Why it cannot be picked.
   *
   * @return static
   *   The field.
   */
  public function option(string $value, string $label = '', string $description = '', bool $disabled = FALSE, string $disabled_reason = ''): static {
    $option = new Option($value, $label === '' ? $value : $label, $description, OptionType::Option, $disabled, $disabled_reason);

    foreach ($this->options as $index => $existing) {
      // Option filters the value it is given, so the match is made against the
      // filtered form rather than the argument.
      if ($existing->type === OptionType::Option && $existing->value === $option->value) {
        $this->options[$index] = $option;

        return $this;
      }
    }

    $this->options[] = $option;

    return $this;
  }

  /**
   * Head the options that follow with a group label.
   *
   * @param string $label
   *   The heading.
   *
   * @return static
   *   The field.
   */
  public function heading(string $label): static {
    $this->options[] = new Option('', $label, '', OptionType::Heading);

    return $this;
  }

  /**
   * Divide the options either side of it.
   *
   * @return static
   *   The field.
   */
  public function separator(): static {
    $this->options[] = new Option('', '', '', OptionType::Separator);

    return $this;
  }

  /**
   * The rows edit mode opens onto.
   *
   * @return list<\DrevOps\PhpTui\Block\Option>
   *   The rows, in the order they were declared.
   */
  public function optionsList(): array {
    return $this->options;
  }

  /**
   * The option standing for a value.
   *
   * A row is found by the value it carries rather than by where it sits, so a
   * numeric-looking value stays the string it was declared as.
   *
   * @param string $value
   *   The value.
   *
   * @return \DrevOps\PhpTui\Block\Option|null
   *   The option, or NULL when nothing carries that value. Headings and
   *   separators carry none and are never returned.
   */
  public function optionOf(string $value): ?Option {
    $value = Ansi::sanitize($value);

    foreach ($this->options as $option) {
      if ($option->type === OptionType::Option && $option->value === $value) {
        return $option;
      }
    }

    return NULL;
  }

  /**
   * The values that can be picked, in the order they are drawn.
   *
   * @return list<string>
   *   The values, excluding headings, separators and disabled options.
   */
  public function selectableValues(): array {
    return Option::selectableValues($this->options);
  }

  /**
   * Add several options from a value => label map, or a callback for them.
   *
   * A callback that takes a parameter resolves the options from the answers,
   * again whenever they change. A callback with no parameters loads them on
   * demand, once.
   *
   * @param array<array-key,string>|\Closure $options
   *   The options keyed by value with a label, or a callback returning that
   *   map: `fn (\DrevOps\PhpTui\Handler\Context $context): array` or
   *   `fn (): array`, each returning `array<string,string>`.
   *
   * @return static
   *   The field.
   */
  public function options(array|\Closure $options): static {
    if (!$options instanceof \Closure) {
      foreach ($options as $value => $label) {
        $this->option((string) $value, $label);
      }

      return $this;
    }

    // The arity is read once here, so no reflection call runs mid-session.
    if ((new \ReflectionFunction($options))->getNumberOfParameters() > 0) {
      $this->resolver = $options;
    }
    else {
      $this->loader = $options;
    }

    return $this;
  }

  /**
   * The closure that loads the field's 1 set of options.
   *
   * @return \Closure|null
   *   The loader, or NULL when the options stand as declared.
   */
  public function loader(): ?\Closure {
    return $this->loader;
  }

  /**
   * What resolves the options from the answers.
   *
   * @return \Closure|null
   *   The resolver, or NULL when the options do not follow the answers.
   */
  public function resolver(): ?\Closure {
    return $this->resolver;
  }

  /**
   * Resolve the options from a live query, again whenever it changes.
   *
   * Unlike a loader it is asked again as the query changes, so the candidates
   * can come from a backend that filters for itself.
   *
   * @param \Closure $source
   *   An
   *   `fn (string $query, array<string,mixed> $answers): array<string,string>`
   *   returning the value => label map.
   *
   * @return static
   *   The field.
   */
  public function optionsFrom(\Closure $source): static {
    $this->source = $source;

    return $this;
  }

  /**
   * What resolves the options from a live query.
   *
   * @return \Closure|null
   *   The source, or NULL when the options do not follow a query.
   */
  public function fetcher(): ?\Closure {
    return $this->source;
  }

  /**
   * Set the query length below which a query source is not called.
   *
   * @param int $length
   *   The number of characters below which it is not called, at least 1.
   *
   * @return static
   *   The field.
   *
   * @throws \DrevOps\PhpTui\FormException
   *   When the length is below one character.
   */
  public function minQuery(int $length): static {
    if ($length < 1) {
      throw new FormException(Translator::t('Field "@id" declares a minimum query length of @length; it must be at least one character.', [
        '@id' => $this->id,
        '@length' => $length,
      ]));
    }

    $this->queryMinLength = $length;

    return $this;
  }

  /**
   * The query length below which a query source is not called at all.
   *
   * @return int
   *   The length; zero calls it for the empty query too.
   */
  public function queryMinLength(): int {
    return $this->queryMinLength;
  }

  /**
   * Replace the options with a set a loader, resolver or query resolved to.
   *
   * @param mixed $options
   *   What the callable returned; anything but a map of strings settles to no
   *   options, because consumer code running mid-session has no good way to
   *   report a mistake.
   *
   * @return static
   *   The field.
   */
  public function settle(mixed $options): static {
    $this->options = Option::resolved($options);
    $this->unqueried = NULL;
    $this->isLoaded = $this->isLoaded || $this->loader instanceof \Closure;
    // A loader runs once, so it is cleared. A resolver and a query source run
    // again as their input changes, so they are kept.
    $this->loader = NULL;

    return $this;
  }

  /**
   * Replace the options with the rows a query found.
   *
   * @param mixed $options
   *   What the query source returned.
   *
   * @return static
   *   The field.
   */
  public function settleQuery(mixed $options): static {
    $unqueried = $this->unqueried ?? $this->options;
    $this->settle($options);
    $this->unqueried = $unqueried;

    return $this;
  }

  /**
   * Put back the options that stood before the first query.
   *
   * Query rows hold for the answers they were fetched for, so a new collection
   * starts without them.
   *
   * @return static
   *   The field.
   */
  public function forgetQuery(): static {
    if ($this->unqueried !== NULL) {
      $this->options = $this->unqueried;
      $this->unqueried = NULL;
    }

    return $this;
  }

  /**
   * Whether the options stand as declared.
   *
   * @return bool
   *   FALSE while a loader, a resolver or a query source still owes them, so
   *   there is nothing yet to count or to check a value against.
   */
  public function isSettledOptions(): bool {
    return !$this->loader instanceof \Closure && !$this->resolver instanceof \Closure && !$this->source instanceof \Closure;
  }

  /**
   * Whether the options follow the answers rather than standing.
   *
   * @return bool
   *   TRUE when they are resolved from the answers or from a live query, so no
   *   one list describes the field.
   */
  public function isDynamicOptions(): bool {
    return $this->resolver instanceof \Closure || $this->source instanceof \Closure;
  }

  /**
   * {@inheritdoc}
   */
  public function constrain(string $constraint): static {
    $this->constraint = Ansi::sanitize($constraint);

    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function constraint(): ?string {
    return $this->constraint;
  }

  /**
   * {@inheritdoc}
   */
  public function min(int $min): static {
    $this->bounds = new NumberBounds($min, $this->bounds?->max, $this->bounds?->step);

    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function max(int $max): static {
    $this->bounds = new NumberBounds($this->bounds?->min, $max, $this->bounds?->step);

    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function step(int $step): static {
    $this->bounds = new NumberBounds($this->bounds?->min, $this->bounds?->max, $step);

    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function numberBounds(): ?NumberBounds {
    return $this->bounds;
  }

  /**
   * {@inheritdoc}
   */
  public function minDate(\DateTimeImmutable $date): static {
    $this->dateBounds = new DateBounds($date, $this->dateBounds?->max, $this->dateBounds->weekStart ?? Weekday::Monday);

    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function maxDate(\DateTimeImmutable $date): static {
    $this->dateBounds = new DateBounds($this->dateBounds?->min, $date, $this->dateBounds->weekStart ?? Weekday::Monday);

    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function weekStart(Weekday $weekday): static {
    $this->dateBounds = new DateBounds($this->dateBounds?->min, $this->dateBounds?->max, $weekday);

    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function dateBounds(): ?DateBounds {
    return $this->dateBounds;
  }

  /**
   * {@inheritdoc}
   */
  public function minSelections(int $min): static {
    $this->selectionBounds = new SelectionBounds($min, $this->selectionBounds?->max);

    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function maxSelections(int $max): static {
    $this->selectionBounds = new SelectionBounds($this->selectionBounds?->min, $max);

    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function selectionBounds(): ?SelectionBounds {
    return $this->selectionBounds;
  }

  /**
   * {@inheritdoc}
   */
  public function boundsViolation(mixed $value): ?string {
    return $this->bounds?->violation($value) ?? $this->dateBounds?->violation($value) ?? $this->selectionBounds?->violation($value);
  }

  /**
   * Allow only files to be picked from the filesystem.
   *
   * @return static
   *   The field.
   */
  public function filesOnly(): static {
    $this->pickerConstraints = new FilePickerConstraints(FilePickerMode::File, $this->pickerConstraints->extensions, $this->pickerConstraints->maxSize);

    return $this;
  }

  /**
   * Allow only directories to be picked from the filesystem.
   *
   * @return static
   *   The field.
   */
  public function directoriesOnly(): static {
    $this->pickerConstraints = new FilePickerConstraints(FilePickerMode::Directory, $this->pickerConstraints->extensions, $this->pickerConstraints->maxSize);

    return $this;
  }

  /**
   * Limit the files that may be picked to the given extensions.
   *
   * @param list<string> $extensions
   *   The allowed extensions (dot-less, case-insensitive); empty allows every
   *   extension.
   *
   * @return static
   *   The field.
   */
  public function extensions(array $extensions): static {
    $this->pickerConstraints = new FilePickerConstraints($this->pickerConstraints->mode, $extensions, $this->pickerConstraints->maxSize);

    return $this;
  }

  /**
   * Limit the size of a file that may be picked.
   *
   * @param int $bytes
   *   The inclusive maximum file size in bytes; must be positive.
   *
   * @return static
   *   The field.
   *
   * @throws \DrevOps\PhpTui\FormException
   *   When the size is below 1 byte.
   */
  public function maxSize(int $bytes): static {
    $this->pickerConstraints = new FilePickerConstraints($this->pickerConstraints->mode, $this->pickerConstraints->extensions, $bytes);

    return $this;
  }

  /**
   * What may be picked from the filesystem.
   *
   * @return \DrevOps\PhpTui\Block\FilePickerConstraints
   *   The limits; unconstrained when none were declared.
   */
  public function pickerConstraints(): FilePickerConstraints {
    return $this->pickerConstraints;
  }

  /**
   * The limit a supplied path falls outside, as a fragment.
   *
   * @param mixed $value
   *   The candidate path, or the list of them.
   *
   * @return string|null
   *   The fragment (e.g. "an existing file"), or NULL when every path meets
   *   every limit.
   */
  public function pickerViolation(mixed $value): ?string {
    // Only FieldType::FilePicker checks a path against the filesystem, so
    // picker limits on any other kind are ignored.
    if ($this->fieldType !== FieldType::FilePicker) {
      return NULL;
    }

    return $this->startViolation($value) ?? $this->pickerConstraints->violation($value, $this->pickerStart);
  }

  /**
   * The start directory a supplied path falls outside, as a fragment.
   *
   * @param mixed $value
   *   The candidate path, or the list of them.
   *
   * @return string|null
   *   The fragment, or NULL when every path is inside the start directory or
   *   none is declared.
   */
  protected function startViolation(mixed $value): ?string {
    if ($this->pickerStart === '' || in_array($value, ['', [], NULL], TRUE)) {
      return NULL;
    }

    foreach (is_array($value) ? $value : [$value] as $path) {
      if (!is_string($path) || !Paths::holds($this->pickerStart, $path)) {
        return Translator::t('a path inside @directory', ['@directory' => Ansi::sanitizeLine($this->pickerStart)]);
      }
    }

    return NULL;
  }

  /**
   * Open the browser at a directory it cannot ascend above.
   *
   * A path outside the directory is refused wherever it comes from.
   *
   * @param string $directory
   *   The directory; empty falls back to the working directory.
   *
   * @return static
   *   The field.
   */
  public function startIn(string $directory): static {
    $this->pickerStart = $directory;

    return $this;
  }

  /**
   * The directory the browser opens at.
   *
   * @return string
   *   The directory, empty when it opens where the form runs.
   */
  public function pickerStart(): string {
    return $this->pickerStart;
  }

  /**
   * Show dot-entries when the browser opens.
   *
   * @param bool $show
   *   Whether they are shown.
   *
   * @return static
   *   The field.
   */
  public function showHidden(bool $show = TRUE): static {
    $this->isShowingHidden = $show;

    return $this;
  }

  /**
   * Whether dot-entries are shown when the browser opens.
   *
   * @return bool
   *   TRUE when they are.
   */
  public function isShowingHidden(): bool {
    return $this->isShowingHidden;
  }

  /**
   * Fix the shape of the answer, leaving named slots to fill in.
   *
   * @param \DrevOps\PhpTui\Block\Template $template
   *   The shape.
   *
   * @return static
   *   The field.
   */
  public function pattern(Template $template): static {
    $this->template = $template;

    return $this;
  }

  /**
   * The shape the answer is filled into.
   *
   * @return \DrevOps\PhpTui\Block\Template|null
   *   The template, or NULL when the answer has no fixed shape.
   */
  public function template(): ?Template {
    return $this->template;
  }

  /**
   * Why a value does not fit the declared shape, else NULL.
   *
   * An empty string is an unfilled shape, left to the required check; any other
   * value must have the shape and pass every slot's own validator.
   *
   * @param mixed $value
   *   The candidate value.
   *
   * @return string|null
   *   The message, or NULL when the value fits or no shape is declared.
   */
  public function templateViolation(mixed $value): ?string {
    if (!$this->template instanceof Template || !is_string($value) || $value === '') {
      return NULL;
    }

    return $this->template->error($value);
  }

  /**
   * The values of the shape's slots, read back out of an assembled answer.
   *
   * @param mixed $value
   *   The assembled answer.
   *
   * @return array<string,string>
   *   The value of each slot keyed by slot name; empty when no shape is
   *   declared or the answer does not have it.
   */
  public function templateParts(mixed $value): array {
    if (!$this->template instanceof Template || !is_string($value)) {
      return [];
    }

    return $this->template->extract($value);
  }

  /**
   * Name what the points of a scale mean.
   *
   * @param array<int,string> $captions
   *   The caption of each point, keyed by the point; points may be captioned
   *   sparsely, and an uncaptioned point still answers with its number.
   *
   * @return static
   *   The field.
   *
   * @throws \DrevOps\PhpTui\FormException
   *   When a caption names a point outside the scale.
   */
  public function captions(array $captions): static {
    foreach (array_keys($captions) as $point) {
      if ($this->bounds instanceof NumberBounds && !$this->bounds->contains($point)) {
        throw new FormException(Translator::t('Field "@id" captions the point @point, which is outside its scale of @scale.', [
          '@id' => $this->id,
          '@point' => $point,
          '@scale' => $this->bounds->describe(),
        ]));
      }
    }

    $this->captions = array_map(Ansi::sanitize(...), $captions);

    return $this;
  }

  /**
   * What the points of the scale mean.
   *
   * @return array<int,string>
   *   The caption of each captioned point, keyed by the point.
   */
  public function ratingCaptions(): array {
    return $this->captions;
  }

  /**
   * The reason a value is not among the options, as a fragment, else NULL.
   *
   * A fragment rather than a sentence, so each caller frames it its own way.
   *
   * @param mixed $value
   *   The candidate value - one value, or the list of them.
   *
   * @return string|null
   *   The fragment, or NULL when nothing constrains the value or every item is
   *   among the options.
   */
  public function optionViolation(mixed $value): ?string {
    // A field with no declared options constrains nothing. Loaded and dynamic
    // options constrain the value to the resolved set, so an empty set refuses
    // it.
    if (!$this->fieldType->isConstrainedToOptions() || ($this->options === [] && !$this->isLoaded && !$this->isDynamicOptions())) {
      return NULL;
    }

    if (!$this->isMultiChoice()) {
      return $this->scalarOptionViolation(is_scalar($value) ? (string) $value : '');
    }

    if (!is_array($value)) {
      return Translator::t('value must be a list');
    }

    foreach ($value as $item) {
      $error = $this->scalarOptionViolation(is_scalar($item) ? (string) $item : '');

      if ($error !== NULL) {
        return $error;
      }
    }

    return $this->fieldType === FieldType::Reorder ? $this->rankingViolation($value) : NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function refusal(): ?string {
    return $this->refusal;
  }

  /**
   * Set the explanatory text drawn under this field while it is open.
   *
   * @param string $description
   *   The description.
   *
   * @return static
   *   The field.
   */
  public function description(string $description): static {
    $this->description = Ansi::sanitize($description);

    return $this;
  }

  /**
   * The explanatory text drawn under this field while it is open.
   *
   * @return string
   *   The description, empty when it offers none.
   */
  public function descriptionText(): string {
    return $this->description;
  }

  /**
   * Set the long-form text behind this field's help key.
   *
   * @param string $help
   *   The help.
   *
   * @return static
   *   The field.
   */
  public function help(string $help): static {
    $this->help = Ansi::sanitize($help);

    return $this;
  }

  /**
   * The long-form text behind this field's help key.
   *
   * @return string
   *   The help, empty when it offers none.
   */
  public function helpText(): string {
    return $this->help;
  }

  /**
   * Set the ghost text shown while the editor's buffer is empty.
   *
   * @param string $placeholder
   *   The ghost text; it never becomes a value.
   *
   * @return static
   *   The field.
   */
  public function placeholder(string $placeholder): static {
    $this->placeholder = Ansi::sanitize($placeholder);

    return $this;
  }

  /**
   * The ghost text shown while the editor's buffer is empty.
   *
   * @return string
   *   The ghost text, empty when the buffer stays bare.
   */
  public function placeholderText(): string {
    return $this->placeholder;
  }

  /**
   * Say how the answer this field holds came to be.
   *
   * The field stores the word and does not compute it, because the origin of
   * an answer is known to the collection and not to the field.
   *
   * @param string $badge
   *   The word; empty leaves the answer unmarked.
   *
   * @return static
   *   The field.
   */
  public function badge(string $badge): static {
    $this->badge = Ansi::sanitize($badge);

    return $this;
  }

  /**
   * The word for how the answer this field holds came to be.
   *
   * @return string
   *   The word, empty when the answer is unmarked.
   */
  public function badgeText(): string {
    return $this->badge;
  }

  /**
   * Complete what is being typed from a set of candidates.
   *
   * @param list<string>|\Closure $source
   *   The candidates, or an
   *   `fn (array<string,mixed> $answers): list<string>` computing them from the
   *   answers collected so far.
   *
   * @return static
   *   The field.
   */
  public function complete(array|\Closure $source): static {
    $this->completion = $source;

    return $this;
  }

  /**
   * What completes what is being typed.
   *
   * @return list<string>|\Closure
   *   The candidates, or what computes them; empty offers no completion.
   */
  public function completion(): array|\Closure {
    return $this->completion;
  }

  /**
   * Preview the leading match as ghost text after the caret.
   *
   * @param bool $ghost
   *   Whether it is previewed.
   *
   * @return static
   *   The field.
   */
  public function ghost(bool $ghost = TRUE): static {
    $this->isGhost = $ghost;

    return $this;
  }

  /**
   * Whether the leading match is previewed as ghost text.
   *
   * @return bool
   *   TRUE when it is.
   */
  public function isGhost(): bool {
    return $this->isGhost;
  }

  /**
   * Bound how many rows show at once before the list pages.
   *
   * @param int $size
   *   The rows shown at once, at least one.
   *
   * @return static
   *   The field.
   *
   * @throws \DrevOps\PhpTui\FormException
   *   When the size is below one row.
   */
  public function pageSize(int $size): static {
    if ($size < 1) {
      throw new FormException(Translator::t('Field "@id" declares a page of @size rows; a page shows at least one.', [
        '@id' => $this->id,
        '@size' => $size,
      ]));
    }

    $this->pageSize = $size;

    return $this;
  }

  /**
   * How many rows show at once before the list pages.
   *
   * @return int|null
   *   The rows, or NULL for as many as the editor shows by default.
   */
  public function pageRows(): ?int {
    return $this->pageSize;
  }

  /**
   * Offer a reveal/hide toggle over a masked value.
   *
   * @param bool $revealable
   *   Whether the toggle is offered.
   *
   * @return static
   *   The field.
   */
  public function revealable(bool $revealable = TRUE): static {
    $this->isRevealable = $revealable;

    return $this;
  }

  /**
   * Whether a reveal/hide toggle is offered over a masked value.
   *
   * @return bool
   *   TRUE when it is.
   */
  public function isRevealable(): bool {
    return $this->isRevealable;
  }

  /**
   * Ask twice, and refuse a mismatch before accepting.
   *
   * @param bool $confirm
   *   Whether it asks twice.
   *
   * @return static
   *   The field.
   */
  public function confirmation(bool $confirm = TRUE): static {
    $this->isConfirmation = $confirm;

    return $this;
  }

  /**
   * Whether the editor asks twice and refuses a mismatch.
   *
   * @return bool
   *   TRUE when it does.
   */
  public function isConfirmation(): bool {
    return $this->isConfirmation;
  }

  /**
   * Allow the editor to hand off to the user's own editor.
   *
   * @param bool $enabled
   *   Whether the handoff is offered.
   *
   * @return static
   *   The field.
   */
  public function externalEditor(bool $enabled = TRUE): static {
    $this->isExternalEditor = $enabled;

    return $this;
  }

  /**
   * Whether the editor may hand off to the user's own editor.
   *
   * @return bool
   *   TRUE when it may.
   */
  public function isExternalEditor(): bool {
    return $this->isExternalEditor;
  }

  /**
   * Let a bracketed letter in an option label select that option.
   *
   * @param bool $enabled
   *   Whether the hotkeys are active.
   *
   * @return static
   *   The field.
   */
  public function hotkeys(bool $enabled = TRUE): static {
    $this->isHotkeys = $enabled;

    return $this;
  }

  /**
   * Whether a bracketed letter in an option label selects that option.
   *
   * @return bool
   *   TRUE when the hotkeys are active.
   */
  public function isHotkeys(): bool {
    return $this->isHotkeys;
  }

  /**
   * Say whether there is an editor of the reader's own to hand off to.
   *
   * The externalEditor() setter declares that the field would use one. This
   * records whether one is available, which a declaration cannot know.
   *
   * @param bool $available
   *   Whether one can be launched.
   *
   * @return static
   *   The field.
   */
  public function handoff(bool $available = TRUE): static {
    $this->isHandoff = $available;

    return $this;
  }

  /**
   * Whether there is an editor of the reader's own to hand off to.
   *
   * @return bool
   *   TRUE when one can be launched.
   */
  public function isHandoff(): bool {
    return $this->isHandoff;
  }

  /**
   * Open the editor full-screen rather than in place on the panel.
   *
   * @param bool $standalone
   *   TRUE for the full-screen editor; FALSE to edit in place.
   *
   * @return static
   *   The field.
   */
  public function standalone(bool $standalone = TRUE): static {
    $this->renderMode = $standalone ? RenderMode::Standalone : RenderMode::Inline;

    return $this;
  }

  /**
   * Where the editor is drawn.
   *
   * @return \DrevOps\PhpTui\Block\RenderMode
   *   In place on the panel, or full-screen on its own.
   */
  public function renderMode(): RenderMode {
    return $this->renderMode;
  }

  /**
   * {@inheritdoc}
   *
   * A field in view mode binds no key, because the cursor and opening a field
   * belong to the panel.
   */
  public function binds(Key $key): bool {
    if ($this->mode !== Mode::Edit) {
      return FALSE;
    }

    // A scope that consumes text binds every printable key, so the help key is
    // typed into an open text field and is not bound by a closed one. Option
    // hotkeys are printable keys too, so the editor receives them.
    if ($key->isChar() && ($this->keyScope()->isConsumingText() || $this->isHotkeys)) {
      return TRUE;
    }

    return $this->boundAction($key) instanceof Action;
  }

  /**
   * Whether the open editor types the characters it is given.
   *
   * @return bool
   *   FALSE while the field is closed, or open on an editor that reads
   *   characters as choices.
   */
  public function isConsumingText(): bool {
    return $this->mode === Mode::Edit && $this->keyScope()->isHoldingText();
  }

  /**
   * {@inheritdoc}
   *
   * An open field returns its editor's key map, so the bindings are not held
   * in a second copy.
   */
  public function bindings(): ScopedKeyMap {
    return $this->editor instanceof FieldInterface ? $this->editor->bindings() : $this->keyMap()->scope($this->keyScope());
  }

  /**
   * {@inheritdoc}
   *
   * A field in view mode returns no hints, because no key reaches it.
   */
  public function hints(): array {
    return $this->editor instanceof FieldInterface ? $this->editor->hints() : [];
  }

  /**
   * {@inheritdoc}
   */
  public function render(ThemeInterface $theme): string {
    $elements = $this->elements($theme, FieldElementsInterface::class, 'a field');

    // Help can run to paragraphs, so the row draws only a marker for it.
    $marker = $this->help === '' ? '' : ' ' . $elements->fieldHelpMarker();
    // The gutter is prepended to the label only. Every other row aligns under
    // the label, so the label's width is the single source of the indent.
    $gutter = $this->elements($theme, ChromeElementsInterface::class, 'a conditional row')->chromeIndent($this->depth);
    $label = $gutter . $elements->fieldSelector($this->isFocused()) . ' ' . $elements->fieldLabel(Translator::t($this->label)) . $marker;

    return $this->mode === Mode::View
      ? $this->settledLines($theme, $elements, $label)
      : $this->openLines($theme, $elements, $label);
  }

  /**
   * {@inheritdoc}
   */
  protected function keyScope(): Scope {
    return Scope::field($this->fieldType, $this->isMultiple);
  }

  /**
   * The editor this field's kind opens onto, seeded with a value.
   *
   * @param mixed $current
   *   The value it starts from.
   *
   * @return \DrevOps\PhpTui\Field\FieldInterface
   *   The editor.
   */
  protected function editorFor(mixed $current): FieldInterface {
    return (new FieldFactory($this->keyMap(), $this->isHandoff))->open($this, $current);
  }

  /**
   * The reason an offered value is refused, or NULL when it is acceptable.
   *
   * The required check runs first, so an empty list on a required field is
   * reported as missing and not as a count violation. The field's own
   * validator runs after the declared limits, so it receives a value that
   * fits them.
   *
   * @param mixed $value
   *   The offered value.
   * @param \Closure|null $reusable
   *   The validator used where the field declares none of its own, so a rule
   *   written once for a kind of answer applies wherever that answer is asked
   *   for. The field's own validator takes precedence.
   *
   * @return string|null
   *   The reason, or NULL when nothing refuses it.
   */
  public function refuses(mixed $value, ?\Closure $reusable = NULL): ?string {
    return $this->declaredViolation($value, $reusable) ?? $this->optionViolation($value);
  }

  /**
   * The reason a value is refused before the options are consulted.
   *
   * @param mixed $value
   *   The candidate value.
   * @param \Closure|null $reusable
   *   The validator used where the field declares none of its own.
   *
   * @return string|null
   *   The reason, or NULL when only the options can still refuse the value.
   */
  public function declaredViolation(mixed $value, ?\Closure $reusable = NULL): ?string {
    $missing = $this->requiredViolation($value);

    if ($missing !== NULL) {
      return $missing;
    }

    $outside = $this->limitViolation($value);

    if ($outside !== NULL) {
      return $outside;
    }

    // The shape is checked before the field's own validator, which reads the
    // value as an assembled template and would otherwise see a foreign string.
    $misshapen = $this->templateViolation($value);

    if ($misshapen !== NULL) {
      return $misshapen;
    }

    return $this->validatorViolation($value, $reusable);
  }

  /**
   * The reason the validator refuses a value, or NULL when it takes it.
   *
   * @param mixed $value
   *   The candidate value.
   * @param \Closure|null $reusable
   *   The validator used where the field declares none of its own.
   *
   * @return string|null
   *   The reason, or NULL when no validator refuses the value.
   */
  public function validatorViolation(mixed $value, ?\Closure $reusable = NULL): ?string {
    $validate = $this->validate ?? $reusable;
    $refusal = $validate instanceof \Closure ? $validate($value) : NULL;

    // A validator result other than a non-empty string carries no reason, so
    // it is not treated as a refusal.
    return is_string($refusal) && $refusal !== '' ? Ansi::sanitize($refusal) : NULL;
  }

  /**
   * The reason an offered value misses a declared limit, or NULL when it fits.
   *
   * Each message uses the verb of the answer its limit governs: a number is
   * entered, a count is selected, a path is chosen. The message therefore
   * names the action that was refused.
   *
   * @param mixed $value
   *   The offered value.
   *
   * @return string|null
   *   The reason, or NULL when every declared limit is met.
   */
  protected function limitViolation(mixed $value): ?string {
    $number = $this->bounds?->violation($value);

    if ($number !== NULL) {
      return Translator::t('Enter a number @constraint.', ['@constraint' => $number]);
    }

    $date = $this->dateBounds?->violation($value);

    if ($date !== NULL) {
      return Translator::t('must be @constraint.', ['@constraint' => $date]);
    }

    // Checked before the count, so an invalid pick is reported before the
    // number of picks.
    $path = $this->pickerViolation($value);

    if ($path !== NULL) {
      return Translator::t('Choose @constraint.', ['@constraint' => $path]);
    }

    $count = $this->selectionBounds?->violation($value);

    return $count === NULL ? NULL : Translator::t('Select @constraint.', ['@constraint' => $count]);
  }

  /**
   * Coerce a value to a list of strings, dropping every non-string item.
   *
   * @param mixed $value
   *   The value.
   *
   * @return list<string>
   *   The string items, in order; empty when the value is not a list.
   */
  public static function stringList(mixed $value): array {
    if (!is_array($value)) {
      return [];
    }

    $out = [];

    foreach ($value as $item) {
      if (is_string($item)) {
        $out[] = $item;
      }
    }

    return $out;
  }

  /**
   * Order a set of values, completing and de-duplicating a desired ordering.
   *
   * The desired values that belong to the allowed set come first - in the given
   * order, de-duplicated - then every allowed value the desired list omits is
   * appended in its declared order, so a partial or dirty ordering still
   * resolves to a full permutation.
   *
   * @param list<string> $allowed
   *   The full set of values, in declared order.
   * @param list<string> $desired
   *   The requested ordering; values outside the allowed set are ignored and
   *   repeats collapsed.
   *
   * @return list<string>
   *   The allowed values in the resolved order.
   */
  public static function canonicalOrder(array $allowed, array $desired): array {
    $set = array_fill_keys($allowed, TRUE);

    $order = [];
    $seen = [];

    foreach ($desired as $value) {
      if (isset($set[$value]) && !isset($seen[$value])) {
        $order[] = $value;
        $seen[$value] = TRUE;
      }
    }

    foreach ($allowed as $value) {
      if (!isset($seen[$value])) {
        $order[] = $value;
        $seen[$value] = TRUE;
      }
    }

    return $order;
  }

  /**
   * The reason one value is not among the options, as a fragment, else NULL.
   *
   * @param string $value
   *   The candidate value.
   *
   * @return string|null
   *   The fragment naming the value when it is disabled or unknown, or NULL
   *   when it can be picked.
   */
  protected function scalarOptionViolation(string $value): ?string {
    if (in_array($value, $this->selectableValues(), TRUE)) {
      return NULL;
    }

    // A query that found nothing leaves no allowed values to list, so the
    // message names only the value.
    if ($this->options === []) {
      return Translator::t('value "@value" was not found', ['@value' => $value]);
    }

    $option = $this->optionOf($value);

    if ($option instanceof Option && $option->isDisabled) {
      if ($option->disabledReason === '') {
        return Translator::t('option "@value" is disabled', ['@value' => $value]);
      }

      return Translator::t('option "@value" is disabled: @reason', [
        '@value' => $value,
        '@reason' => $option->disabledReason,
      ]);
    }

    return Translator::t('value "@value" is not one of: @options', [
      '@value' => $value,
      '@options' => implode(', ', $this->selectableValues()),
    ]);
  }

  /**
   * The reason a ranking is not a full ordering of the options, else NULL.
   *
   * Membership is checked by the caller, so a ranking that is a full ordering
   * has as many items as there are options, with no repeats.
   *
   * @param array<array-key,mixed> $items
   *   The ranking, already known to hold only values that can be picked.
   *
   * @return string|null
   *   The fragment, or NULL when the ranking covers every option once.
   */
  protected function rankingViolation(array $items): ?string {
    $selectable = $this->selectableValues();

    $seen = [];
    foreach ($items as $item) {
      $seen[is_scalar($item) ? (string) $item : ''] = TRUE;
    }

    if (count($items) === count($selectable) && count($seen) === count($items)) {
      return NULL;
    }

    return Translator::t('must rank every option exactly once (@options)', ['@options' => implode(', ', $selectable)]);
  }

  /**
   * Reject an environment variable name that could not be honoured.
   *
   * @param string $name
   *   The declared name.
   *
   * @throws \DrevOps\PhpTui\FormException
   *   When the name could not be set portably from a shell.
   */
  protected function assertEnvName(string $name): void {
    if (preg_match(self::ENV_NAME_PATTERN, $name) !== 1) {
      throw new FormException(Translator::t('Field "@id" declares the environment variable name "@name", which is not portable; use letters, digits and underscores, starting with a letter or underscore.', [
        '@id' => $this->id,
        '@name' => $name,
      ]));
    }
  }

  /**
   * The answer this field is holding, as one line of readable text.
   *
   * The same text the settled row draws, folded to 1 line, so a quoted answer
   * reads exactly as that row does. The row's value styling is not applied,
   * but a loading mark, a password mask and a rating scale carry the theme's
   * own.
   *
   * @param \DrevOps\PhpTui\Theme\ThemeInterface $theme
   *   The theme.
   *
   * @return string
   *   The answer as it reads.
   */
  public function valueText(ThemeInterface $theme): string {
    $elements = $this->elements($theme, FieldElementsInterface::class, 'a field');

    return str_replace("\n", ' ', $this->readable($theme, $elements));
  }

  /**
   * The rows this field draws while it is settled.
   *
   * 1 line is the common case. A row containing a newline would break the
   * frame it is drawn in, so each line of the answer is a row of its own,
   * aligned under the first.
   *
   * @param \DrevOps\PhpTui\Theme\ThemeInterface $theme
   *   The theme.
   * @param \DrevOps\PhpTui\Block\Element\FieldElementsInterface $elements
   *   The same theme, narrowed to the elements a field draws with.
   * @param string $label
   *   The already-styled label.
   *
   * @return string
   *   The rows.
   */
  protected function settledLines(ThemeInterface $theme, FieldElementsInterface $elements, string $label): string {
    $prefix = $label . '  ';
    // Measured from the label as it was drawn, not from its source text: it may
    // carry a help marker and styling, and only its visible width lines the
    // rows up under it.
    $indent = str_repeat(' ', Ansi::width($prefix));

    $lines = [];

    foreach (explode("\n", $this->readable($theme, $elements)) as $row) {
      // Each row is styled on its own, so no colour span ever crosses a row
      // boundary and leaks into the one below it.
      $lines[] = rtrim(($lines === [] ? $prefix : $indent) . $elements->fieldValue($row));
    }

    $lines[0] = $this->badged($theme, $elements, $lines[0]);

    // The description is drawn in view mode too, because it is read before
    // the field is opened.
    foreach ($this->explanation($theme, $elements) as $line) {
      $lines[] = $indent . $line;
    }

    return implode("\n", $lines);
  }

  /**
   * One row with the word for how the answer came to be at its far edge.
   *
   * The badge is drawn in a column of its own, so the badges down a panel
   * align regardless of the length of each answer. The column's edge depends
   * on the frame and not on any block.
   *
   * The edge is read from the theme, the same width that decides where a card
   * wraps and how wide a scale is drawn. A width measured from the row or
   * taken from the region would be a second value that can differ.
   *
   * @param \DrevOps\PhpTui\Theme\ThemeInterface $theme
   *   The theme.
   * @param \DrevOps\PhpTui\Block\Element\FieldElementsInterface $elements
   *   The same theme, narrowed to the elements a field draws with.
   * @param string $row
   *   The row the badge trails.
   *
   * @return string
   *   The row, unchanged while the badge is empty.
   */
  protected function badged(ThemeInterface $theme, FieldElementsInterface $elements, string $row): string {
    // The badge describes the answer, so it trails the answer and not the
    // label. A row with no answer yet has no badge.
    if ($this->badge === '') {
      return $row;
    }

    return Ansi::alignRight($row, $elements->fieldBadge(' ' . $this->badge . ' '), $theme->contentWidth());
  }

  /**
   * The rows this field draws while it is open.
   *
   * @param \DrevOps\PhpTui\Theme\ThemeInterface $theme
   *   The theme.
   * @param \DrevOps\PhpTui\Block\Element\FieldElementsInterface $elements
   *   The same theme, narrowed to the elements a field draws with.
   * @param string $label
   *   The already-styled label.
   *
   * @return string
   *   The rows.
   */
  protected function openLines(ThemeInterface $theme, FieldElementsInterface $elements, string $label): string {
    $lines = [];
    // Measured from the label as it was drawn, not from its source text: it may
    // carry a help marker and styling, and only its visible width lines the
    // rows up under it.
    $indent = str_repeat(' ', Ansi::width($label) + 2);

    foreach ($this->valueRegion($theme, $elements) as $row) {
      $lines[] = rtrim(($lines === [] ? $label . '  ' : $indent) . $row);
    }

    foreach ($this->explanation($theme, $elements) as $line) {
      $lines[] = $indent . $line;
    }

    $trailer = $this->trailer($elements);

    if ($trailer !== '') {
      $lines[] = $indent . $trailer;
    }

    return implode("\n", $lines);
  }

  /**
   * The line closing an open row: why it was refused, or what it expects.
   *
   * The refusal reason replaces the constraint, so the 2 never appear
   * together. An editor that was given the reason draws it in place of its
   * own expectation, so the line is empty then.
   *
   * @param \DrevOps\PhpTui\Block\Element\FieldElementsInterface $elements
   *   The theme, narrowed to the elements a field draws with.
   *
   * @return string
   *   The line, empty when there is nothing left to say.
   */
  protected function trailer(FieldElementsInterface $elements): string {
    if ($this->refusal !== NULL) {
      return $this->editor?->error() === NULL ? $elements->fieldError($this->refusal) : '';
    }

    return $this->constraint === NULL ? '' : $elements->fieldConstraint($this->constraint);
  }

  /**
   * The rows this field's explanation comes to, as they are drawn.
   *
   * The explanation is secondary to the question it explains, so a theme with
   * no room to spare omits it.
   *
   * @param \DrevOps\PhpTui\Theme\ThemeInterface $theme
   *   The theme.
   * @param \DrevOps\PhpTui\Block\Element\FieldElementsInterface $elements
   *   The same theme, narrowed to the elements a field draws with.
   *
   * @return list<string>
   *   The rows, none when there is nothing to explain or no room to explain it.
   */
  protected function explanation(ThemeInterface $theme, FieldElementsInterface $elements): array {
    if ($this->description === '') {
      return [];
    }

    if ($theme instanceof OccupyCapableInterface && $theme->spacing() === Spacing::Compact) {
      return [];
    }

    $markup = $this->elements($theme, MarkupElementsInterface::class, 'a description');

    return Prose::lines(Translator::t($this->description), $markup, $elements->fieldDescription(...));
  }

  /**
   * What fills the region right of the label while the field is open.
   *
   * @param \DrevOps\PhpTui\Theme\ThemeInterface $theme
   *   The theme.
   * @param \DrevOps\PhpTui\Block\Element\FieldElementsInterface $elements
   *   The same theme, narrowed to the elements a field draws with.
   *
   * @return list<string>
   *   The rows, at least one.
   */
  protected function valueRegion(ThemeInterface $theme, FieldElementsInterface $elements): array {
    // The label and the selector are fixed and only this region changes
    // shape. An open editor draws the whole region.
    if ($this->editor instanceof FieldInterface) {
      return explode("\n", $this->editor->view($theme));
    }

    if ($this->options === []) {
      return [$elements->fieldValue($this->readable($theme, $elements))];
    }

    return array_map(fn(Option $option): string => $this->optionLine($elements, $option), $this->options);
  }

  /**
   * One option as it is drawn.
   *
   * @param \DrevOps\PhpTui\Block\Element\FieldElementsInterface $elements
   *   The theme narrowed to the field elements.
   * @param \DrevOps\PhpTui\Block\Option $option
   *   The option.
   *
   * @return string
   *   The drawn option; the theme's separator mark for a divider.
   */
  protected function optionLine(FieldElementsInterface $elements, Option $option): string {
    if ($option->type === OptionType::Heading) {
      return $elements->fieldCaption($option->label);
    }

    if ($option->type === OptionType::Separator) {
      return $elements->fieldOptionSeparator();
    }

    // The mark records what was picked and the text names it. They are 2
    // elements, so a theme can restyle either alone.
    $chosen = $this->chooses($option);
    $line = $elements->fieldOptionMarker($chosen, !$this->isMultiple) . ' ' . $elements->fieldOption($option->label, $chosen);

    // The disabled reason is drawn beside the option, so a row that cannot be
    // picked reads as a decision and not as a fault.
    return $option->isDisabled && $option->disabledReason !== '' ? $line . ' ' . $elements->fieldOptionNote($option->disabledReason) : $line;
  }

  /**
   * Whether an option is the one picked.
   *
   * @param \DrevOps\PhpTui\Block\Option $option
   *   The option.
   *
   * @return bool
   *   TRUE when the answer being drawn holds its value.
   */
  protected function chooses(Option $option): bool {
    $shown = $this->mode === Mode::Edit ? $this->draft : $this->value;

    if (!is_array($shown)) {
      return is_scalar($shown) && (string) $shown === $option->value;
    }

    foreach ($shown as $item) {
      if (is_scalar($item) && (string) $item === $option->value) {
        return TRUE;
      }
    }

    return FALSE;
  }

  /**
   * The answer as it reads.
   *
   * The held value is formatted for display: a boolean reads as a word, a
   * password is never printed, a rating reads as its scale, and a list reads
   * as 1 run.
   *
   * The settled row and the open region of a field with no rows of its own
   * both use this method, so they draw the same text for 1 answer.
   *
   * @param \DrevOps\PhpTui\Theme\ThemeInterface $theme
   *   The theme.
   * @param \DrevOps\PhpTui\Block\Element\FieldElementsInterface $elements
   *   The same theme, narrowed to the elements a field draws with.
   *
   * @return string
   *   The value, or the draft while one is being typed; newlines separate the
   *   lines an answer that carries them reads as.
   */
  protected function readable(ThemeInterface $theme, FieldElementsInterface $elements): string {
    $shown = $this->mode === Mode::Edit ? $this->draft : $this->value;

    // Unresolved rows are not an absent answer, so a pending loader draws the
    // loading mark and not an empty value.
    if ($this->loader instanceof \Closure) {
      return $elements->fieldLoading();
    }

    // A password is never printed. A mask as long as the answer would reveal
    // its length, so the mask has a fixed length.
    if ($this->fieldType === FieldType::Password) {
      return is_string($shown) && $shown !== '' ? ValueFormatter::mask($elements->fieldMask()) : '';
    }

    // A rating draws its scale in both modes, so the settled row and the open
    // editor show the same thing.
    if ($this->fieldType === FieldType::Rating) {
      return $this->scale($elements, $shown);
    }

    if (is_bool($shown)) {
      return $shown ? Translator::t('yes') : Translator::t('no');
    }

    if (is_array($shown)) {
      return implode($elements->fieldValueSeparator(), array_map(static fn(mixed $part): string => is_scalar($part) ? (string) $part : '', $shown));
    }

    // A carriage return overprints the row from its start and counts toward
    // the width the badge column is measured against. Folding it to the
    // newline the rows split on avoids both.
    return is_scalar($shown) ? str_replace(["\r\n", "\r"], "\n", (string) $shown) : '';
  }

  /**
   * The point a scale is sitting on, drawn as the whole scale.
   *
   * @param \DrevOps\PhpTui\Block\Element\FieldElementsInterface $elements
   *   The theme, narrowed to the elements a field draws with.
   * @param mixed $value
   *   The chosen point.
   *
   * @return string
   *   The drawn scale.
   */
  protected function scale(FieldElementsInterface $elements, mixed $value): string {
    // A declared scale has both its ends, so the fallbacks apply only to one
    // with neither. That scale draws as 1 point and does not break the frame.
    $min = $this->bounds->min ?? 0;
    $point = is_int($value) || is_float($value) ? (int) $value : $min;
    $caption = $this->captions[$point] ?? '';

    return $elements->fieldScale($point, $min, $this->bounds->max ?? 0, $caption === '' ? '' : Translator::t($caption));
  }

}
