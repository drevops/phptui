<?php

declare(strict_types=1);

namespace DrevOps\PhpTui;

/**
 * Thrown when the user aborts an interactive session with the interrupt key.
 *
 * An interrupt (Ctrl-C) aborts the session without a submit. The facade throws
 * this exception, so the caller's result handling never receives the partial
 * answers collected before the abort.
 *
 * A caller catches it to exit quietly; the conventional SIGINT exit code is
 * 130. A catch of this class also covers the {@see CancelException} subclass,
 * so 1 catch handles every user abort.
 *
 * @package DrevOps\PhpTui
 */
class InterruptException extends \RuntimeException {

}
