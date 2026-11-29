<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Tests\Unit\Screen;

use DrevOps\PhpTui\Answers\Answers;
use DrevOps\PhpTui\Block\Panel;
use DrevOps\PhpTui\Builder\Form;
use DrevOps\PhpTui\Builder\PanelBuilder;
use DrevOps\PhpTui\Input\Command;
use DrevOps\PhpTui\Input\Key;
use DrevOps\PhpTui\Input\KeyMapManager;
use DrevOps\PhpTui\Input\KeyName;
use DrevOps\PhpTui\Screen\ScreenController;
use DrevOps\PhpTui\Screen\Session;
use DrevOps\PhpTui\Screen\Streams;
use DrevOps\PhpTui\Terminal\Terminal;
use DrevOps\PhpTui\Terminal\Wake;
use DrevOps\PhpTui\Testing\ScreenTester;
use DrevOps\PhpTui\Theme\DefaultTheme;
use DrevOps\PhpTui\Theme\ThemeOption;
use DrevOps\PhpTui\Theme\ThemeOptions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Tests closing a running session with a result, and confirming the quit key.
 */
#[CoversClass(ScreenController::class)]
#[CoversClass(Session::class)]
#[CoversClass(ScreenTester::class)]
#[CoversClass(Answers::class)]
#[Group('screen')]
final class CloseSessionTest extends TestCase {

  #[DataProvider('dataProviderCommandClosesTheSessionWithItsResult')]
  public function testCommandClosesTheSessionWithItsResult(mixed $result): void {
    $close = new Command('pack', static function (Answers $answers, Session $session) use ($result): void {
      $session->close($result);
    }, 'p');

    $answers = $this->tester($this->order(), $close)->run('p');

    $this->assertSame($result, $answers->result);
    $this->assertSame('Weekly', $answers->value('name'));
  }

  public static function dataProviderCommandClosesTheSessionWithItsResult(): \Iterator {
    yield 'string' => ['packed'];
    yield 'list' => [['apple', 'pear']];
    yield 'null' => [NULL];
  }

  public function testCommandCloseKeepsTheAnswersAsTheyStand(): void {
    $close = new Command('pack', static fn(Answers $answers, Session $session) => $session->close('packed'), 'p');

    $answers = $this->tester($this->order(), $close)->run(Key::named(KeyName::Enter), Key::named(KeyName::Enter), 'Box', Key::named(KeyName::Enter), 'p');

    $this->assertSame('packed', $answers->result);
    $this->assertSame('WeeklyBox', $answers->value('name'));
  }

  public function testCommandWithoutTheSessionArgumentStillRuns(): void {
    $calls = 0;
    $count = new Command('count', static function () use (&$calls): void {
      $calls++;
    }, 'c');

    $answers = $this->tester($this->order(), $count)->run('c', 'q');

    $this->assertSame(1, $calls);
    $this->assertNull($answers->result);
  }

  public function testKeysInTheSameReadAfterCloseAreDropped(): void {
    $seen = [];
    $close = new Command('pack', static function (Answers $answers, Session $session) use (&$seen): void {
      $seen[] = 'pack';
      $session->close('packed');
    }, 'p');
    $count = new Command('count', static function () use (&$seen): void {
      $seen[] = 'count';
    }, 'c');

    $answers = $this->tester($this->order(), $close, $count)->run('pcp');

    $this->assertSame(['pack'], $seen);
    $this->assertSame('packed', $answers->result);
  }

  public function testFirstCloseWins(): void {
    $close = new Command('pack', static function (Answers $answers, Session $session): void {
      $session->close('first');
      $session->close('second');
    }, 'p');

    $answers = $this->tester($this->order(), $close)->run('p');

    $this->assertSame('first', $answers->result);
  }

  public function testKeysReadAfterStreamCallbackClosesAreDropped(): void {
    $held = new class() {

      /**
       * The session the keep command was given.
       */
      public ?Session $session = NULL;

    };
    $counted = new \ArrayObject();
    $keys = KeyMapManager::create('default', [
      new Command('keep', static function (Answers $answers, Session $session) use ($held): void {
        $held->session = $session;
      }, 'k'),
      new Command('count', static fn() => $counted->append('count'), 'c'),
    ]);
    $stream = fopen('php://memory', 'r+');
    $this->assertIsResource($stream);

    $streams = (new Streams())->watch($stream, static function () use ($held): void {
      if ($held->session instanceof Session) {
        $held->session->close('streamed');
      }
    });

    $controller = (new ScreenController($this->order(), new DefaultTheme(60, ThemeOptions::create()->with(ThemeOption::Color, FALSE)), [], $keys))->streams($streams);

    // The first wake delivers "k"; the second reports the stream and "c" at
    // once, so the callback closes the session before "c" is read.
    $terminal = new class() extends Terminal {

      /**
       * The keys each wake delivers, in order.
       *
       * @var list<string>
       */
      protected array $reads = ['k', 'c'];

      /**
       * The wakes so far.
       */
      protected int $wakes = 0;

      /**
       * Construct a terminal on memory streams.
       */
      public function __construct() {
        parent::__construct(fopen('php://memory', 'r+'), fopen('php://memory', 'r+'));
      }

      /**
       * {@inheritdoc}
       */
      #[\Override]
      public function setup(?string $background = NULL): void {
      }

      /**
       * {@inheritdoc}
       */
      #[\Override]
      public function restore(): void {
      }

      /**
       * {@inheritdoc}
       */
      #[\Override]
      public function wait(int $microseconds, array $streams = []): Wake {
        return new Wake(TRUE, ++$this->wakes === 2 ? $streams : []);
      }

      /**
       * {@inheritdoc}
       */
      #[\Override]
      public function read(int $bytes = 32): string {
        return array_shift($this->reads) ?? '';
      }

      /**
       * {@inheritdoc}
       */
      #[\Override]
      public function rows(): int {
        return 16;
      }

      /**
       * {@inheritdoc}
       */
      #[\Override]
      public function columns(): int {
        return 60;
      }

    };

    $answers = $controller->run($terminal);

    $this->assertSame('streamed', $answers->result);
    $this->assertCount(0, $counted);

    fclose($stream);
  }

  public function testCloseFromDialogDiscardsItsEdits(): void {
    $close = new Command('pack', static fn(Answers $answers, Session $session) => $session->close('packed'), 'p');

    $tester = $this->tester($this->gift(), $close);

    // Into the dialog, onto its field, add to the note and take it, then close.
    $answers = $tester->run(Key::named(KeyName::Down), Key::named(KeyName::Enter), Key::named(KeyName::Enter), 'ly', Key::named(KeyName::Enter), 'p');

    $this->assertStringContainsString('Enjoyly', $tester->frame());
    $this->assertSame('packed', $answers->result);
    $this->assertSame('Enjoy', $answers->value('note'));
  }

  #[DataProvider('dataProviderSessionEndedAnotherWayHasNoResult')]
  public function testSessionEndedAnotherWayHasNoResult(string|Key ...$keys): void {
    $answers = $this->tester($this->order())->run(...$keys);

    $this->assertNull($answers->result);
  }

  public static function dataProviderSessionEndedAnotherWayHasNoResult(): \Iterator {
    yield 'quit' => ['q'];
    yield 'finish' => [Key::named(KeyName::Down), Key::named(KeyName::Down), Key::named(KeyName::Enter)];
  }

  #[DataProvider('dataProviderQuitConfirmationDecides')]
  public function testQuitConfirmationDecides(bool $leave, int $expected_calls): void {
    $calls = 0;
    $tester = $this->tester($this->order())->confirmQuit(static function () use (&$calls, $leave): bool {
      $calls++;

      return $leave;
    });

    // Once a confirmation that stays has run, the second quit is answered the
    // same way, and the session ends on the exhausted input instead.
    $answers = $tester->run('q', 'q');

    $this->assertSame($expected_calls, $calls);
    $this->assertNull($answers->result);
  }

  public static function dataProviderQuitConfirmationDecides(): \Iterator {
    yield 'leaves' => [TRUE, 1];
    yield 'stays' => [FALSE, 2];
  }

  public function testQuitConfirmationReceivesTheAnswers(): void {
    $seen = NULL;
    $tester = $this->tester($this->order())->confirmQuit(static function (Answers $answers) use (&$seen): bool {
      $seen = $answers->value('name');

      return TRUE;
    });

    $tester->run('q');

    $this->assertSame('Weekly', $seen);
  }

  public function testQuitConfirmationCanCloseWithResult(): void {
    $tester = $this->tester($this->order())->confirmQuit(static function (Answers $answers, Session $session): bool {
      $session->close('asked');

      // A TRUE after a close keeps the result the close set.
      return TRUE;
    });

    $answers = $tester->run('q');

    $this->assertSame('asked', $answers->result);
  }

  public function testQuitConfirmationThenCommandAnswersIt(): void {
    $asked = new \ArrayObject();
    $tester = $this->tester($this->order(), new Command('detach', static function (Answers $answers, Session $session) use ($asked): void {
      if (count($asked) > 0) {
        $session->close('detached');
      }
    }, 'd'))->confirmQuit(static function () use ($asked): bool {
      $asked->append('quit');

      return FALSE;
    });

    $answers = $tester->run('d', 'q', 'd');

    $this->assertSame('detached', $answers->result);
  }

  public function testQuitClosingDialogDoesNotAsk(): void {
    $calls = 0;
    $tester = $this->tester($this->gift())->confirmQuit(static function () use (&$calls): bool {
      $calls++;

      return FALSE;
    });

    // Into the dialog and out of it with the quit key, then asked once at the
    // hub; staying means the input runs out instead.
    $tester->run(Key::named(KeyName::Down), Key::named(KeyName::Enter), 'q', 'q');

    $this->assertSame(1, $calls);
  }

  /**
   * A tester for a form, answering to the default keys plus some of its own.
   */
  protected function tester(Panel $panel, Command ...$commands): ScreenTester {
    return (new ScreenTester($panel))->columns(120)->rows(16)->keys(KeyMapManager::create('default', array_values($commands)));
  }

  /**
   * An order form whose one panel holds a text field.
   */
  protected function order(): Panel {
    return Form::create('Order')
      ->panel('Produce order', 'order', static function (PanelBuilder $p): void {
        $p->text('Order name', 'name')->default('Weekly');
      })
      ->root();
  }

  /**
   * An order form with a gift note asked in a dialog.
   */
  protected function gift(): Panel {
    return Form::create('Order')
      ->panel('Produce order', 'order', static function (PanelBuilder $p): void {
        $p->text('Order name', 'name')->default('Weekly');
      })
      ->panel('Gift options', 'gift', static function (PanelBuilder $p): void {
        $p->modal('Save', 'Discard');
        $p->text('Gift message', 'note')->default('Enjoy');
      })
      ->root();
  }

}
