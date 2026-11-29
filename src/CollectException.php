<?php

declare(strict_types=1);

namespace DrevOps\PhpTui;

/**
 * Thrown when a collection cannot take the answers it was given.
 *
 * A run with no screen cannot retype a rejected value and has no row to
 * report it on. The whole collection fails, so no returned set holds an
 * answer that was never accepted.
 *
 * @package DrevOps\PhpTui
 */
class CollectException extends \RuntimeException {

}
