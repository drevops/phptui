<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Builder;

use DrevOps\PhpTui\Block\Buttons;
use DrevOps\PhpTui\Block\Capability\DependCapableInterface;
use DrevOps\PhpTui\Block\Field;
use DrevOps\PhpTui\Block\FieldType;
use DrevOps\PhpTui\Block\Option;
use DrevOps\PhpTui\Block\Panel;
use DrevOps\PhpTui\Block\Template;
use DrevOps\PhpTui\Block\Tree;
use DrevOps\PhpTui\Condition\ConditionInterface;
use DrevOps\PhpTui\FormException;
use DrevOps\PhpTui\Screen\Layout\GridLayout;
use DrevOps\PhpTui\Screen\Layout\PanelLayout;
use DrevOps\PhpTui\Screen\Layout\RegionName;
use DrevOps\PhpTui\Translation\Translator;

/**
 * A fluent builder declaring a form: its panels, fields and own chrome.
 *
 * Declares only what belongs to a specific questionnaire - its title, panels
 * and fields, its start banner and submit/cancel buttons, its fix-ups and
 * env-variable prefix. The global TUI runtime (theme, key bindings, colour,
 * language) is configured on the {@see \DrevOps\PhpTui\Tui} facade, not here.
 *
 * A panel is named as every block is: it is declared by the title it draws,
 * and the id it answers to is derived from that title unless one is declared
 * after it. {@see \DrevOps\PhpTui\Builder\Name} holds the rule.
 *
 * @package DrevOps\PhpTui\Builder
 */
final class Form {

  /**
   * The start banner (logo).
   */
  protected string $banner = '';

  /**
   * Whether the interactive TUI shows submit and cancel buttons.
   */
  protected bool $isButtonsShown = TRUE;

  /**
   * The submit button label.
   */
  protected string $submitLabel = 'Submit';

  /**
   * The cancel button label.
   */
  protected string $cancelLabel = 'Cancel';

  /**
   * The prefix namespacing per-question env-variable overrides.
   */
  protected string $envPrefix = '';

  /**
   * The post-settle fix-up rules.
   *
   * @var list<\DrevOps\PhpTui\Builder\Fixup>
   */
  protected array $fixups = [];

  /**
   * The top-level panel builders, in declaration order.
   *
   * @var list<\DrevOps\PhpTui\Builder\PanelBuilder>
   */
  protected array $panels = [];

  /**
   * The grid arranging the top-level panels, once one is declared.
   */
  protected ?GridLayout $layout = NULL;

  /**
   * The root panel holding every declared panel, once the form is finished.
   */
  protected ?Panel $root = NULL;

  /**
   * Construct a form builder.
   *
   * @param string $title
   *   The application title.
   */
  protected function __construct(protected string $title) {
  }

  /**
   * Create a form builder.
   *
   * @param string $title
   *   The application title.
   *
   * @return self
   *   The builder.
   */
  public static function create(string $title): self {
    return new self($title);
  }

  /**
   * Set the start banner.
   *
   * @param string $banner
   *   The banner (logo).
   *
   * @return $this
   *   The builder.
   */
  public function banner(string $banner): static {
    $this->banner = $banner;

    return $this;
  }

  /**
   * Configure the submit and cancel buttons.
   *
   * @param bool $show
   *   Whether to show the buttons.
   * @param string $submit_label
   *   The submit button label.
   * @param string $cancel_label
   *   The cancel button label.
   *
   * @return $this
   *   The builder.
   *
   * @throws \DrevOps\PhpTui\FormException
   *   When the form's tree has already been built.
   */
  public function buttons(bool $show, string $submit_label = 'Submit', string $cancel_label = 'Cancel'): static {
    $this->assertUnbuilt(Translator::t('its buttons'));

    $this->isButtonsShown = $show;
    $this->submitLabel = $submit_label;
    $this->cancelLabel = $cancel_label;

    return $this;
  }

  /**
   * Set the prefix namespacing per-question env-variable overrides.
   *
   * @param string $prefix
   *   The env-variable prefix (e.g. "MYAPP_"); empty for the facade default.
   *
   * @return $this
   *   The builder.
   */
  public function envPrefix(string $prefix): static {
    $this->envPrefix = $prefix;

    return $this;
  }

  /**
   * Add a post-settle fix-up rule.
   *
   * @param \DrevOps\PhpTui\Builder\Fixup $fixup
   *   The fix-up, evaluated once the answers have settled.
   *
   * @return $this
   *   The builder.
   */
  public function fixup(Fixup $fixup): static {
    $this->fixups[] = $fixup;

    return $this;
  }

  /**
   * Add a top-level panel.
   *
   * @param string $title
   *   The panel title.
   * @param string|\Closure $id
   *   The id it answers to, or the callback when the id is derived from the
   *   title.
   * @param \Closure|null $build
   *   The callback receiving the panel builder.
   *
   * @return $this
   *   The builder.
   *
   * @throws \DrevOps\PhpTui\FormException
   *   When the form's tree has already been built, or no callback is given to
   *   build the panel with.
   */
  public function panel(string $title, string|\Closure $id, ?\Closure $build = NULL): static {
    $this->assertUnbuilt(Translator::t('a panel'));

    [$id, $build] = Name::panel($title, $id, $build);

    $panel = new PanelBuilder($id, $title);
    $build($panel);
    $this->panels[] = $panel;

    return $this;
  }

  /**
   * Arrange the top-level panels as a grid of side-by-side columns.
   *
   * Each argument declares 1 visual row and names how many panels sit side
   * by side in it; the panels fill the rows in declaration order. Mirrors
   * {@see \DrevOps\PhpTui\Builder\PanelBuilder::layout()}, which arranges a
   * drilled-in panel's own children.
   *
   * @param int ...$rows
   *   The panel count of each visual row, top to bottom.
   *
   * @return $this
   *   The builder.
   *
   * @throws \DrevOps\PhpTui\FormException
   *   When the form's tree has already been built, or a visual row holds fewer
   *   than 1 panel.
   */
  public function layout(int ...$rows): static {
    $this->assertUnbuilt(Translator::t('a layout'));

    $this->layout = new GridLayout(...$rows);

    return $this;
  }

  /**
   * The block tree this form declares.
   *
   * Every panel is a child of one root, so the whole declaration is reachable
   * from a single block - the panel a screen starts in, and the one headless
   * collection traverses. The tree is built once; later calls return the same
   * instance.
   *
   * @return \DrevOps\PhpTui\Block\Panel
   *   The root panel, carrying the form's own name.
   *
   * @throws \DrevOps\PhpTui\FormException
   *   When a declaration contradicts itself.
   */
  public function root(): Panel {
    if ($this->root instanceof Panel) {
      return $this->root;
    }

    $this->layout?->assertDeals(count($this->panels), $this->title);

    // The root is the form itself rather than a declared panel, so its id is
    // the form's title.
    $root = (new Panel($this->title, $this->title))->layout($this->layout ?? new PanelLayout());
    $root->buttons(new Buttons($this->isButtonsShown, $this->submitLabel, $this->cancelLabel));

    foreach ($this->panels as $index => $panel) {
      $panel->seal();
      // A grid draws each panel in a window of its own, and a window is a
      // region, so each panel is placed in the window at its index.
      $root->named($this->layout instanceof GridLayout ? $this->layout->windows()[$index] : RegionName::Content->value)->add($panel->block());
    }

    $this->assertUniqueFieldIds($root);
    $this->assertFieldSurfaces($root);
    $this->assertOptionSources($root);
    $this->assertToggleOptions($root);
    $this->assertReorderOptions($root);
    $this->assertTemplateShapes($root);
    $this->assertModalPanels($root);

    $this->nestConditionals($root);

    return $this->root = $root;
  }

  /**
   * The start banner this form opens on.
   *
   * @return string
   *   The banner, empty when it opens straight onto the first frame.
   */
  public function bannerText(): string {
    return $this->banner;
  }

  /**
   * The prefix namespacing this form's per-question env-variable overrides.
   *
   * @return string
   *   The prefix, empty when the facade default stands.
   */
  public function envPrefixText(): string {
    return $this->envPrefix;
  }

  /**
   * The rules this form applies once its answers have settled.
   *
   * @return list<\DrevOps\PhpTui\Builder\Fixup>
   *   The rules, in declaration order.
   */
  public function fixups(): array {
    return $this->fixups;
  }

  /**
   * Assert that the tree has not been built yet.
   *
   * The tree is built once and reused, so a declaration arriving after the
   * build would never reach it; the form throws instead of dropping it.
   *
   * @param string $declaration
   *   What is being declared, as a translated fragment naming it.
   *
   * @throws \DrevOps\PhpTui\FormException
   *   When the tree has already been built.
   */
  protected function assertUnbuilt(string $declaration): void {
    if ($this->root instanceof Panel) {
      throw new FormException(Translator::t('Form "@title" declares @declaration after its tree was built; declare every panel before the form is collected or its tree is read.', [
        '@title' => $this->title,
        '@declaration' => $declaration,
      ]));
    }
  }

  /**
   * Assert that every field id is unique across the panel tree.
   *
   * @param \DrevOps\PhpTui\Block\Panel $root
   *   The root panel holding every declared panel.
   *
   * @throws \DrevOps\PhpTui\FormException
   *   When 2 fields share an id.
   */
  protected function assertUniqueFieldIds(Panel $root): void {
    $seen = [];

    foreach (Tree::ids($root) as $id) {
      if (isset($seen[$id])) {
        throw new FormException(Translator::t('Duplicate field id "@id".', [
          '@id' => $id,
        ]));
      }

      $seen[$id] = TRUE;
    }
  }

  /**
   * Set the nesting depth of every conditionally visible block.
   *
   * A rule may name a field on any panel, and a section's rule covers the
   * blocks it holds. A block's depth therefore depends on the whole form, so
   * it is computed after every panel is placed.
   *
   * @param \DrevOps\PhpTui\Block\Panel $root
   *   The root panel holding every declared panel.
   */
  protected function nestConditionals(Panel $root): void {
    $holders = [];
    $blocks = $this->conditionals($root, $holders);
    $by_id = [];

    foreach (Tree::fields($root) as $field) {
      $by_id[$field->id()] = $field;
    }

    $resolved = [];

    foreach ($blocks as $block) {
      $block->nest($this->nesting($block, $holders, $by_id, $resolved, []));
    }
  }

  /**
   * Every block a condition can hide, and the panel holding each.
   *
   * @param \DrevOps\PhpTui\Block\Panel $panel
   *   The panel to walk.
   * @param array<int,\DrevOps\PhpTui\Block\Panel> $holders
   *   The section each block sits in, keyed by the block's object id,
   *   populated as the walk proceeds.
   *
   * @return list<\DrevOps\PhpTui\Block\Capability\DependCapableInterface>
   *   The blocks, in declaration order.
   */
  protected function conditionals(Panel $panel, array &$holders): array {
    $blocks = [];

    foreach ($panel->blocks() as $block) {
      if (!$block instanceof DependCapableInterface) {
        continue;
      }

      $holders[spl_object_id($block)] = $panel;
      $blocks[] = $block;

      if ($block instanceof Panel) {
        $blocks = [...$blocks, ...$this->conditionals($block, $holders)];
      }
    }

    return $blocks;
  }

  /**
   * The nesting depth of 1 block: 1 step per rule in the chain to it.
   *
   * The chain includes the sections as well as the rules: a section gated by
   * a rule adds 1 step to every block it holds, and a block with a rule of
   * its own adds another.
   *
   * Measured by object rather than by id, because a section and a row it
   * holds may share the same id.
   *
   * @param \DrevOps\PhpTui\Block\Capability\DependCapableInterface $block
   *   The block to measure.
   * @param array<int,\DrevOps\PhpTui\Block\Panel> $holders
   *   The section each block sits in, keyed by the block's object id.
   * @param array<string,\DrevOps\PhpTui\Block\Field> $by_id
   *   Every field in the form, keyed by id.
   * @param array<int,int> $resolved
   *   The depths measured so far, so a block named by several rules is walked
   *   once.
   * @param array<int,bool> $walking
   *   The blocks on the current walk, keyed by object id.
   *
   * @return int
   *   The depth.
   */
  protected function nesting(DependCapableInterface $block, array $holders, array $by_id, array &$resolved, array $walking): int {
    $at = spl_object_id($block);

    if (array_key_exists($at, $resolved)) {
      return $resolved[$at];
    }

    // A reference back to a block already on the walk closes a cycle. A
    // cyclic rule has no stable depth, so the back edge contributes nothing
    // and the recursion stops.
    if (isset($walking[$at])) {
      return 0;
    }

    $walking[$at] = TRUE;
    $holder = $holders[$at] ?? NULL;
    $base = $holder instanceof Panel ? $this->nesting($holder, $holders, $by_id, $resolved, $walking) : 0;

    // A closure rule names no field, so nothing is known about what it
    // depends on and the block takes its section's depth.
    if (!$block->condition() instanceof ConditionInterface) {
      return $resolved[$at] = $base;
    }

    $deepest = $base;

    foreach ($block->condition()->fields() as $id) {
      if (isset($by_id[$id])) {
        $deepest = max($deepest, $this->nesting($by_id[$id], $holders, $by_id, $resolved, $walking));
      }
    }

    return $resolved[$at] = $deepest + 1;
  }

  /**
   * Assert that nothing is declared on a field that never draws it.
   *
   * @param \DrevOps\PhpTui\Block\Panel $root
   *   The root panel holding every declared panel.
   *
   * @throws \DrevOps\PhpTui\FormException
   *   When a field declares a placeholder or rating captions its type does not
   *   draw.
   */
  protected function assertFieldSurfaces(Panel $root): void {
    foreach (Tree::fields($root) as $field) {
      if ($field->placeholderText() !== '' && !$field->type()->isPlaceholderSupported()) {
        throw new FormException(Translator::t('Field "@id" of type "@type" shows no placeholder; only text, number, textarea, password, suggest and search fields have an input buffer to ghost.', [
          '@id' => $field->id(),
          '@type' => $field->type()->value,
        ]));
      }

      if ($field->ratingCaptions() !== [] && $field->type() !== FieldType::Rating) {
        throw new FormException(Translator::t('Field "@id" of type "@type" draws no scale to caption; captions apply to rating fields.', [
          '@id' => $field->id(),
          '@type' => $field->type()->value,
        ]));
      }
    }
  }

  /**
   * Assert that every field is offered exactly 1 set of rows it can hold.
   *
   * A field's rows come from 1 of 4 sources - declared options, a loader, a
   * resolver or a query source - and each replaces the others. A field
   * offered 2 of them has no single set, and a kind that shows no list
   * cannot hold any of them.
   *
   * @param \DrevOps\PhpTui\Block\Panel $root
   *   The root panel holding every declared panel.
   *
   * @throws \DrevOps\PhpTui\FormException
   *   When a field is offered rows its type cannot show, more than 1 source of
   *   rows, or a minimum query length with no query source.
   */
  protected function assertOptionSources(Panel $root): void {
    foreach (Tree::fields($root) as $field) {
      $offered = [
        $field->optionsList() !== [],
        $field->loader() instanceof \Closure,
        $field->resolver() instanceof \Closure,
        $field->fetcher() instanceof \Closure,
      ];

      if ($field->fetcher() instanceof \Closure && !$field->type()->isQuerySourceSupported()) {
        throw new FormException(Translator::t('Field "@id" of type "@type" cannot source its options from a query; only search and suggest fields show one.', [
          '@id' => $field->id(),
          '@type' => $field->type()->value,
        ]));
      }

      if (in_array(TRUE, $offered, TRUE) && !$field->type()->isOptionsSupported()) {
        throw new FormException(Translator::t('Field "@id" of type "@type" shows no options; only select, search, suggest, toggle and reorder fields have a list.', [
          '@id' => $field->id(),
          '@type' => $field->type()->value,
        ]));
      }

      if (count(array_filter($offered)) > 1) {
        throw new FormException(Translator::t('Field "@id" is offered more than one set of options; each replaces the others, so declare only one.', [
          '@id' => $field->id(),
        ]));
      }

      if ($field->queryMinLength() > 0 && !$field->fetcher() instanceof \Closure) {
        throw new FormException(Translator::t('Field "@id" declares a minimum query length but no query source to apply it to.', [
          '@id' => $field->id(),
        ]));
      }
    }
  }

  /**
   * Assert that every toggle field declares exactly 2 plain options.
   *
   * A toggle switches between 2 values, so headings, separators and disabled
   * rows are not allowed in it.
   *
   * @param \DrevOps\PhpTui\Block\Panel $root
   *   The root panel holding every declared panel.
   *
   * @throws \DrevOps\PhpTui\FormException
   *   When a toggle field has a row that is not a plain option, other than 2
   *   options, or a literal default that is not 1 of them.
   */
  protected function assertToggleOptions(Panel $root): void {
    foreach (Tree::fields($root) as $field) {
      if ($field->type() !== FieldType::Toggle) {
        continue;
      }

      if (!$this->settled($field)) {
        continue;
      }

      $options = $field->optionsList();

      foreach ($options as $option) {
        if (!$option->isSelectable()) {
          throw new FormException(Translator::t('Toggle field "@id" allows only plain options - no headings, separators or disabled rows.', [
            '@id' => $field->id(),
          ]));
        }
      }

      if (count($options) !== 2) {
        throw new FormException(Translator::t('Toggle field "@id" must have exactly two options, @count given.', [
          '@id' => $field->id(),
          '@count' => count($options),
        ]));
      }

      $default = $field->value();

      // A closure default resolves at runtime, so it is not checked here. A
      // literal default of any type must be 1 of the 2 option values, or the
      // field silently coerces it and selects the first.
      if ($default instanceof \Closure) {
        continue;
      }

      $values = array_map(static fn(Option $option): string => $option->value, $options);

      if (!is_string($default) || !in_array($default, $values, TRUE)) {
        throw new FormException(Translator::t('Toggle field "@id" default must be one of: @values.', [
          '@id' => $field->id(),
          '@values' => implode(', ', $values),
        ]));
      }
    }
  }

  /**
   * Assert that every reorder field declares at least 2 plain options.
   *
   * A ranking arranges a flat list, so headings, separators and disabled rows
   * are not allowed in it. Fewer than 2 items leaves nothing to reorder.
   *
   * @param \DrevOps\PhpTui\Block\Panel $root
   *   The root panel holding every declared panel.
   *
   * @throws \DrevOps\PhpTui\FormException
   *   When a reorder field has a row that is not a plain option, or fewer than
   *   2 options.
   */
  protected function assertReorderOptions(Panel $root): void {
    foreach (Tree::fields($root) as $field) {
      if ($field->type() !== FieldType::Reorder) {
        continue;
      }

      if (!$this->settled($field)) {
        continue;
      }

      $options = $field->optionsList();

      foreach ($options as $option) {
        if (!$option->isSelectable()) {
          throw new FormException(Translator::t('Reorder field "@id" allows only plain options - no headings, separators or disabled rows.', [
            '@id' => $field->id(),
          ]));
        }
      }

      if (count($options) < 2) {
        throw new FormException(Translator::t('Reorder field "@id" must have at least two options, @count given.', [
          '@id' => $field->id(),
          '@count' => count($options),
        ]));
      }
    }
  }

  /**
   * Assert that every template field declares the shape it fills in.
   *
   * @param \DrevOps\PhpTui\Block\Panel $root
   *   The root panel holding every declared panel.
   *
   * @throws \DrevOps\PhpTui\FormException
   *   When a template field declares no pattern.
   */
  protected function assertTemplateShapes(Panel $root): void {
    foreach (Tree::fields($root) as $field) {
      if ($field->type() !== FieldType::Template) {
        continue;
      }

      if (!$field->template() instanceof Template) {
        throw new FormException(Translator::t('Field "@id" is a template field but declares no pattern; add ->pattern() with the shape to fill in.', [
          '@id' => $field->id(),
        ]));
      }
    }
  }

  /**
   * Assert that no modal panel declares sub-panels.
   *
   * A modal is a single centered dialog, not a navigable tree - it may hold
   * fields and a description, but nesting panels (or another modal) inside it
   * has no defined layout.
   *
   * @param \DrevOps\PhpTui\Block\Panel $root
   *   The root panel holding every declared panel.
   *
   * @throws \DrevOps\PhpTui\FormException
   *   When a modal panel holds a sub-panel.
   */
  protected function assertModalPanels(Panel $root): void {
    foreach (Tree::panels($root) as $panel) {
      if ($panel->isModal() && $panel->children() !== []) {
        throw new FormException(Translator::t('Modal panel "@id" cannot contain sub-panels.', [
          '@id' => $panel->id(),
        ]));
      }
    }
  }

  /**
   * Whether a field's options stand as declared.
   *
   * @param \DrevOps\PhpTui\Block\Field $field
   *   The field.
   *
   * @return bool
   *   FALSE while a loader, a resolver or a query source has not yet supplied
   *   the rows, so there is nothing yet to count or to check a default
   *   against.
   */
  protected function settled(Field $field): bool {
    return !$field->loader() instanceof \Closure && !$field->resolver() instanceof \Closure && !$field->fetcher() instanceof \Closure;
  }

}
