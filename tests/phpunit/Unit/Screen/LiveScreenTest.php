<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Tests\Unit\Screen;

use DrevOps\PhpTui\Block\Field;
use DrevOps\PhpTui\Block\FieldType;
use DrevOps\PhpTui\Block\Markup;
use DrevOps\PhpTui\Block\Panel;
use DrevOps\PhpTui\FormException;
use DrevOps\PhpTui\Input\Key;
use DrevOps\PhpTui\Input\KeyName;
use DrevOps\PhpTui\InterruptException;
use DrevOps\PhpTui\Screen\Layout\PanelLayout;
use DrevOps\PhpTui\Screen\Layout\RegionName;
use DrevOps\PhpTui\Screen\ScreenController;
use DrevOps\PhpTui\Screen\Size;
use DrevOps\PhpTui\Terminal\Ansi;
use DrevOps\PhpTui\Terminal\Terminal;
use DrevOps\PhpTui\Terminal\TerminalControl;
use DrevOps\PhpTui\Terminal\Wake;
use DrevOps\PhpTui\Testing\BufferedTerminal;
use DrevOps\PhpTui\Testing\KeyEncoder;
use DrevOps\PhpTui\Testing\Resize;
use DrevOps\PhpTui\Testing\ScreenTester;
use DrevOps\PhpTui\Testing\Tick;
use DrevOps\PhpTui\Tests\Traits\OpensSocketPairsTrait;
use DrevOps\PhpTui\Theme\DefaultTheme;
use DrevOps\PhpTui\Theme\ThemeOption;
use DrevOps\PhpTui\Theme\ThemeOptions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Tests a live screen: redrawn on a timer and on a resize, not only on a key.
 */
#[CoversClass(ScreenController::class)]
#[Group('screen')]
final class LiveScreenTest extends TestCase {

  use OpensSocketPairsTrait;

  public function testFrameChangesWithNoKeypress(): void {
    $scale = new Markup('scale', 'Crates weighed: 0');
    $tester = $this->tester($this->panel($scale))->live(static function (int $count) use ($scale): void {
      $scale->body('Crates weighed: ' . $count);
    });

    $tester->run(new Tick(), new Tick());

    $this->assertCount(3, $tester->frames());
    $this->assertStringContainsString('Crates weighed: 0', $tester->frame(0));
    $this->assertStringContainsString('Crates weighed: 1', $tester->frame(1));
    $this->assertStringContainsString('Crates weighed: 2', $tester->frame(2));
  }

  public function testTickIsCountedFromOne(): void {
    $counts = [];
    $tester = $this->tester($this->panel(new Field('courier', 'Courier')))->live(static function (int $count) use (&$counts): void {
      $counts[] = $count;
    });

    $tester->run(new Tick(), new Tick(), new Tick());

    $this->assertSame([1, 2, 3], $counts);
  }

  public function testTickThatChangesNothingDrawsNothing(): void {
    $tester = $this->tester($this->panel(new Field('courier', 'Courier')))->live(static function (int $count): void {
    });

    $tester->run(new Tick(), new Tick());

    $this->assertCount(1, $tester->frames());
  }

  public function testKeyIsDrawnEvenWhenItChangesNothing(): void {
    $tester = $this->tester($this->panel(new Field('courier', 'Courier')))->live(static function (int $count): void {
    });

    $tester->run(new Tick(), Key::named(KeyName::Up));

    $this->assertCount(2, $tester->frames());
  }

  public function testKeysStillReachTheFormBetweenTicks(): void {
    $tester = $this->tester($this->panel(new Field('courier', 'Courier')))->live(static function (int $count): void {
    });

    $answers = $tester->run(new Tick(), Key::named(KeyName::Enter), 'Coast', new Tick(), Key::named(KeyName::Enter));

    $this->assertSame('Coast', $answers->value('courier'));
  }

  public function testInterruptAbortsLiveSession(): void {
    $tester = $this->tester($this->panel(new Field('courier', 'Courier')))->live(static function (int $count): void {
    });

    $this->expectException(InterruptException::class);

    $tester->run(new Tick(), Key::named(KeyName::Interrupt));
  }

  public function testSessionThatIsNotLiveSkipsTicks(): void {
    $courier = new Field('courier', 'Courier');
    $weight = new Field('weight', 'Basket weight');
    $tester = $this->tester($this->panel($courier, $weight));

    $tester->run(new Tick(), Key::named(KeyName::Down), new Tick());

    $this->assertCount(2, $tester->frames());
    $this->assertTrue($weight->isFocused());
  }

  #[DataProvider('dataProviderResizeRedrawsAtTheNewSize')]
  public function testResizeRedrawsAtTheNewSize(int $columns, int $rows, int $width, int $height): void {
    $tester = $this->tester($this->panel(...$this->crates(20)))->live(static function (int $count): void {
    });

    $tester->run(new Resize($columns, $rows));

    $this->assertCount(2, $tester->frames());
    $this->assertSame([60, 14], $this->measure($tester->frame(0)));
    $this->assertSame([$width, $height], $this->measure($tester->frame(1)));
  }

  /**
   * Data provider for testResizeRedrawsAtTheNewSize().
   *
   * @return \Iterator<string, array{int, int, int, int}>
   *   The new terminal columns and rows, and the widest line and the line
   *   count of the frame drawn after the resize.
   */
  public static function dataProviderResizeRedrawsAtTheNewSize(): \Iterator {
    yield 'narrower' => [40, 14, 40, 14];
    yield 'shorter' => [60, 8, 60, 8];
    yield 'narrower and shorter' => [40, 8, 40, 8];
  }

  public function testResizeToTheSameSizeRedrawsNothing(): void {
    $tester = $this->tester($this->panel(new Field('courier', 'Courier')))->live(static function (int $count): void {
    });

    $tester->run(new Resize(60, 14));

    $this->assertCount(1, $tester->frames());
  }

  public function testResizeKeepsTheWidthOfThemeWithNothingToRebuildIt(): void {
    $controller = (new ScreenController($this->panel(...$this->crates(20)), new DefaultTheme(60, ThemeOptions::create()->with(ThemeOption::Color, FALSE))))->live(static function (int $count): void {
    });
    $terminal = new BufferedTerminal([new Resize(40, 8)], 60, 14);

    $controller->run($terminal);

    $frames = $this->frames($terminal);

    [$width, $height] = $this->measure($frames[0]);

    $this->assertCount(2, $frames);
    $this->assertSame(14, $height);
    // The height follows the terminal; the width stays the theme's own.
    $this->assertSame([$width, 8], $this->measure($frames[1]));
    $this->assertGreaterThan(40, $width);
  }

  public function testResizeRebuildsTheThemeForTheNewWidth(): void {
    $widths = [];
    $controller = (new ScreenController($this->panel(new Field('courier', 'Courier')), new DefaultTheme(60, ThemeOptions::create()->with(ThemeOption::Color, FALSE))))
      ->live(static function (int $count): void {
      })
      ->relayout(static function (int $columns) use (&$widths): DefaultTheme {
        $widths[] = $columns;

        return new DefaultTheme($columns, ThemeOptions::create()->with(ThemeOption::Color, FALSE));
      });

    $controller->run(new BufferedTerminal([new Resize(40, 14), new Tick(), new Resize(50, 14)], 60, 14));

    $this->assertSame([40, 50], $widths);
  }

  public function testResizeIsLaidOutWhenKeyIsAlreadyWaiting(): void {
    $ticks = [];
    $widths = [];
    $courier = new Field('courier', 'Courier');
    $weight = new Field('weight', 'Basket weight');
    $controller = (new ScreenController($this->panel($courier, $weight), new DefaultTheme(60, ThemeOptions::create()->with(ThemeOption::Color, FALSE))))
      ->live(static function (int $count) use (&$ticks): void {
        $ticks[] = $count;
      })
      ->relayout(static function (int $columns) use (&$widths): DefaultTheme {
        $widths[] = $columns;

        return new DefaultTheme($columns, ThemeOptions::create()->with(ThemeOption::Color, FALSE));
      });

    // A key is ready on every wait, and the size changed before the first.
    $terminal = new class(KeyEncoder::encode(Key::named(KeyName::Down))) extends Terminal {

      /**
       * Whether the size changed since remeasure() last ran.
       */
      protected bool $isResized = TRUE;

      /**
       * Construct a terminal holding one key.
       *
       * @param string $key
       *   The bytes of the key it delivers.
       */
      public function __construct(protected string $key) {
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
        return new Wake(TRUE);
      }

      /**
       * {@inheritdoc}
       */
      #[\Override]
      public function read(int $bytes = 32): string {
        $key = $this->key;
        $this->key = '';

        return $key;
      }

      /**
       * {@inheritdoc}
       */
      #[\Override]
      public function remeasure(): bool {
        $resized = $this->isResized;
        $this->isResized = FALSE;

        return $resized;
      }

      /**
       * {@inheritdoc}
       */
      #[\Override]
      public function rows(): int {
        return 14;
      }

      /**
       * {@inheritdoc}
       */
      #[\Override]
      public function columns(): int {
        return 40;
      }

    };

    $controller->run($terminal);

    $this->assertSame([40], $widths);
    $this->assertSame([], $ticks);
    $this->assertTrue($weight->isFocused());
  }

  public function testFitRunsBeforeTheFirstFrameWithTheRoomTheTickGets(): void {
    $room = new Markup('room', 'Room unknown');
    $fitted = [];
    $ticked = [];
    $tester = $this->tester($this->panel($room))
      ->live(static function (int $count, Size $size) use (&$ticked): void {
        $ticked[] = $size;
      })
      ->fit(static function (Size $size) use ($room, &$fitted): void {
        $fitted[] = $size;
        $room->body(sprintf('Room: %d rows', $size->rows));
      });

    $tester->run(new Tick());

    $this->assertCount(1, $fitted);
    $this->assertEquals($ticked, $fitted);
    $this->assertStringContainsString(sprintf('Room: %d rows', $fitted[0]->rows), $tester->frame(0));
    $this->assertStringNotContainsString('Room unknown', $tester->frame(0));
  }

  public function testFitRunsOnSessionThatIsNotLive(): void {
    $room = new Markup('room', 'Room unknown');
    $tester = $this->tester($this->panel($room))->fit(static function (Size $size) use ($room): void {
      $room->body(sprintf('Room: %d rows', $size->rows));
    });

    $tester->run(Key::named(KeyName::Up));

    $this->assertStringNotContainsString('Room unknown', $tester->frame(0));
    $this->assertStringContainsString('Room: ', $tester->frame(0));
  }

  /**
   * Tests that fit() runs again only after a resize to a new size.
   *
   * @param list<\DrevOps\PhpTui\Testing\Resize> $resizes
   *   The resizes scripted after the first frame.
   * @param list<array{int, int}> $expected
   *   The columns and rows of each size the callback was given.
   */
  #[DataProvider('dataProviderFitFollowsResizeToNewSize')]
  public function testFitFollowsResizeToNewSize(array $resizes, array $expected): void {
    $fitted = [];
    $tester = $this->tester($this->panel(new Field('courier', 'Courier')))
      ->live(static function (int $count): void {
      })
      ->fit(static function (Size $size) use (&$fitted): void {
        $fitted[] = [$size->columns, $size->rows];
      });

    $tester->run(...$resizes);

    $this->assertSame($expected, $fitted);
  }

  /**
   * Data provider for testFitFollowsResizeToNewSize().
   *
   * @return \Iterator<string, array{list<\DrevOps\PhpTui\Testing\Resize>, list<array{int, int}>}>
   *   The resizes, and the sizes the callback was given.
   */
  public static function dataProviderFitFollowsResizeToNewSize(): \Iterator {
    $first = self::room(60, 14);

    yield 'no resize' => [[], [$first]];
    yield 'resize to the same size' => [[new Resize(60, 14)], [$first]];
    yield 'narrower and shorter' => [[new Resize(40, 8)], [$first, self::room(40, 8)]];
    yield 'two new sizes' => [[new Resize(40, 8), new Resize(50, 10)], [$first, self::room(40, 8), self::room(50, 10)]];
  }

  public function testFitRunsBeforeTheFrameDrawnWhileOptionsLoad(): void {
    $terminal = new BufferedTerminal([], 60, 14);
    $drawn = [];
    $basket = (new Field('basket', 'Basket contents', FieldType::Select))->options(static fn(): array => ['apple' => 'Apple']);
    $controller = (new ScreenController($this->panel($basket), new DefaultTheme(60, ThemeOptions::create()->with(ThemeOption::Color, FALSE))))->fit(function (Size $size) use ($terminal, &$drawn): void {
      $drawn[] = count($this->frames($terminal));
    });

    $controller->run($terminal);

    $this->assertSame([0], $drawn);
    $this->assertNotEmpty($this->frames($terminal));
  }

  public function testFitReadsTheSizeTheTerminalWasResizedToDuringTheBanner(): void {
    $fitted = [];
    $tester = $this->tester($this->panel(new Field('courier', 'Courier')))->banner('Market day')->fit(static function (Size $size) use (&$fitted): void {
      $fitted[] = [$size->columns, $size->rows];
    });

    $tester->run(new Resize(40, 8), "\r");

    $this->assertSame([self::room(40, 8)], $fitted);
  }

  public function testFitDoesNotRunWhenTheBannerIsInterrupted(): void {
    $calls = 0;
    $tester = $this->tester($this->panel(new Field('courier', 'Courier')))->banner('Market day')->fit(static function (Size $size) use (&$calls): void {
      $calls++;
    });

    try {
      $tester->run(Key::named(KeyName::Interrupt));
      $this->fail('The interrupt key on the banner did not abort the session.');
    }
    catch (InterruptException) {
      // The session never opened the form.
    }

    $this->assertSame(0, $calls);
  }

  public function testStreamOutputRunsItsCallbackBeforeTheTick(): void {
    [$pipe, $child] = $this->socketPair();
    fwrite($child, 'Pears sorted');
    $calls = [];

    $tester = $this->tester($this->panel(new Field('courier', 'Courier')))
      ->live(static function (int $count) use (&$calls): void {
        $calls[] = 'tick ' . $count;
      })
      ->watch($pipe, static function ($stream) use (&$calls): void {
        $calls[] = fread($stream, 64);
      });

    $tester->run(new Tick());

    $this->assertSame(['Pears sorted', 'tick 1'], $calls);

    fclose($pipe);
    fclose($child);
  }

  public function testStreamOutputRedrawsSessionThatIsNotLive(): void {
    [$pipe, $child] = $this->socketPair();
    fwrite($child, 'Plums sorted');
    $sorter = new Markup('sorter', 'Waiting for the sorter');

    $tester = $this->tester($this->panel($sorter))->watch($pipe, static function ($stream) use ($sorter): void {
      $sorter->body((string) fread($stream, 64));
    });

    // The timeout wakes a session with no tick and runs nothing.
    $tester->run(new Tick());

    $this->assertCount(2, $tester->frames());
    $this->assertStringContainsString('Waiting for the sorter', $tester->frame(0));
    $this->assertStringContainsString('Plums sorted', $tester->frame(1));

    fclose($pipe);
    fclose($child);
  }

  public function testTickRunsOnceDueWhileStreamKeepsWaking(): void {
    [$pipe, $child] = $this->socketPair();
    fwrite($child, 'Cherries sorted');
    $calls = [];

    $tester = $this->tester($this->panel(new Field('courier', 'Courier')))
      ->live(static function (int $count) use (&$calls): void {
        $calls[] = 'tick ' . $count;
      }, 1)
      ->watch($pipe, static function ($stream) use (&$calls): void {
        // Outlasts the interval, so the tick is due once the callback returns.
        usleep(5000);
        $calls[] = fread($stream, 64);
      });

    $tester->run();

    $this->assertSame(['Cherries sorted', 'tick 1'], $calls);

    fclose($pipe);
    fclose($child);
  }

  public function testStreamAtItsEndStopsWakingTheSession(): void {
    [$pipe, $child] = $this->socketPair();
    fwrite($child, 'Last crate');
    fclose($child);
    $calls = [];

    $tester = $this->tester($this->panel(new Field('courier', 'Courier')))->watch($pipe, static function ($stream) use (&$calls): void {
      $calls[] = stream_get_contents($stream);
    });

    $tester->run(new Tick(), new Tick());

    $this->assertSame(['Last crate'], $calls);

    fclose($pipe);
  }

  public function testCallbackCanUnwatchItsStreamWhileTheSessionRuns(): void {
    [$pipe, $child] = $this->socketPair();
    fwrite($child, 'Melons sorted');
    $calls = 0;
    $tester = $this->tester($this->panel(new Field('courier', 'Courier')));

    // The output is never read, so only the unwatch keeps it from waking every
    // wait.
    $tester->watch($pipe, static function ($stream) use (&$calls, $tester): void {
      $calls++;
      $tester->unwatch($stream);
    });

    $answers = $tester->run(Key::named(KeyName::Enter), 'Coast', Key::named(KeyName::Enter));

    $this->assertSame(1, $calls);
    $this->assertSame('Coast', $answers->value('courier'));

    fclose($pipe);
    fclose($child);
  }

  public function testIntervalBelowOneMillisecondIsRefused(): void {
    $controller = new ScreenController($this->panel(new Field('courier', 'Courier')), new DefaultTheme(60, ThemeOptions::create()->with(ThemeOption::Color, FALSE)));

    $this->expectException(FormException::class);
    $this->expectExceptionMessage('The tick interval must be at least 1 millisecond.');

    $controller->live(static function (int $count): void {
    }, 0);
  }

  public function testIntervalOfOneMillisecondIsAccepted(): void {
    $this->assertSame(1, ScreenController::validInterval(1));
  }

  /**
   * The widest line and the line count of a frame.
   *
   * @param string $frame
   *   The frame, stripped of its escape sequences.
   *
   * @return array{int, int}
   *   The columns and the rows.
   */
  protected function measure(string $frame): array {
    $lines = explode("\n", $frame);

    return [Ansi::blockWidth($lines), count($lines)];
  }

  /**
   * The frames a terminal was drawn, stripped of their escape sequences.
   *
   * @param \DrevOps\PhpTui\Testing\BufferedTerminal $terminal
   *   The terminal.
   *
   * @return list<string>
   *   The frames.
   */
  protected function frames(BufferedTerminal $terminal): array {
    /** @var non-empty-string $clear */
    $clear = TerminalControl::clear();

    return array_values(array_map(Ansi::strip(...), array_filter(explode($clear, $terminal->output()), static fn(string $frame): bool => $frame !== '')));
  }

  /**
   * The room a 1-field panel has on a terminal of a given size.
   *
   * @param int $columns
   *   The terminal columns.
   * @param int $rows
   *   The terminal rows.
   *
   * @return array{int, int}
   *   The columns and the rows a tick on that terminal is given.
   */
  protected static function room(int $columns, int $rows): array {
    $size = NULL;
    $panel = (new Panel('market', 'Market day'))->layout(new PanelLayout());
    $panel->in(RegionName::Content)->add(new Field('courier', 'Courier'));
    $tester = (new ScreenTester($panel))->columns($columns)->rows($rows)->live(static function (int $count, Size $given) use (&$size): void {
      $size = $given;
    });

    $tester->run(new Tick());

    if (!$size instanceof Size) {
      throw new \RuntimeException('The tick was never given a size.');
    }

    return [$size->columns, $size->rows];
  }

  /**
   * A tester over a panel, sized so a frame reads the same everywhere.
   */
  protected function tester(Panel $panel): ScreenTester {
    return (new ScreenTester($panel))->columns(60)->rows(14);
  }

  /**
   * More rows than any frame here has room for.
   *
   * @return list<\DrevOps\PhpTui\Block\Field>
   *   The fields.
   */
  protected function crates(int $count): array {
    $fields = [];

    for ($crate = 1; $crate <= $count; $crate++) {
      $fields[] = (new Field('crate_' . $crate, 'Crate ' . $crate))->default('Apples');
    }

    return $fields;
  }

  /**
   * A panel holding the given blocks.
   */
  protected function panel(Field|Markup ...$blocks): Panel {
    $panel = (new Panel('market', 'Market day'))->layout(new PanelLayout());

    foreach ($blocks as $block) {
      $panel->in(RegionName::Content)->add($block);
    }

    return $panel;
  }

}
