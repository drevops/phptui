<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Screen;

/**
 * The running session, as seen by caller code that runs inside it.
 *
 * A {@see \DrevOps\PhpTui\Input\Command} handler and the quit confirmation
 * receive it, and end the session through it with a result of their own. The
 * result is handed back on the answers the session returns.
 *
 * @package DrevOps\PhpTui\Screen
 */
final readonly class Session {

  /**
   * Construct a session handle.
   *
   * @param \Closure(mixed): void $close
   *   What ends the session with a result.
   */
  public function __construct(protected \Closure $close) {
  }

  /**
   * End the session once the current key is handled.
   *
   * The answers stand as they do when the session is left with the quit key.
   * A dialog that is open is discarded first, since its edits were never
   * confirmed. Only the first close counts.
   *
   * @param mixed $result
   *   The value handed back as the answers' result.
   */
  public function close(mixed $result = NULL): void {
    ($this->close)($result);
  }

}
