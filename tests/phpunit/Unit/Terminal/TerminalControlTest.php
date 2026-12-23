<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Tests\Unit\Terminal;

use DrevOps\PhpTui\Terminal\TerminalControl;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Tests the terminal control sequences.
 */
#[CoversClass(TerminalControl::class)]
#[Group('terminal')]
final class TerminalControlTest extends TestCase {

  public function testSequences(): void {
    $this->assertSame("\033[?1049h", TerminalControl::altScreenOn());
    $this->assertSame("\033[?1049l", TerminalControl::altScreenOff());
    $this->assertSame("\033[?25l", TerminalControl::hideCursor());
    $this->assertSame("\033[?25h", TerminalControl::showCursor());
    $this->assertSame("\033[?1000h\033[?1006h", TerminalControl::mouseOn());
    $this->assertSame("\033[?1000l\033[?1006l", TerminalControl::mouseOff());
    $this->assertSame("\033[?2004h", TerminalControl::pasteOn());
    $this->assertSame("\033[?2004l", TerminalControl::pasteOff());
    $this->assertSame("\033[2J\033[H", TerminalControl::clear());
    $this->assertSame("\033[2K", TerminalControl::eraseLine());
    $this->assertSame("\033[K", TerminalControl::eraseToLineEnd());
    $this->assertSame("\033]11;?\007", TerminalControl::queryBackground());
  }

  public function testRestoreCombines(): void {
    $this->assertSame("\033[?2004l\033[?1000l\033[?1006l\033[?25h\033[?1049l", TerminalControl::restore());
  }

}
