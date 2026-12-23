<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Block;

use DrevOps\PhpTui\Block\Capability\DependCapableInterface;
use DrevOps\PhpTui\Condition\Condition;
use DrevOps\PhpTui\Condition\ConditionInterface;

/**
 * A declared block tree, read as a flat list.
 *
 * A panel holds only its own blocks and its child panels. Flattening the
 * tree is defined here, so the headless collection and the machine-readable
 * descriptions read 1 order.
 *
 * The order is declaration order: a panel's own rows first, then everything
 * beneath it, panel by panel.
 *
 * @package DrevOps\PhpTui\Block
 */
final class Tree {

  /**
   * Every field a panel and the panels beneath it hold.
   *
   * @param \DrevOps\PhpTui\Block\Panel $panel
   *   The panel to walk.
   *
   * @return list<\DrevOps\PhpTui\Block\Field>
   *   The fields, in declaration order.
   */
  public static function fields(Panel $panel): array {
    $fields = $panel->fields();

    foreach ($panel->children() as $child) {
      $fields = [...$fields, ...self::fields($child)];
    }

    return $fields;
  }

  /**
   * Every panel beneath a panel, the panel itself included.
   *
   * @param \DrevOps\PhpTui\Block\Panel $panel
   *   The panel to walk.
   *
   * @return list<\DrevOps\PhpTui\Block\Panel>
   *   The panels, in declaration order, outermost first.
   */
  public static function panels(Panel $panel): array {
    $panels = [$panel];

    foreach ($panel->children() as $child) {
      $panels = [...$panels, ...self::panels($child)];
    }

    return $panels;
  }

  /**
   * Prepare the panels holding a field, outermost first.
   *
   * A field's loader can read what those panels prepare. The panel walked from
   * is never entered from another, so it is left out.
   *
   * @param \DrevOps\PhpTui\Block\Panel $panel
   *   The panel to walk.
   * @param \DrevOps\PhpTui\Block\Field $field
   *   The field.
   */
  public static function prepare(Panel $panel, Field $field): void {
    foreach (self::panels($panel) as $holder) {
      if ($holder !== $panel && in_array($field, self::fields($holder), TRUE)) {
        $holder->prepare();
      }
    }
  }

  /**
   * Which blocks a panel and the panels beneath it leave on the form.
   *
   * A block's own condition decides its presence, and an absent section
   * removes every block it holds, however that block's own rule reads.
   * Composing the 2 needs the whole tree, so it is done here once.
   *
   * Keyed by object rather than by id: a section and a row it holds may
   * share a name, and only 1 set of ids is ever checked for collisions.
   *
   * @param \DrevOps\PhpTui\Block\Panel $panel
   *   The panel to walk.
   * @param array<string,mixed> $answers
   *   The answers every condition is measured against.
   * @param bool $inside
   *   Whether the sections holding this one are all there.
   *
   * @return array<int,bool>
   *   TRUE for each block that is there, keyed by its object id.
   */
  public static function within(Panel $panel, array $answers, bool $inside = TRUE): array {
    $there = [];

    foreach ($panel->blocks() as $block) {
      $active = $inside && (!$block instanceof DependCapableInterface || $block->appliesTo($answers));
      $there[spl_object_id($block)] = $active;

      if ($block instanceof Panel) {
        foreach (self::within($block, $answers, $active) as $id => $held) {
          $there[$id] = $held;
        }
      }
    }

    return $there;
  }

  /**
   * Which blocks are there once answers for absent blocks stop counting.
   *
   * The companion to {@see within()} for a whole answer set read at once.
   * A value belonging to an absent block was never asked for, so it must not
   * put another block on the form. Measuring the conditions against the raw
   * set would allow that.
   *
   * Dropping a value can remove a further block, so the reading is repeated
   * until nothing changes.
   *
   * Keyed by object rather than by id, for the reason {@see within()} is.
   *
   * @param \DrevOps\PhpTui\Block\Panel $panel
   *   The panel to walk.
   * @param array<string,mixed> $answers
   *   The answers every condition is measured against.
   *
   * @return array<int,bool>
   *   TRUE for each block that is there, keyed by its object id.
   */
  public static function settled(Panel $panel, array $answers): array {
    $there = self::within($panel, $answers);
    // A settled reading returns inside the loop, so the bound only guards a
    // set that never settles: 1 pass per field covers the longest removal
    // chain, plus 1 pass to confirm nothing changed.
    $limit = count(self::fields($panel)) + 1;

    for ($pass = 0; $pass < $limit; $pass++) {
      $next = self::within($panel, self::held($panel, $answers, $there));

      if ($next === $there) {
        return $there;
      }

      $there = $next;
    }

    return $there;
  }

  /**
   * The answers left once those belonging to absent blocks are dropped.
   *
   * @param \DrevOps\PhpTui\Block\Panel $panel
   *   The panel to walk.
   * @param array<string,mixed> $answers
   *   The answers as they were supplied.
   * @param array<int,bool> $there
   *   Which blocks are there, keyed by object id.
   *
   * @return array<string,mixed>
   *   The answers, less the ones belonging to an absent block. A value under
   *   an id the tree does not know is left alone; whether it belongs to the
   *   form at all is out of scope here.
   */
  public static function held(Panel $panel, array $answers, array $there): array {
    foreach (self::fields($panel) as $field) {
      if (!($there[spl_object_id($field)] ?? TRUE)) {
        unset($answers[$field->id()]);
      }
    }

    return $answers;
  }

  /**
   * The single rule deciding whether each block is there, in readable form.
   *
   * The companion to {@see within()}: that method measures the composed rule
   * against 1 answer set, and this returns the rule itself. A description of
   * the form can then publish what a block depends on, not only whether it is
   * there right now.
   *
   * A closure rule can be evaluated but not read, so it counts as no rule
   * here - the same reading {@see DependCapableTrait::rule()} takes.
   *
   * Keyed by object rather than by id, for the reason {@see within()} is.
   *
   * @param \DrevOps\PhpTui\Block\Panel $panel
   *   The panel to walk.
   * @param \DrevOps\PhpTui\Condition\ConditionInterface|null $inherited
   *   The rule the sections holding this one already impose.
   *
   * @return array<int,\DrevOps\PhpTui\Condition\ConditionInterface|null>
   *   The rule each block waits on, or NULL where it is always there, keyed by
   *   its object id.
   */
  public static function gates(Panel $panel, ?ConditionInterface $inherited = NULL): array {
    $gates = [];

    foreach ($panel->blocks() as $block) {
      $own = $block instanceof DependCapableInterface ? $block->condition() : NULL;
      $gate = self::both($inherited, $own instanceof ConditionInterface ? $own : NULL);
      $gates[spl_object_id($block)] = $gate;

      if ($block instanceof Panel) {
        foreach (self::gates($block, $gate) as $id => $held) {
          $gates[$id] = $held;
        }
      }
    }

    return $gates;
  }

  /**
   * Whether anything at all decides that each block is there.
   *
   * {@see gates()} cannot answer this: a closure rule is a real rule that
   * cannot be read, so gates() returns NULL for it. A NULL gate must not be
   * taken for "asked on every run". This reports only whether a block depends
   * on anything, which both kinds of rule can answer.
   *
   * Keyed by object rather than by id, for the reason {@see within()} is.
   *
   * @param \DrevOps\PhpTui\Block\Panel $panel
   *   The panel to walk.
   * @param bool $inside
   *   Whether the sections holding this one already depend on something.
   *
   * @return array<int,bool>
   *   TRUE for each block the answers can take off the form, keyed by its
   *   object id.
   */
  public static function gated(Panel $panel, bool $inside = FALSE): array {
    $gated = [];

    foreach ($panel->blocks() as $block) {
      $waits = $inside || ($block instanceof DependCapableInterface && $block->condition() !== NULL);
      $gated[spl_object_id($block)] = $waits;

      if ($block instanceof Panel) {
        foreach (self::gated($block, $waits) as $id => $held) {
          $gated[$id] = $held;
        }
      }
    }

    return $gated;
  }

  /**
   * The single rule 2 rules amount to.
   *
   * @param \DrevOps\PhpTui\Condition\ConditionInterface|null $outer
   *   The rule the section imposes, or NULL when it imposes none.
   * @param \DrevOps\PhpTui\Condition\ConditionInterface|null $own
   *   The block's own rule, or NULL when it declares none.
   *
   * @return \DrevOps\PhpTui\Condition\ConditionInterface|null
   *   Both rules combined, the one that exists, or NULL when neither does. A
   *   single rule is returned unwrapped, so a reader is never given an "all"
   *   of 1 condition.
   */
  protected static function both(?ConditionInterface $outer, ?ConditionInterface $own): ?ConditionInterface {
    if (!$outer instanceof ConditionInterface) {
      return $own;
    }

    return $own instanceof ConditionInterface ? Condition::all($outer, $own) : $outer;
  }

  /**
   * The ids of every row a panel and the panels beneath it hold.
   *
   * @param \DrevOps\PhpTui\Block\Panel $panel
   *   The panel to walk.
   *
   * @return list<string>
   *   The ids, in declaration order.
   */
  public static function ids(Panel $panel): array {
    $ids = $panel->ids();

    foreach ($panel->children() as $child) {
      $ids = [...$ids, ...self::ids($child)];
    }

    return $ids;
  }

}
