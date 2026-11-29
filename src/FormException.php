<?php

declare(strict_types=1);

namespace DrevOps\PhpTui;

/**
 * Thrown when a form declaration is invalid.
 *
 * A declaration mistake is an invalid argument, so the class extends
 * \InvalidArgumentException. A builder, a block and a limit all throw it, so
 * 1 catch covers every declaration error.
 *
 * @package DrevOps\PhpTui
 */
class FormException extends \InvalidArgumentException {

}
