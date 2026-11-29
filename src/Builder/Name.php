<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Builder;

use DrevOps\PhpTui\FormException;
use DrevOps\PhpTui\Translation\Translator;
use DrevOps\PhpTui\Utils\Strings;

/**
 * The id a block answers to, derived from the label it draws.
 *
 * A block is declared by its label, and the id is the machine form of that
 * label. A question is written once: the label is readable on screen and the
 * id is addressable in the answers and the environment.
 *
 * An id that must be a particular string, such as a fixed payload key or
 * environment variable, is declared after the label and used as written.
 *
 * @package DrevOps\PhpTui\Builder
 */
final class Name {

  /**
   * The id a block answers to.
   *
   * @param string $label
   *   The label the block draws.
   * @param string $id
   *   The declared id, empty when it is derived from the label.
   *
   * @return string
   *   The id.
   *
   * @throws \DrevOps\PhpTui\FormException
   *   When a label holds nothing an id can be made of.
   */
  public static function id(string $label, string $id): string {
    if ($id !== '') {
      return $id;
    }

    $derived = Strings::machine($label);

    if ($derived === '') {
      throw new FormException(Translator::t('No id can be derived from label "@label"; declare the id after it.', [
        '@label' => $label,
      ]));
    }

    return $derived;
  }

  /**
   * The id and callback of a panel declared with one name or two.
   *
   * The position of the callback tells whether an id was declared. A callback
   * passed as $id means the panel was declared by its title alone, so the id
   * is derived from the title.
   *
   * @param string $title
   *   The title the panel draws.
   * @param string|\Closure $id
   *   The declared id, or the callback when the id is derived from the title.
   * @param \Closure|null $build
   *   The callback, NULL when it was passed as $id.
   *
   * @return array{string, \Closure}
   *   The id and the callback.
   *
   * @throws \DrevOps\PhpTui\FormException
   *   When a title holds nothing an id can be made of, or no callback is given
   *   to build the panel with.
   */
  public static function panel(string $title, string|\Closure $id, ?\Closure $build): array {
    if ($id instanceof \Closure) {
      return [self::id($title, ''), $id];
    }

    if (!$build instanceof \Closure) {
      throw new FormException(Translator::t('Panel "@title" is declared without a callback to build it with.', [
        '@title' => $title,
      ]));
    }

    return [self::id($title, $id), $build];
  }

}
