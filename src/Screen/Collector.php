<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Screen;

use DrevOps\PhpTui\Answers\Answers;
use DrevOps\PhpTui\Answers\Provenance;
use DrevOps\PhpTui\Block\Field;
use DrevOps\PhpTui\Block\Option;
use DrevOps\PhpTui\Block\Panel;
use DrevOps\PhpTui\Block\Tree;
use DrevOps\PhpTui\CollectException;
use DrevOps\PhpTui\Condition\ConditionInterface;
use DrevOps\PhpTui\Derive\Derive;
use DrevOps\PhpTui\Derive\Deriver;
use DrevOps\PhpTui\Discovery\DiscoverInterface;
use DrevOps\PhpTui\Handler\Context;
use DrevOps\PhpTui\Handler\HandlerRegistry;
use DrevOps\PhpTui\Terminal\Ansi;
use DrevOps\PhpTui\Translation\Translator;

/**
 * Collects a form's answers with no screen at all.
 *
 * 4 capabilities apply here: collecting, constraining, refusing, and depending
 * on another answer. The 14 that do not apply concern drawing. The 4 are the
 * form's meaning and the 14 its appearance, so one declaration serves both
 * paths.
 *
 * No screen, layout or region is built, and neither is any block that only
 * shows. Fields are built without their modes, because there is no cursor to
 * open anything.
 *
 * The paths differ only in where a value comes from. Each field takes the
 * first of a supplied value, a value detected outside the form, a value
 * computed from the others, and its declared default. The set then settles
 * until nothing changes: rows that follow the answers resolve, computed values
 * recompute, conditions decide which fields are present, and fix-ups apply.
 *
 * A supplied value is measured only after the set has settled, because no
 * final state exists to measure it against before that.
 *
 * A condition can decide a whole section as well as a single question. The
 * questions of an absent section are not collected, not refused and not in the
 * result. They re-enter the settling when the condition holds again.
 *
 * @package DrevOps\PhpTui\Screen
 */
final class Collector {

  /**
   * Recomputes derived values until the chains settle.
   */
  protected Deriver $deriver;

  /**
   * What each field's answer-driven rows were last resolved from, and to.
   *
   * The resolver's input is the answers and the rest of the run context. Its
   * rows stay valid while that input is unchanged, so it is called again only
   * when the input changes.
   *
   * The rows are stored beside that input because any caller may write a
   * field's rows. A description that resolves them against its own context
   * invalidates the memo entry.
   *
   * @var array<string,array{answers:array<string,mixed>,run:array{string,bool,string},rows:list<\DrevOps\PhpTui\Block\Option>}>
   */
  protected array $memo = [];

  /**
   * Resolves a field id to the behaviour written once for that kind of answer.
   */
  protected HandlerRegistry $handlers;

  /**
   * Construct a collector.
   *
   * @param \DrevOps\PhpTui\Handler\HandlerRegistry|null $handlers
   *   The registry resolving a field id to the behaviour reusable across every
   *   form that asks for that kind of answer, or NULL when nothing is reused
   *   and each field uses only its own behaviour.
   * @param array<\DrevOps\PhpTui\Builder\Fixup> $fixups
   *   The rules applied once the answers have settled. They belong to the form
   *   and not to any one block, so they are passed beside the tree.
   */
  public function __construct(?HandlerRegistry $handlers = NULL, protected array $fixups = []) {
    $this->handlers = $handlers ?? new HandlerRegistry();
    $this->deriver = new Deriver();
  }

  /**
   * Collect a panel's answers.
   *
   * @param \DrevOps\PhpTui\Block\Panel $panel
   *   The panel to collect, and any panels beneath it.
   * @param array<string,mixed> $supplied
   *   Values supplied for its fields, keyed by field id.
   * @param \DrevOps\PhpTui\Handler\Context|null $context
   *   The run this collection belongs to, or NULL for one that targets no
   *   directory and detects nothing.
   *
   * @return array<string,mixed>
   *   The answers, keyed by field id.
   *
   * @throws \DrevOps\PhpTui\CollectException
   *   When a supplied value is refused. The answers were asked for as a whole,
   *   so one that cannot be taken fails the whole collection.
   */
  public function collect(Panel $panel, array $supplied = [], ?Context $context = NULL): array {
    [$fields, $values, , $active] = $this->fetched($panel, $supplied, $context ?? new Context());

    return $this->activeAnswers($fields, $values, $active);
  }

  /**
   * Collect a panel's answers, each describing the question it answers.
   *
   * The same collection as {@see collect()}, handed back as the self-describing
   * set: every answer carries its provenance and a snapshot of its question, so
   * a summary needs no form configuration to print.
   *
   * @param \DrevOps\PhpTui\Block\Panel $panel
   *   The panel to collect, and any panels beneath it.
   * @param array<string,mixed> $supplied
   *   Values supplied for its fields, keyed by field id.
   * @param \DrevOps\PhpTui\Handler\Context|null $context
   *   The run this collection belongs to, or NULL for one that targets no
   *   directory and detects nothing.
   *
   * @return \DrevOps\PhpTui\Answers\Answers
   *   The answers.
   *
   * @throws \DrevOps\PhpTui\CollectException
   *   When a supplied value is refused. The answers were asked for as a whole,
   *   so one that cannot be taken fails the whole collection.
   */
  public function answers(Panel $panel, array $supplied = [], ?Context $context = NULL): Answers {
    [$fields, $values, $sources, $active] = $this->fetched($panel, $supplied, $context ?? new Context());

    return Answers::forTree($panel, $this->activeAnswers($fields, $values, $active), $this->provenance($fields, $sources, $active));
  }

  /**
   * Fail the collection over a value the form refuses.
   *
   * @param array{string,string}|null $refusal
   *   The field's id and the reason, or NULL when nothing is refused.
   *
   * @throws \DrevOps\PhpTui\CollectException
   *   When there is a refusal to report.
   */
  protected function refuse(?array $refusal): void {
    if ($refusal === NULL) {
      return;
    }

    throw new CollectException(Translator::t('Invalid value for field "@id": @error', [
      '@id' => $refusal[0],
      '@error' => $refusal[1],
    ]));
  }

  /**
   * Resolve every value and where it came from, refusing none of them.
   *
   * The same resolution {@see collect()} runs, without the refusal. A screen
   * reports a value it cannot take on the row holding it, so the call does not
   * fail over one.
   *
   * A field a condition hides keeps the value it settled on, so a condition
   * satisfied later shows a row that already holds its answer.
   *
   * @param \DrevOps\PhpTui\Block\Panel $panel
   *   The panel to resolve, and any panels beneath it.
   * @param array<string,mixed> $supplied
   *   Values supplied for its fields, keyed by field id.
   * @param \DrevOps\PhpTui\Handler\Context|null $context
   *   The run this resolution belongs to, or NULL for one that targets no
   *   directory and detects nothing.
   *
   * @return array{array<string,mixed>,array<string,\DrevOps\PhpTui\Answers\Provenance>,array<string,bool>}
   *   The settled values, how each came to be whether its field is there or
   *   not, and which fields are there.
   */
  public function seed(Panel $panel, array $supplied = [], ?Context $context = NULL): array {
    // No query has run when a form opens, so a value only a query can check is
    // kept.
    $this->forgetQueries($panel);
    [[$fields, $values, $sources, $active]] = $this->settleAdmitted($panel, $supplied, $context ?? new Context(), FALSE);

    // A field a condition hides now can appear later in the session, so the
    // origin of its value is kept too.
    return [$values, $this->provenance($fields, $sources, array_fill_keys(array_keys($active), TRUE)), $active];
  }

  /**
   * Settle a panel again over the answers it now holds.
   *
   * {@see seed()} resolves the state a form opens on, and this resolves the
   * state after an answer is given. The values arrive already resolved, so
   * nothing is looked up, detected or defaulted again.
   *
   * The later stages run as they do in seed(): the rows that follow the
   * answers, the values computed from them, which fields are present, and the
   * fix-ups. A dependent row therefore appears when its condition holds.
   *
   * No value counts as supplied here. A given answer is the live one, so a
   * narrowed row set restates it and does not report it the way a supplied
   * value is reported.
   *
   * @param \DrevOps\PhpTui\Block\Panel $panel
   *   The panel to settle, and any panels beneath it.
   * @param array<string,mixed> $values
   *   The answers as they now stand, keyed by field id.
   * @param array<string,bool> $pinned
   *   The fields whose computed value must not be recomputed, keyed by field
   *   id: the ones somebody answered over the rule that computes them.
   * @param \DrevOps\PhpTui\Handler\Context|null $context
   *   The run this collection belongs to, or NULL for one that targets no
   *   directory and detects nothing.
   *
   * @return array{array<string,mixed>,array<string,bool>}
   *   The settled values, and which fields are there.
   */
  public function resettle(Panel $panel, array $values, array $pinned = [], ?Context $context = NULL): array {
    $fields = Tree::fields($panel);

    [$active, $values] = $this->stabilize($panel, $this->shows($panel, $fields), $fields, $values, $this->ruleMap($fields), $pinned, $context ?? new Context(), []);

    return [$values, $active];
  }

  /**
   * Fetch the rows a panel's own fields are still owed.
   *
   * With no screen the collection fetches every owed set up front. With a
   * screen the fetch runs when a panel is opened, so start-up does not fetch a
   * list in a panel nobody has opened.
   *
   * @param \DrevOps\PhpTui\Block\Panel $panel
   *   The panel being opened; its own rows only, because a panel further in
   *   has not been opened.
   * @param \Closure|null $waiting
   *   An `fn (): void` run once before the first fetch, so a viewer is told
   *   the wait has begun before the screen stops updating.
   *
   * @return bool
   *   Whether anything was owed.
   */
  public function load(Panel $panel, ?\Closure $waiting = NULL): bool {
    $owed = array_values(array_filter($panel->fields(), static fn(Field $field): bool => $field->loader() instanceof \Closure));

    if ($owed === []) {
      return FALSE;
    }

    if ($waiting instanceof \Closure) {
      $waiting();
    }

    $this->loadOptions($owed);

    return TRUE;
  }

  /**
   * The behaviour written once for a field's kind of answer.
   *
   * @param string $id
   *   The field id.
   *
   * @return array{\Closure|null,\Closure|null}
   *   What refuses a value and says why, and what normalizes an accepted one;
   *   either NULL when nothing is reused for that field.
   */
  public function reusable(string $id): array {
    return [$this->handlers->validator($id), $this->handlers->transformer($id)];
  }

  /**
   * Look the supplied values up and report the ones no query found.
   *
   * Every other check on the values must have passed, so a source is never
   * called for a set that is refused anyway. The rows found stay on the fields
   * until {@see \DrevOps\PhpTui\Block\Field::forgetQuery()} drops them.
   *
   * @param list<\DrevOps\PhpTui\Block\Field> $fields
   *   The fields, in declaration order.
   * @param array<string,mixed> $values
   *   The settled values keyed by field id.
   * @param array<string,\DrevOps\PhpTui\Screen\Source> $sources
   *   Where each value came from, keyed by field id; every field has an entry.
   * @param array<string,bool> $active
   *   Which fields are there, keyed by field id.
   *
   * @return array<string,string>
   *   The reason each value is refused, keyed by field id.
   *
   * @throws \DrevOps\PhpTui\CollectException
   *   When a source cannot answer.
   */
  public function queryRefusals(array $fields, array $values, array $sources, array $active): array {
    $this->loadQueryOptions($fields, $values, $sources, $active);
    $refusals = [];

    foreach ($fields as $field) {
      $id = $field->id();

      if (!$field->fetcher() instanceof \Closure || !($active[$id] ?? FALSE) || $sources[$id] !== Source::Input) {
        continue;
      }

      $reason = $field->optionViolation($values[$id]);

      if ($reason !== NULL) {
        $refusals[$id] = $reason;
      }
    }

    return $refusals;
  }

  /**
   * Settle every value, having first fetched the rows anyone is owed.
   *
   * No supplied value reaches a query source before it is checked.
   *
   * @param \DrevOps\PhpTui\Block\Panel $panel
   *   The panel to collect.
   * @param array<string,mixed> $supplied
   *   Values supplied for its fields, keyed by field id.
   * @param \DrevOps\PhpTui\Handler\Context $context
   *   The run this collection belongs to.
   *
   * @return array{list<\DrevOps\PhpTui\Block\Field>,array<string,mixed>,array<string,\DrevOps\PhpTui\Screen\Source>,array<string,bool>}
   *   The fields in declaration order, the settled values, where each value
   *   came from, and which fields are there.
   *
   * @throws \DrevOps\PhpTui\CollectException
   *   When a resolver or a source cannot answer, or a supplied value is
   *   refused.
   */
  protected function fetched(Panel $panel, array $supplied, Context $context): array {
    $this->forgetQueries($panel);

    // No cursor opens a field here, so no loader would otherwise run, and a
    // value cannot be measured against rows that were never loaded.
    foreach (Tree::fields($panel) as $field) {
      $this->loadEarly($panel, $field);
    }

    [[$fields, $values, $sources, $active, $offered], $refusal] = $this->settleAdmitted($panel, $supplied, $context, TRUE);
    $this->refuse($refusal);
    $this->refuse($this->refusal($fields, $values, $sources, $active, $offered));

    foreach ($this->queryRefusals($fields, $values, $sources, $active) as $id => $reason) {
      $this->refuse([(string) $id, $reason]);
    }

    return [$fields, $values, $sources, $active];
  }

  /**
   * Drop the rows an earlier run's queries left on the fields.
   *
   * @param \DrevOps\PhpTui\Block\Panel $panel
   *   The panel being collected.
   */
  protected function forgetQueries(Panel $panel): void {
    foreach (Tree::fields($panel) as $field) {
      $field->forgetQuery();
    }
  }

  /**
   * Settle every value without the hidden ones their fields would refuse.
   *
   * Computed values and closures read hidden answers too, so a refused one is
   * left out and the set settles without it. Leaving a value out can bring its
   * field back. The value is then put back, to be judged as the value of a
   * field that is there.
   *
   * @param \DrevOps\PhpTui\Block\Panel $panel
   *   The panel to collect.
   * @param array<string,mixed> $supplied
   *   Values supplied for its fields, keyed by field id.
   * @param \DrevOps\PhpTui\Handler\Context $context
   *   The run this collection belongs to.
   * @param bool $is_strict
   *   Whether a value that only a query can check is refused.
   *
   * @return array{array{list<\DrevOps\PhpTui\Block\Field>,array<string,mixed>,array<string,\DrevOps\PhpTui\Screen\Source>,array<string,bool>,array<string,mixed>},array{string,string}|null}
   *   What settle() returned, and the field id and reason of a value that hides
   *   its own field and is refused there, or NULL.
   */
  protected function settleAdmitted(Panel $panel, array $supplied, Context $context, bool $is_strict): array {
    $dropped = [];

    // Every round leaves out at least 1 more value, so the loop ends.
    do {
      $settled = $this->settle($panel, array_diff_key($supplied, $dropped), $context);
      $refused = $this->hiddenRefusals($panel, $settled, $is_strict);
      $dropped += $refused;
    } while ($refused !== []);

    $revealed = [];
    $late = [];
    $refusal = NULL;

    // Every further round puts back or leaves out at least 1 more value.
    while (TRUE) {
      $returned = array_filter($dropped, static fn(int|string $id): bool => $settled[3][$id] ?? FALSE, ARRAY_FILTER_USE_KEY);

      if ($returned === [] && $refused === []) {
        break;
      }

      $dropped = array_diff_key($dropped, $returned);
      $revealed += $returned;
      $settled = $this->settle($panel, array_diff_key($supplied, $dropped, $late), $context);
      $refused = $this->hiddenRefusals($panel, $settled, $is_strict);
      $late += $refused;

      // Put back, the value hides its own field again.
      foreach (array_intersect_key($refused, $revealed) as $id => $reason) {
        $refusal ??= [(string) $id, $reason];
      }
    }

    // A value left out for good cannot go unreported on a field that is there.
    foreach ($late as $id => $reason) {
      if ($settled[3][$id] ?? FALSE) {
        $refusal ??= [(string) $id, $reason];
      }
    }

    return [$settled, $refusal];
  }

  /**
   * Load a field's options before its panel is opened.
   *
   * The preparation and the loader each run once, so opening the panel later
   * repeats neither.
   *
   * @param \DrevOps\PhpTui\Block\Panel $root
   *   The panel being collected, which is never entered from another.
   * @param \DrevOps\PhpTui\Block\Field $field
   *   The field.
   */
  protected function loadEarly(Panel $root, Field $field): void {
    if (!$field->loader() instanceof \Closure) {
      return;
    }

    Tree::prepare($root, $field);
    $this->loadOptions([$field]);
  }

  /**
   * The supplied values of absent fields that those fields would refuse.
   *
   * The options of a live query are never fetched for an absent field, so no
   * value supplied for one can be checked.
   *
   * @param \DrevOps\PhpTui\Block\Panel $panel
   *   The panel being collected.
   * @param array{list<\DrevOps\PhpTui\Block\Field>,array<string,mixed>,array<string,\DrevOps\PhpTui\Screen\Source>,array<string,bool>,array<string,mixed>} $settled
   *   What settle() returned.
   * @param bool $is_strict
   *   Whether a value that only a query can check is refused.
   *
   * @return array<string,string>
   *   The reason each value is refused, keyed by field id.
   */
  protected function hiddenRefusals(Panel $panel, array $settled, bool $is_strict): array {
    [$fields, , $sources, $active, $offered] = $settled;
    $refusals = [];

    foreach ($fields as $field) {
      $id = $field->id();
      $value = $offered[$id] ?? NULL;

      if (($active[$id] ?? FALSE) || $sources[$id] !== Source::Input || in_array($value, ['', [], NULL], TRUE)) {
        continue;
      }

      $this->loadEarly($panel, $field);
      $reason = $this->rejects($field, $value, $is_strict || !$field->fetcher() instanceof \Closure);

      if ($reason !== NULL) {
        $refusals[$id] = $reason;
      }
    }

    return $refusals;
  }

  /**
   * Resolve and settle every value, and work out who is there at all.
   *
   * @param \DrevOps\PhpTui\Block\Panel $panel
   *   The panel to collect.
   * @param array<string,mixed> $supplied
   *   Values supplied for its fields, keyed by field id.
   * @param \DrevOps\PhpTui\Handler\Context $context
   *   The run this collection belongs to.
   *
   * @return array{list<\DrevOps\PhpTui\Block\Field>,array<string,mixed>,array<string,\DrevOps\PhpTui\Screen\Source>,array<string,bool>,array<string,mixed>}
   *   The fields in declaration order, the settled values, where each value
   *   came from, which fields are there, and the normalized values before
   *   anything was computed from them.
   */
  protected function settle(Panel $panel, array $supplied, Context $context): array {
    $fields = Tree::fields($panel);

    [$offered, $sources] = $this->resolveAll($panel, $fields, $supplied, $context);
    [$rules, $pinned] = $this->deriveRules($fields, $sources);
    [$active, $values] = $this->stabilize($panel, $this->shows($panel, $fields), $fields, $offered, $rules, $pinned, $context, $this->suppliedFields($sources));

    return [$fields, $values, $sources, $active, $offered];
  }

  /**
   * Whether each row the tree holds only shows something, keyed by id.
   *
   * @param \DrevOps\PhpTui\Block\Panel $panel
   *   The panel being collected.
   * @param list<\DrevOps\PhpTui\Block\Field> $fields
   *   The fields, in declaration order.
   *
   * @return array<string,bool>
   *   TRUE for a row that carries no value, FALSE for one that does.
   */
  protected function shows(Panel $panel, array $fields): array {
    $shows = array_fill_keys(Tree::ids($panel), TRUE);

    foreach ($fields as $field) {
      $shows[$field->id()] = FALSE;
    }

    return $shows;
  }

  /**
   * Resolve each field's initial value and where it came from.
   *
   * A supplied value is normalized before a later field's closure reads it. One
   * of the wrong type reads as NULL there.
   *
   * @param \DrevOps\PhpTui\Block\Panel $panel
   *   The panel being collected.
   * @param list<\DrevOps\PhpTui\Block\Field> $fields
   *   The fields, in declaration order.
   * @param array<string,mixed> $supplied
   *   Values supplied for its fields, keyed by field id.
   * @param \DrevOps\PhpTui\Handler\Context $context
   *   The run this collection belongs to.
   *
   * @return array{array<string,mixed>,array<string,\DrevOps\PhpTui\Screen\Source>}
   *   The values and their sources, each keyed by field id.
   */
  protected function resolveAll(Panel $panel, array $fields, array $supplied, Context $context): array {
    $values = [];
    $sources = [];
    $answers = [];

    foreach ($fields as $field) {
      $resolved = new Context($context->directory, $answers, $context->isUpdate, $context->version);
      [$value, $source] = $this->resolveInitial($panel, $field, $supplied, $resolved);

      if ($source === Source::Input) {
        $value = $this->transformSupplied($field, $value);
      }

      $sources[$field->id()] = $source;
      $values[$field->id()] = $value;
      $answers[$field->id()] = $source === Source::Input && !$field->acceptsValue($value) ? NULL : $value;
    }

    return [$values, $sources];
  }

  /**
   * Resolve one field's initial value and where it came from.
   *
   * @param \DrevOps\PhpTui\Block\Panel $panel
   *   The panel being collected.
   * @param \DrevOps\PhpTui\Block\Field $field
   *   The field.
   * @param array<string,mixed> $supplied
   *   Values supplied for its fields, keyed by field id.
   * @param \DrevOps\PhpTui\Handler\Context $context
   *   The run this collection belongs to.
   *
   * @return array{mixed,\DrevOps\PhpTui\Screen\Source}
   *   The value and its source.
   */
  protected function resolveInitial(Panel $panel, Field $field, array $supplied, Context $context): array {
    // Environment values, JSON payloads and computed defaults bypass
    // Field::default(), so they are filtered here instead.
    if (array_key_exists($field->id(), $supplied)) {
      return [Ansi::sanitizeValue($supplied[$field->id()]), Source::Input];
    }

    if ($context->isUpdate) {
      $detected = $this->discoverValue($field, $context);

      // A session leaves a loader unrun until its panel opens, and a detected
      // value can be measured only against loaded options.
      if ($detected !== NULL) {
        $this->loadEarly($panel, $field);
      }

      if ($detected !== NULL && $this->acceptsDetected($field, $detected)) {
        return [$field->normalizeValue($detected), Source::Detected];
      }
    }

    $default = $field->declaredValue();
    $value = Ansi::sanitizeValue($default instanceof \Closure ? $default($context) : $default);

    return [$field->dropDisabled($value), Source::Default];
  }

  /**
   * Detect a value that already exists outside the form.
   *
   * @param \DrevOps\PhpTui\Block\Field $field
   *   The field.
   * @param \DrevOps\PhpTui\Handler\Context $context
   *   The run this collection belongs to.
   *
   * @return mixed
   *   The detected value, or NULL when nothing detects one.
   */
  protected function discoverValue(Field $field, Context $context): mixed {
    $discover = $field->discovery();

    // Filter before the value is matched against the field's options, so the
    // matched text and the drawn text are identical.
    if ($discover instanceof DiscoverInterface) {
      return Ansi::sanitizeValue($discover->discover($context->directory));
    }

    if ($discover instanceof \Closure) {
      return Ansi::sanitizeValue($discover($context));
    }

    return NULL;
  }

  /**
   * Whether a detected value is safe to adopt.
   *
   * Detected values come from arbitrary files, not from the declaration, so
   * one the field would refuse falls back to the default.
   *
   * @param \DrevOps\PhpTui\Block\Field $field
   *   The field.
   * @param mixed $value
   *   The detected value.
   *
   * @return bool
   *   TRUE when the field would take it.
   */
  protected function acceptsDetected(Field $field, mixed $value): bool {
    // The field's own validator is not called: it judges supplied values, and
    // a detected value was not supplied.
    return $field->acceptsValue($value)
      && $field->requiredViolation($value) === NULL
      && $field->boundsViolation($value) === NULL
      && $field->pickerViolation($value) === NULL
      && $field->templateViolation($value) === NULL
      && $field->optionViolation($value) === NULL;
  }

  /**
   * Normalize a supplied value, so every later stage sees a settled one.
   *
   * Normalization happens before the set settles: conditions, computed values
   * and fix-ups must read the normalized value (a trimmed string, say) rather
   * than the raw one. Only supplied values are normalized - a default and a
   * computed value are the form's own, and a detected one was measured when it
   * was detected.
   *
   * @param \DrevOps\PhpTui\Block\Field $field
   *   The field.
   * @param mixed $value
   *   The supplied value.
   *
   * @return mixed
   *   The normalized value.
   */
  protected function transformSupplied(Field $field, mixed $value): mixed {
    $transform = $field->transformer() ?? $this->handlers->transformer($field->id());
    $value = $field->normalizeValue($value);

    // A transform expects the field's own type, and a value of any other is
    // refused as it stands.
    if ($transform instanceof \Closure && $field->acceptsValue($value)) {
      return $field->normalizeValue(Ansi::sanitizeValue($transform($value)));
    }

    return $value;
  }

  /**
   * The rules computing values, and the fields whose value is pinned.
   *
   * @param list<\DrevOps\PhpTui\Block\Field> $fields
   *   The fields, in declaration order.
   * @param array<string,\DrevOps\PhpTui\Screen\Source> $sources
   *   Where each value came from, keyed by field id.
   *
   * @return array{array<string,\DrevOps\PhpTui\Derive\Derive>,array<string,bool>}
   *   The rules and the pinned map, each keyed by field id.
   */
  protected function deriveRules(array $fields, array $sources): array {
    $rules = $this->ruleMap($fields);
    $pinned = [];

    foreach (array_keys($rules) as $id) {
      $pinned[$id] = in_array($sources[$id], [Source::Input, Source::Detected], TRUE);
    }

    return [$rules, $pinned];
  }

  /**
   * The rules computing a value, keyed by the field each computes.
   *
   * @param list<\DrevOps\PhpTui\Block\Field> $fields
   *   The fields, in declaration order.
   *
   * @return array<string,\DrevOps\PhpTui\Derive\Derive>
   *   The rules.
   */
  protected function ruleMap(array $fields): array {
    $rules = [];

    foreach ($fields as $field) {
      $derive = $field->derivation();

      if ($derive instanceof Derive) {
        $rules[$field->id()] = $derive;
      }
    }

    return $rules;
  }

  /**
   * The fields whose value was supplied, keyed by field id.
   *
   * @param array<string,\DrevOps\PhpTui\Screen\Source> $sources
   *   Where each value came from, keyed by field id.
   *
   * @return array<string,bool>
   *   TRUE for each field somebody answered.
   */
  protected function suppliedFields(array $sources): array {
    return array_map(static fn(Source $source): bool => $source === Source::Input, $sources);
  }

  /**
   * Settle computed values, who is there at all, and the fix-ups.
   *
   * @param \DrevOps\PhpTui\Block\Panel $panel
   *   The panel being collected.
   * @param array<string,bool> $shows
   *   Whether each row the tree holds only shows something, keyed by id.
   * @param list<\DrevOps\PhpTui\Block\Field> $fields
   *   The fields, in declaration order.
   * @param array<string,mixed> $values
   *   The resolved values keyed by field id.
   * @param array<string,\DrevOps\PhpTui\Derive\Derive> $rules
   *   The rules computing a value, keyed by field id.
   * @param array<string,bool> $pinned
   *   The fields whose value must not be recomputed, keyed by field id.
   * @param \DrevOps\PhpTui\Handler\Context $context
   *   The run this collection belongs to.
   * @param array<string,bool> $supplied
   *   The fields whose value was supplied, keyed by field id.
   *
   * @return array{array<string,bool>,array<string,mixed>}
   *   Which fields are there, and the settled values.
   */
  protected function stabilize(Panel $panel, array $shows, array $fields, array $values, array $rules, array $pinned, Context $context, array $supplied): array {
    $active = [];

    foreach ($fields as $field) {
      $active[$field->id()] = TRUE;
    }

    // A settled state returns below, so the bound only guards a set that
    // never settles. Field-count passes cover the longest chain, plus 2 for
    // the interplay between which fields are present and what the fix-ups
    // then write.
    // Restating a value against its rows, and resolving the rows that follow
    // it, each take a pass of their own, so the count is tripled.
    $limit = 3 * count($fields) + 2;
    $active = $this->present($panel, $fields, $this->deriver->derive($rules, $values, $pinned), $active, $limit);

    for ($pass = 0; $pass <= $limit; $pass++) {
      $before = $values;
      // Rows resolve first: a set that follows the answers decides what the
      // conditions below then see, and what a value is still allowed to be.
      $values = $this->resolveOptions($fields, $values, $active, $context, $supplied);

      $derived = $this->deriver->derive($rules, $values, $pinned);

      $next_active = [];
      $answers = $this->activeAnswers($fields, $derived, $active);
      // Whether a field is asked depends on the field and on the sections
      // holding it, so both are resolved in 1 call.
      $within = Tree::within($panel, $answers);

      foreach ($fields as $field) {
        $next_active[$field->id()] = $within[spl_object_id($field)] ?? TRUE;
      }

      $next_values = $this->applyFixups($shows, $derived, $this->activeAnswers($fields, $derived, $next_active));

      // Rows resolved before a value was restated can follow the old value.
      if ($next_active === $active && $next_values === $values && $values === $before) {
        return [$active, $values];
      }

      $active = $next_active;
      $values = $next_values;
    }

    return [$active, $values];
  }

  /**
   * Which fields are there, before any rule writes a value.
   *
   * A hidden answer must not decide what a fix-up or a resolver writes to
   * another field, so presence settles first.
   *
   * @param \DrevOps\PhpTui\Block\Panel $panel
   *   The panel being collected.
   * @param list<\DrevOps\PhpTui\Block\Field> $fields
   *   The fields, in declaration order.
   * @param array<string,mixed> $values
   *   The values keyed by field id, computed ones included.
   * @param array<string,bool> $all
   *   Every field marked as there, keyed by field id.
   * @param int $limit
   *   The number of passes after which presence counts as not settling.
   *
   * @return array<string,bool>
   *   Which fields are there, or $all when the conditions never settle.
   */
  protected function present(Panel $panel, array $fields, array $values, array $all, int $limit): array {
    $active = $all;

    for ($pass = 0; $pass <= $limit; $pass++) {
      $within = Tree::within($panel, $this->activeAnswers($fields, $values, $active));
      $next = [];

      foreach ($fields as $field) {
        $next[$field->id()] = $within[spl_object_id($field)] ?? TRUE;
      }

      if ($next === $active) {
        return $active;
      }

      $active = $next;
    }

    return $all;
  }

  /**
   * Resolve each field's rows once, replacing the loader that owed them.
   *
   * @param list<\DrevOps\PhpTui\Block\Field> $fields
   *   The fields, in declaration order.
   */
  protected function loadOptions(array $fields): void {
    foreach ($fields as $field) {
      $loader = $field->loader();

      if ($loader instanceof \Closure) {
        $field->settle($loader());
      }
    }
  }

  /**
   * Resolve every answer-driven row set, and restate the values against it.
   *
   * A resolver reads the answers, so it runs again when they change and is
   * skipped when they have not. A settling pass that alters nothing calls no
   * resolver.
   *
   * The resolved set then decides the field's value: one no longer offered is
   * dropped, a ranking is completed and a toggle falls back. The answers
   * therefore never name a row that is not offered. A supplied value is left
   * unchanged, so the refusal reports it.
   *
   * @param list<\DrevOps\PhpTui\Block\Field> $fields
   *   The fields, in declaration order.
   * @param array<string,mixed> $values
   *   The current values keyed by field id.
   * @param array<string,bool> $active
   *   Which fields are there, keyed by field id.
   * @param \DrevOps\PhpTui\Handler\Context $context
   *   The run this collection belongs to.
   * @param array<string,bool> $supplied
   *   The fields whose value was supplied, keyed by field id.
   *
   * @return array<string,mixed>
   *   The values, restated against the resolved rows.
   *
   * @throws \DrevOps\PhpTui\CollectException
   *   When a resolver cannot answer.
   */
  protected function resolveOptions(array $fields, array $values, array $active, Context $context, array $supplied): array {
    $answers = $this->activeAnswers($fields, $values, $active);
    $resolved = new Context($context->directory, $answers, $context->isUpdate, $context->version);

    // $run holds the rest of the resolver's input, so a run against another
    // directory, or one that detects existing values, misses the first run's
    // memo.
    $run = [$context->directory, $context->isUpdate, $context->version];

    foreach ($fields as $field) {
      $resolver = $field->resolver();

      if (!$resolver instanceof \Closure) {
        continue;
      }

      $memo = $this->memo[$field->id()] ?? NULL;

      if ($memo !== NULL && $memo['answers'] === $answers && $memo['run'] === $run && $memo['rows'] === $field->optionsList()) {
        continue;
      }

      try {
        $field->settle($resolver($resolved));
      }
      catch (\Throwable $throwable) {
        throw $this->optionsError($field, $throwable);
      }

      $this->memo[$field->id()] = ['answers' => $answers, 'run' => $run, 'rows' => $field->optionsList()];

      if ($supplied[$field->id()] ?? FALSE) {
        continue;
      }

      $values[$field->id()] = $field->reconcileValue($values[$field->id()] ?? NULL);
    }

    return $values;
  }

  /**
   * Look each supplied value up against the query that would find it.
   *
   * A query source describes a candidate set too large or too remote to hold,
   * so a value can be measured only against the result of a query. With no
   * screen nothing is typed, so the supplied value is used as the query. A
   * value no query can produce is therefore caught.
   *
   * Only a field whose rows form a closed set is queried. A suggest field's
   * candidates are hints, so its value is measured against them in neither
   * path. A field with no value is skipped, and so is a supplied value of the
   * wrong shape or count, which is refused without a lookup. The field's
   * minimum query length does not apply, because it throttles typing and not a
   * single lookup.
   *
   * The source reads only the answers of the fields that are there. A supplied
   * list is refused at its first unknown item, so the items after it are not
   * looked up.
   *
   * @param list<\DrevOps\PhpTui\Block\Field> $fields
   *   The fields, in declaration order.
   * @param array<string,mixed> $values
   *   The settled values keyed by field id.
   * @param array<string,\DrevOps\PhpTui\Screen\Source> $sources
   *   Where each value came from, keyed by field id.
   * @param array<string,bool> $active
   *   Which fields are there, keyed by field id.
   *
   * @throws \DrevOps\PhpTui\CollectException
   *   When a source cannot answer.
   */
  protected function loadQueryOptions(array $fields, array $values, array $sources, array $active): void {
    $answers = $this->activeAnswers($fields, $values, $active);

    foreach ($fields as $field) {
      $source = $field->fetcher();

      if (!$source instanceof \Closure) {
        continue;
      }

      if (!$field->type()->isConstrainedToOptions()) {
        continue;
      }

      if (!($active[$field->id()] ?? FALSE)) {
        continue;
      }

      $value = $values[$field->id()] ?? NULL;

      if ($sources[$field->id()] === Source::Input && (!$field->acceptsValue($value) || $field->boundsViolation($value) !== NULL)) {
        continue;
      }

      $rows = [];

      foreach ($this->queriesFor($field, $value) as $query) {
        try {
          $resolved = Option::resolved($source($query, $answers));
        }
        catch (\Throwable $throwable) {
          // On screen a source that cannot answer degrades to a message in the
          // field, but with no screen there is nobody to retype the query, so
          // the collection fails instead.
          throw $this->optionsError($field, $throwable);
        }

        foreach ($resolved as $row) {
          $rows[$row->value] = $row->label;
        }

        if ($sources[$field->id()] === Source::Input && !array_key_exists($query, $rows)) {
          break;
        }
      }

      $field->settleQuery($rows);
    }
  }

  /**
   * The queries that look a field's supplied value up, one per item.
   *
   * @param \DrevOps\PhpTui\Block\Field $field
   *   The field.
   * @param mixed $value
   *   The settled value.
   *
   * @return list<string>
   *   The non-empty queries; empty when there is nothing to look up.
   */
  protected function queriesFor(Field $field, mixed $value): array {
    $items = $field->isCollectingList() ? $value : [is_scalar($value) ? (string) $value : ''];
    $queries = [];

    foreach (is_array($items) ? $items : [] as $item) {
      if (is_string($item) && $item !== '') {
        $queries[] = $item;
      }
    }

    return array_values(array_unique($queries));
  }

  /**
   * The error for consumer row code that could not answer.
   *
   * @param \DrevOps\PhpTui\Block\Field $field
   *   The field whose rows were being resolved.
   * @param \Throwable $throwable
   *   What the consumer code threw.
   *
   * @return \DrevOps\PhpTui\CollectException
   *   The error naming the field.
   */
  protected function optionsError(Field $field, \Throwable $throwable): CollectException {
    // Consumer code decides the exception type, and a code can be a string
    // (a database driver's SQLSTATE), so it is cast to int.
    return new CollectException(Translator::t('Could not load options for field "@id": @error', [
      '@id' => $field->id(),
      '@error' => Ansi::sanitize($throwable->getMessage()),
    ]), (int) $throwable->getCode(), $throwable);
  }

  /**
   * Apply the rules that write a value once the answers have settled.
   *
   * @param array<string,bool> $shows
   *   Whether each row the tree holds only shows something, keyed by id.
   * @param array<string,mixed> $values
   *   The current values keyed by field id.
   * @param array<string,mixed> $answers
   *   The answers the guards are measured against.
   *
   * @return array<string,mixed>
   *   The values after the rules.
   */
  protected function applyFixups(array $shows, array $values, array $answers): array {
    foreach ($this->fixups as $fixup) {
      if ($fixup->when instanceof ConditionInterface && !$fixup->when->matches($answers)) {
        continue;
      }

      // A row that only shows carries no value, so a rule can neither write to
      // one nor copy from one - reading a note's absent value would write NULL
      // over the target's settled value. A mistargeted rule is ignored.
      if ($shows[$fixup->set] ?? FALSE) {
        continue;
      }

      if ($shows[$fixup->from] ?? FALSE) {
        continue;
      }

      $values[$fixup->set] = $fixup->from !== '' ? ($values[$fixup->from] ?? NULL) : $fixup->to;
    }

    return $values;
  }

  /**
   * The first supplied value the form refuses, and why.
   *
   * Only supplied values are measured: a default and a computed value are the
   * form's own, and a detected one was measured when it was detected.
   *
   * A fix-up can replace a supplied value after another field read it, so the
   * value as it was supplied is measured too. The options of a field that
   * follows the answers can differ from the ones that value was given for, so
   * they are not checked for it.
   *
   * The options of a queried field are checked by queryRefusals(), once they
   * are fetched.
   *
   * @param list<\DrevOps\PhpTui\Block\Field> $fields
   *   The fields, in declaration order.
   * @param array<string,mixed> $values
   *   The settled values keyed by field id.
   * @param array<string,\DrevOps\PhpTui\Screen\Source> $sources
   *   Where each value came from, keyed by field id.
   * @param array<string,bool> $active
   *   Which fields are there, keyed by field id.
   * @param array<string,mixed> $offered
   *   The normalized values before anything was computed from them, keyed by
   *   field id.
   *
   * @return array{string,string}|null
   *   The field's id and the reason, or NULL when nothing is refused.
   */
  protected function refusal(array $fields, array $values, array $sources, array $active, array $offered): ?array {
    foreach ($fields as $field) {
      $id = $field->id();

      if (!($active[$id] ?? FALSE) || ($sources[$id] ?? NULL) !== Source::Input) {
        continue;
      }

      $reason = $this->rejects($field, $values[$id], !$field->fetcher() instanceof \Closure);

      if ($reason === NULL && $offered[$id] !== $values[$id] && !in_array($offered[$id], ['', [], NULL], TRUE)) {
        $reason = $this->rejects($field, $offered[$id], !$field->isDynamicOptions());
      }

      if ($reason !== NULL) {
        return [$id, $reason];
      }
    }

    return NULL;
  }

  /**
   * The reason a field refuses a value, or NULL when it takes it.
   *
   * Emptiness is checked first, so a required field reports a missing value
   * and NULL is not reported as a wrong shape. The shape check follows, so the
   * later checks measure a value of the kind the field collects.
   *
   * @param \DrevOps\PhpTui\Block\Field $field
   *   The field.
   * @param mixed $value
   *   The value.
   * @param bool $is_option_checked
   *   Whether the value is checked against the field's options.
   *
   * @return string|null
   *   The reason, or NULL when nothing refuses it.
   */
  protected function rejects(Field $field, mixed $value, bool $is_option_checked = TRUE): ?string {
    $missing = $field->requiredViolation($value);

    if ($missing !== NULL) {
      return $missing;
    }

    if (!$field->acceptsValue($value)) {
      return Translator::t('must be @constraint.', ['@constraint' => $field->valueType()]);
    }

    $validator = $this->handlers->validator($field->id());

    return $is_option_checked ? $field->refuses($value, $validator) : $field->declaredViolation($value, $validator);
  }

  /**
   * The values of the fields that are there, in declaration order.
   *
   * @param list<\DrevOps\PhpTui\Block\Field> $fields
   *   The fields, in declaration order.
   * @param array<string,mixed> $values
   *   The current values keyed by field id.
   * @param array<string,bool> $active
   *   Which fields are there, keyed by field id.
   *
   * @return array<string,mixed>
   *   The answers.
   */
  protected function activeAnswers(array $fields, array $values, array $active): array {
    $answers = [];

    foreach ($fields as $field) {
      if ($active[$field->id()] ?? FALSE) {
        $answers[$field->id()] = $values[$field->id()] ?? NULL;
      }
    }

    return $answers;
  }

  /**
   * How each answer came to be, keyed by field id.
   *
   * @param list<\DrevOps\PhpTui\Block\Field> $fields
   *   The fields, in declaration order.
   * @param array<string,\DrevOps\PhpTui\Screen\Source> $sources
   *   Where each value came from, keyed by field id.
   * @param array<string,bool> $active
   *   Which fields are there, keyed by field id.
   *
   * @return array<string,\DrevOps\PhpTui\Answers\Provenance>
   *   The provenance of each answer.
   */
  protected function provenance(array $fields, array $sources, array $active): array {
    $provenance = [];

    foreach ($fields as $field) {
      if (!($active[$field->id()] ?? FALSE)) {
        continue;
      }

      $source = $sources[$field->id()];
      $derived = $field->derivation() instanceof Derive;

      $provenance[$field->id()] = match (TRUE) {
        $source === Source::Detected => Provenance::Detected,
        $derived && $source === Source::Input => Provenance::Override,
        $derived => Provenance::Derived,
        $source === Source::Input => Provenance::Edited,
        default => Provenance::Default,
      };
    }

    return $provenance;
  }

}
