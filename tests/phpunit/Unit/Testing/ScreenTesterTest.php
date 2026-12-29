<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Tests\Unit\Testing;

use DrevOps\PhpTui\Answers\Answers;
use DrevOps\PhpTui\Answers\Provenance;
use DrevOps\PhpTui\Block\Buttons;
use DrevOps\PhpTui\Block\Field;
use DrevOps\PhpTui\Block\Markup;
use DrevOps\PhpTui\Block\Panel;
use DrevOps\PhpTui\Builder\Fixup;
use DrevOps\PhpTui\Builder\Form;
use DrevOps\PhpTui\Builder\PanelBuilder;
use DrevOps\PhpTui\CancelException;
use DrevOps\PhpTui\FormException;
use DrevOps\PhpTui\Handler\Context;
use DrevOps\PhpTui\Input\Action;
use DrevOps\PhpTui\Input\Hint;
use DrevOps\PhpTui\Input\Key;
use DrevOps\PhpTui\Input\KeyMapManager;
use DrevOps\PhpTui\Input\KeyName;
use DrevOps\PhpTui\Screen\Axis;
use DrevOps\PhpTui\Screen\Collector;
use DrevOps\PhpTui\Screen\ExternalEditor;
use DrevOps\PhpTui\Screen\Layout\AbstractLayout;
use DrevOps\PhpTui\Screen\Layout\LayoutManager;
use DrevOps\PhpTui\Screen\Layout\LayoutName;
use DrevOps\PhpTui\Screen\Layout\PanelLayout;
use DrevOps\PhpTui\Screen\Layout\RegionName;
use DrevOps\PhpTui\Screen\Session;
use DrevOps\PhpTui\Screen\Size;
use DrevOps\PhpTui\Terminal\Ansi;
use DrevOps\PhpTui\Terminal\Terminal;
use DrevOps\PhpTui\Testing\Background;
use DrevOps\PhpTui\Testing\Resize;
use DrevOps\PhpTui\Testing\ScreenTester;
use DrevOps\PhpTui\Testing\Tick;
use DrevOps\PhpTui\Tests\Fixtures\Screen\Layout\BareLayout;
use DrevOps\PhpTui\Tests\Fixtures\Screen\Layout\NumberedLayout;
use DrevOps\PhpTui\Tests\Fixtures\Screen\Layout\NumberedRegion;
use DrevOps\PhpTui\Tests\Fixtures\Screen\Layout\OrchardRegion;
use DrevOps\PhpTui\Tests\Traits\OpensSocketPairsTrait;
use DrevOps\PhpTui\Theme\Border;
use DrevOps\PhpTui\Theme\DefaultTheme;
use DrevOps\PhpTui\Theme\Mode;
use DrevOps\PhpTui\Theme\ThemeInterface;
use DrevOps\PhpTui\Theme\ThemeName;
use DrevOps\PhpTui\Theme\ThemeOption;
use DrevOps\PhpTui\Theme\ThemeOptions;
use DrevOps\PhpTui\Tui;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Tests the harness that drives a screen from scripted keystrokes.
 */
#[CoversClass(ScreenTester::class)]
#[Group('screen')]
final class ScreenTesterTest extends TestCase {

  use OpensSocketPairsTrait;

  protected function tearDown(): void {
    LayoutManager::reset();
  }

  #[DataProvider('dataProviderLayoutRegisteredAsDefaultArrangesTheScreen')]
  public function testLayoutRegisteredAsDefaultArrangesTheScreen(\Closure $pick): void {
    LayoutManager::register(LayoutName::Default, BareLayout::class);

    $tester = $pick($this->tester($this->panel(new Field('courier', 'Courier'))));
    $this->assertInstanceOf(ScreenTester::class, $tester);
    $tester->run();

    // The registered layout keeps no place for the trail, and the shipped one
    // draws the panel's title there.
    $this->assertStringContainsString('Courier', $tester->frame());
    $this->assertStringNotContainsString('Delivery', $tester->frame());
  }

  public static function dataProviderLayoutRegisteredAsDefaultArrangesTheScreen(): \Iterator {
    yield 'no layout named' => [static fn(ScreenTester $tester): ScreenTester => $tester];
    yield 'the shipped name' => [static fn(ScreenTester $tester): ScreenTester => $tester->layout(LayoutName::Default)];
  }

  public function testWatchedStreamWakesTheSessionUntilItIsUnwatched(): void {
    [$pipe, $child] = $this->socketPair();
    fwrite($child, 'Pears sorted');
    $calls = [];
    $tester = $this->tester($this->panel(new Field('courier', 'Courier')));

    $tester->watch($pipe, static function ($stream) use (&$calls): void {
      $calls[] = fread($stream, 64);
    });
    $tester->run();

    fwrite($child, 'Plums sorted');
    $tester->unwatch($pipe)->run();

    $this->assertSame(['Pears sorted'], $calls);

    fclose($pipe);
    fclose($child);
  }

  public function testEveryFrameThatReachedTheTerminalIsReadableAfterwards(): void {
    $tester = $this->tester($this->panel(new Field('courier', 'Courier')));
    $tester->run(Key::named(KeyName::Enter), Key::named(KeyName::Escape));

    $this->assertCount(3, $tester->frames());
    $this->assertStringContainsString('to accept', $tester->frame(1));

    // A negative index counts back from the frame the session ended on.
    $this->assertSame($tester->frame(2), $tester->frame(-1));
  }

  #[DataProvider('dataProviderFramesAreTheDrawnOnesWithEveryTheme')]
  public function testFramesAreTheDrawnOnesWithEveryTheme(ThemeName $theme, Mode $mode): void {
    $tester = $this->tester($this->panel(new Field('courier', 'Courier')))->theme($theme)->option(ThemeOption::Color, TRUE)->option(ThemeOption::Mode, $mode)->banner('Harvest week');
    $tester->run('x', Key::named(KeyName::Enter), Key::named(KeyName::Escape));

    $this->assertCount(4, $tester->frames());
    $this->assertStringContainsString('Harvest week', $tester->frame(0));

    // A frame and a region read at the same index come from the same frame.
    foreach ([1, 2, 3] as $at) {
      $this->assertStringContainsString($tester->region(RegionName::Footer, $at), $tester->frame($at));
    }

    $this->assertStringContainsString('to accept', $tester->frame(2));
    $this->assertSame($tester->frame(3), $tester->frame());
  }

  public static function dataProviderFramesAreTheDrawnOnesWithEveryTheme(): \Iterator {
    foreach (ThemeName::cases() as $theme) {
      foreach (Mode::cases() as $mode) {
        yield $theme->value . ', ' . $mode->value => [$theme, $mode];
      }
    }
  }

  public function testFramesCannotBeReadBeforeTheSessionRuns(): void {
    $tester = $this->tester($this->panel(new Field('courier', 'Courier')));

    $this->expectException(\LogicException::class);
    $this->expectExceptionMessage('Call run() before reading the results.');

    $tester->frames();
  }

  public function testAskingForFrameThatWasNeverDrawnSaysSo(): void {
    $tester = $this->tester($this->panel(new Field('courier', 'Courier')));
    $tester->run();

    $this->expectException(\LogicException::class);
    $this->expectExceptionMessage('The session drew 1 frames, so there is none at index 4.');

    $tester->frame(4);
  }

  #[DataProvider('dataProviderRegionIsWhatItDrewWithoutTheFrameAroundIt')]
  public function testRegionIsWhatItDrewWithoutTheFrameAroundIt(Border $style): void {
    $tester = $this->tester($this->panel(new Field('courier', 'Courier')))->border($style);
    $tester->run(Key::named(KeyName::Enter), Key::named(KeyName::Escape));

    $this->assertSame('Delivery', $tester->region(RegionName::Header));
    $this->assertSame('↑/↓ to move · ↵ to select · ESC to go back · Q to quit', $tester->region(RegionName::Footer, 0));
    $this->assertSame('↵ to accept · ESC to cancel', $tester->region(RegionName::Footer, 1));
    $this->assertStringStartsWith('❯ Courier  █', $tester->region(RegionName::Content, 1));

    // No line keeps the frame's edge or the spaces it was padded to, and the
    // blank rows the region was sized to are dropped from its end.
    $lines = explode("\n", $tester->region(RegionName::Content, 1));

    foreach ($lines as $line) {
      $this->assertStringNotContainsString('│', $line);
      $this->assertSame(rtrim($line), $line);
    }

    $this->assertNotSame('', end($lines));
  }

  public static function dataProviderRegionIsWhatItDrewWithoutTheFrameAroundIt(): \Iterator {
    yield 'no border' => [Border::None];
    yield 'line border' => [Border::Line];
  }

  public function testRegionDrawnInsideItsOwnBorderLeavesTheBorderOut(): void {
    $tester = $this->tester($this->panel(new Field('courier', 'Courier')))->layout(BoxedFooterLayoutFixture::class);
    $tester->run();

    $this->assertStringContainsString('┌', $tester->frame());
    $this->assertSame('↑/↓ to move · ↵ to select · ESC to go back · Q to quit', $tester->region(RegionName::Footer));
  }

  public function testRegionWithDialogOpenIsWhatTheDialogDrew(): void {
    $gift = (new Panel('gift', 'Gift options'))->layout(new PanelLayout());
    $gift->in(RegionName::Content)->add((new Field('note', 'Gift message'))->default('Enjoy'));
    $gift->buttons(new Buttons(TRUE, 'Save', 'Discard'))->modal();

    $tester = $this->tester($this->panel((new Field('item', 'Item'))->default('Pear'), $gift))->rows(16);
    $tester->run(Key::named(KeyName::Down), Key::named(KeyName::Enter));

    $this->assertSame('Gift options', $tester->region(RegionName::Header));
    $this->assertSame("❯ Gift message  Enjoy\n\n  [ Save ]  [ Discard ]", $tester->region(RegionName::Content));
  }

  public function testRegionOfTheFacadeScreenLeavesItsBorderOut(): void {
    $tester = $this->facadeTester(new Tui($this->form()));
    $tester->run();

    $this->assertStringStartsWith('╭', $tester->frame());
    $this->assertSame('Delivery', $tester->region(RegionName::Header));
    $this->assertStringStartsWith('❯ Courier ›', $tester->region(RegionName::Content));
  }

  public function testRegionsAreReadFromTheLastRunOnly(): void {
    $tester = $this->tester($this->panel(new Field('courier', 'Courier')));
    $tester->run(Key::named(KeyName::Enter), Key::named(KeyName::Escape));
    $tester->run();

    $this->expectException(\LogicException::class);
    $this->expectExceptionMessage('The session drew 1 frames, so there is none at index 1.');

    $tester->region(RegionName::Header, 1);
  }

  public function testAskingForRegionTheFrameDidNotDrawSaysSo(): void {
    $tester = $this->tester($this->panel(new Field('courier', 'Courier')));
    $tester->run();

    $this->expectException(\LogicException::class);
    $this->expectExceptionMessage('Frame -1 drew no region "sidebar"; it drew: header, content, footer.');

    $tester->region(OrchardRegion::Sidebar);
  }

  public function testBannerFrameDrawsNoRegion(): void {
    $tester = $this->tester($this->panel(new Field('courier', 'Courier')))->banner('Harvest week');
    $tester->run('x');

    $this->assertSame('Delivery', $tester->region(RegionName::Header, 1));

    $this->expectException(\LogicException::class);
    $this->expectExceptionMessage('Frame 0 drew no region "header"; it drew: none.');

    $tester->region(RegionName::Header, 0);
  }

  public function testRegionCannotBeReadBeforeTheSessionRuns(): void {
    $tester = $this->tester($this->panel(new Field('courier', 'Courier')));

    $this->expectException(\LogicException::class);
    $this->expectExceptionMessage('Call run() before reading the results.');

    $tester->region(RegionName::Header);
  }

  public function testResultsCannotBeReadBeforeTheSessionRuns(): void {
    $tester = $this->tester($this->panel(new Field('courier', 'Courier')));

    $this->expectException(\LogicException::class);
    $this->expectExceptionMessage('Call run() before reading the results.');

    $tester->answers();
  }

  public function testOutputCannotBeReadBeforeTheSessionRuns(): void {
    $tester = $this->tester($this->panel(new Field('courier', 'Courier')));

    $this->expectException(\LogicException::class);
    $this->expectExceptionMessage('Call run() before reading the results.');

    $tester->output();
  }

  public function testWhatWasOnScreenSurvivesAnAbandonedSession(): void {
    $tester = $this->tester($this->panel(new Field('courier', 'Courier')));

    try {
      $tester->run(Key::named(KeyName::Down), Key::named(KeyName::Right), Key::named(KeyName::Enter));
    }
    catch (CancelException) {
      // The session collected nothing, but it drew plenty.
    }

    $this->assertStringContainsString('[ Cancel ]', $tester->display());

    $this->expectException(\LogicException::class);

    $tester->answers();
  }

  public function testDisplayIsTheOutputWithoutItsEscapeSequences(): void {
    $tester = $this->tester($this->panel(new Field('courier', 'Courier')))->option(ThemeOption::Color, TRUE);
    $tester->run();

    // Colour on, so the raw output carries the sequences the display drops.
    $this->assertStringContainsString("\033[", $tester->output());
    $this->assertStringNotContainsString("\033[", $tester->display());
  }

  public function testTheThemeTheBlocksDrawThroughCanBeReplaced(): void {
    $tester = $this->tester($this->panel(new Field('courier', 'Courier')))
      ->theme(new DefaultTheme(40, ThemeOptions::create()->with(ThemeOption::Color, FALSE)->with(ThemeOption::Unicode, FALSE)));

    $tester->run();

    // The ASCII stand-in rather than the glyph, because the theme said so.
    $this->assertStringContainsString('> Courier', $tester->frame());
  }

  public function testTheKeysTheScreenAnswersToCanBeRetuned(): void {
    $weight = new Field('weight', 'Basket weight');
    $tester = $this->tester($this->panel(new Field('courier', 'Courier'), $weight))->keys(KeyMapManager::create('vim'));

    $tester->run(Key::char('j'));

    $this->assertTrue($weight->isFocused());
  }

  public function testWhatResolvesTheOpeningAnswersCanBeSupplied(): void {
    $panel = $this->panel(
      (new Field('courier', 'Courier'))->default('Valley Runs'),
      (new Field('label', 'Crate label'))->default('none'),
    );

    $tester = $this->tester($panel)->collector(new Collector(NULL, [new Fixup(set: 'label', from: 'courier')]));

    $this->assertSame('Valley Runs', $tester->run()->value('label'));
  }

  public function testTheRunTheSessionBelongsToCanBeSet(): void {
    $panel = $this->panel((new Field('courier', 'Courier'))->discover(static fn(Context $context): string => 'Runs from ' . $context->directory));

    $tester = $this->tester($panel)->context(new Context('/orchard', [], TRUE));
    $answers = $tester->run();

    $this->assertSame('Runs from /orchard', $answers->value('courier'));
    $this->assertSame(Provenance::Detected, $answers->provenanceOf('courier'));
  }

  public function testValuesCanBeSuppliedAsTheCallerOfTheFormWould(): void {
    $tester = $this->tester($this->panel(new Field('courier', 'Courier')))->supplied(['courier' => 'Coast Runs']);

    $this->assertSame('Coast Runs', $tester->run()->value('courier'));
  }

  public function testTheLayoutTheScreenIsArrangedByCanBePicked(): void {
    $tester = $this->tester($this->panel(new Field('courier', 'Courier')))->layout(TallHeaderLayoutFixture::class);
    $tester->run();

    $lines = explode("\n", $tester->frame());

    // The header takes two rows here, so what follows it starts a row later.
    $this->assertSame('Delivery', rtrim($lines[0]));
    $this->assertSame('', rtrim($lines[1]));
    $this->assertStringContainsString('Courier', $lines[2]);
  }

  public function testTheFrameCanBeDrawnInsideBorder(): void {
    $tester = $this->tester($this->panel(new Field('courier', 'Courier')))->border(Border::Line);
    $tester->run();

    $this->assertStringStartsWith('┌', $tester->frame());
  }

  public function testTheLastFrameCanBeLeftOnScreen(): void {
    $tester = $this->tester($this->panel(new Field('courier', 'Courier')))->clearOnExit(FALSE);
    $tester->run();

    // Nothing was written after the frame, so it is still what a reader sees.
    $this->assertStringContainsString($tester->frame(), $tester->display());
    $this->assertSame(1, substr_count($tester->display(), 'Delivery'));
  }

  public function testTheTerminalSizeDecidesWhatFits(): void {
    $tester = $this->tester($this->panel(new Field('courier', 'Courier')))->columns(30)->rows(5);
    $tester->run();

    $lines = explode("\n", $tester->frame());

    $this->assertCount(5, $lines);
    $this->assertSame(30, Ansi::width($lines[0]));
  }

  public function testLiveSessionTicksAtEachScriptedTimeout(): void {
    $counts = [];
    $tester = $this->tester($this->panel(new Field('courier', 'Courier')))->live(static function (int $count) use (&$counts): void {
      $counts[] = $count;
    }, 100);

    $tester->run(new Tick(), new Tick());

    $this->assertSame([1, 2], $counts);
  }

  public function testLiveSessionTicksInTheBackgroundAfterSuspend(): void {
    $counts = [];
    $tester = $this->tester($this->panel(new Field('courier', 'Courier')))->live(static function (int $count) use (&$counts): void {
      $counts[] = $count;
    });

    $tester->run(Key::named(KeyName::Suspend), new Background(), new Tick(), new Tick(), Key::named(KeyName::Up));

    $this->assertSame([1, 2], $counts);
    $this->assertCount(3, $tester->frames());
  }

  public function testNamedThemeIsRebuiltForTheResizedWidth(): void {
    $tester = $this->tester($this->panel(new Field('courier', 'Courier')))->theme(ThemeName::Default)->live(static function (int $count): void {
    });

    $tester->run(new Resize(40, 10));

    $this->assertSame(60, Ansi::width(explode("\n", $tester->frame(0))[0]));
    $this->assertSame(40, Ansi::width(explode("\n", $tester->frame(1))[0]));
  }

  public function testGivenThemeKeepsItsWidthAcrossResize(): void {
    $tester = $this->tester($this->panel(new Field('courier', 'Courier')))->theme(new DefaultTheme(60, ThemeOptions::create()->with(ThemeOption::Color, FALSE)))->live(static function (int $count): void {
    });

    $tester->run(new Resize(40, 10));

    $this->assertSame(Ansi::width(explode("\n", $tester->frame(0))[0]), Ansi::width(explode("\n", $tester->frame(1))[0]));
  }

  public function testLiveIntervalBelowOneMillisecondIsRefused(): void {
    $this->expectException(FormException::class);
    $this->expectExceptionMessage('The tick interval must be at least 1 millisecond.');

    $this->tester($this->panel(new Field('courier', 'Courier')))->live(static function (int $count): void {
    }, 0);
  }

  public function testWidthNoFrameCouldBeLaidOutToIsRefused(): void {
    $this->expectException(FormException::class);
    $this->expectExceptionMessage('The terminal width must be at least 1 column.');

    $this->tester($this->panel(new Field('courier', 'Courier')))->columns(0);
  }

  public function testFacadeLayoutArrangesTheScreen(): void {
    $tui = (new Tui($this->form()))->layout(TallHeaderLayoutFixture::class);

    $tester = $this->facadeTester($tui);
    $tester->run();

    $lines = explode("\n", $tester->frame());

    // The facade's theme draws its rounded border, and inside it the header
    // takes 2 rows, so what follows it starts a row later.
    $this->assertStringStartsWith('╭', $lines[0]);
    $this->assertSame('│ Delivery', rtrim(rtrim($lines[1], '│')));
    $this->assertSame('│', rtrim(rtrim($lines[2], '│')));
    $this->assertStringContainsString('Courier', $lines[3]);
  }

  public function testFacadePlacedBlocksAreDrawn(): void {
    $tui = (new Tui($this->form()))->place(RegionName::Footer, new Markup('note', 'v1.2'), tail: TRUE)->flow(RegionName::Footer, Axis::Columns);

    $tester = $this->facadeTester($tui)->columns(80);
    $tester->run();

    $this->assertMatchesRegularExpression('/to quit +v1\.2 /', $tester->frame());
  }

  public function testFacadeKeysAreTheOnesTheScreenAnswersTo(): void {
    $tui = (new Tui($this->form()))->keys('vim');

    $tester = $this->facadeTester($tui);
    $tester->run(Key::char('j'), Key::named(KeyName::Enter));

    // Down to the second panel, then into it.
    $this->assertStringContainsString('Crate label', $tester->frame());
  }

  public function testFacadeLiveTickRunsAtEachScriptedTimeout(): void {
    $counts = [];
    $tui = (new Tui($this->form()))->live(static function (int $count) use (&$counts): void {
      $counts[] = $count;
    }, 100);

    $this->facadeTester($tui)->run(new Tick(), new Tick());

    $this->assertSame([1, 2], $counts);
  }

  public function testFacadeFitRunsBeforeTheFirstFrame(): void {
    $rows = [];
    $tui = (new Tui($this->form()))->fit(static function (Size $size) use (&$rows): void {
      $rows[] = $size->rows;
    });

    $this->facadeTester($tui)->run();

    $this->assertCount(1, $rows);
    $this->assertGreaterThan(0, $rows[0]);
  }

  public function testFitRunsBeforeTheFirstFrame(): void {
    $room = new Markup('room', 'Room unknown');
    $tester = $this->tester($this->panel($room))->fit(static function (Size $size) use ($room): void {
      $room->body(sprintf('Room: %d rows', $size->rows));
    });

    $tester->run();

    $this->assertStringNotContainsString('Room unknown', $tester->frame(0));
    $this->assertStringContainsString('Room: ', $tester->frame(0));
  }

  public function testFacadeWatchedStreamWakesTheSession(): void {
    [$pipe, $child] = $this->socketPair();
    fwrite($child, 'Pears sorted');
    $calls = [];
    $tui = (new Tui($this->form()))->watch($pipe, static function ($stream) use (&$calls): void {
      $calls[] = fread($stream, 64);
    });

    $this->facadeTester($tui)->run();

    $this->assertSame(['Pears sorted'], $calls);

    fclose($pipe);
    fclose($child);
  }

  public function testFacadeFixupsSettleTheAnswers(): void {
    $form = $this->form()->fixup(new Fixup(set: 'label', from: 'courier'));

    $answers = $this->facadeTester(new Tui($form))->run();

    $this->assertSame('Valley Runs', $answers->value('label'));
  }

  public function testFacadeChromeSettingsApply(): void {
    $tui = (new Tui($this->form()))->clearOnExit(FALSE)->footer(FALSE);

    $tester = $this->facadeTester($tui);
    $tester->run();

    // Nothing was written after the frame, so it is still what a reader sees.
    $this->assertStringContainsString($tester->frame(), $tester->display());
    $this->assertSame(1, substr_count($tester->display(), 'Delivery'));
    $this->assertStringNotContainsString('to quit', $tester->frame());
  }

  public function testFacadeHintsAreTheOnesTheFooterAdvertises(): void {
    $tui = (new Tui($this->form()))->hints(static fn(array $hints): array => [new Hint('weigh the crate', Action::Quit)]);

    $tester = $this->facadeTester($tui);
    $tester->run();

    $this->assertStringContainsString('to weigh the crate', $tester->frame());
    $this->assertStringNotContainsString('to quit', $tester->frame());
  }

  public function testFacadeQuitConfirmationRunsBeforeTheQuitKeyLeaves(): void {
    $asked = 0;
    $tui = (new Tui($this->form()))->confirmQuit(static function (Answers $answers, Session $session) use (&$asked): bool {
      $asked++;
      $session->close('left');

      return FALSE;
    });

    $answers = $this->facadeTester($tui)->run('q');

    $this->assertSame(1, $asked);
    $this->assertSame('left', $answers->result);
  }

  public function testFacadeBannerIsShownUnlessTheTesterStatesOne(): void {
    $form = $this->form()->banner('Orchard deliveries');

    $tester = $this->facadeTester(new Tui($form));
    $tester->run();
    $this->assertStringContainsString('Orchard deliveries', $tester->frame(0));

    $tester->banner('Harvest week', '2.0')->run();
    $this->assertStringContainsString('Harvest week', $tester->frame(0));
    $this->assertStringContainsString('2.0', $tester->frame(0));
  }

  public function testFacadePlacesAndFlowsIntegerBackedRegion(): void {
    $tui = (new Tui($this->form()))
      ->layout(NumberedLayout::class)
      ->place(NumberedRegion::Stall, new Markup('note', 'Stall 7'))
      ->flow(NumberedRegion::Stall, Axis::Columns);

    $tester = $this->facadeTester($tui);
    $tester->run();

    $this->assertSame('Stall 7', $tester->region(NumberedRegion::Stall));
  }

  #[DataProvider('dataProviderFacadeOptionsDecideTheFrameWidth')]
  public function testFacadeOptionsDecideTheFrameWidth(bool $fullscreen, ThemeOptions $options, int $expected): void {
    $tui = (new Tui($this->form()))->fullscreen($fullscreen);

    $tester = $this->facadeTester($tui)->columns(100);

    foreach ($options->entries() as [$option, $value]) {
      $tester->option($option, $value);
    }

    $tester->run();

    $this->assertSame($expected, Ansi::width(explode("\n", $tester->frame())[0]));
  }

  /**
   * The facade's fullscreen switch, the tester's options and the frame width.
   *
   * @return \Iterator<string, array{bool, \DrevOps\PhpTui\Theme\ThemeOptions, int}>
   *   The cases.
   */
  public static function dataProviderFacadeOptionsDecideTheFrameWidth(): \Iterator {
    yield 'facade fullscreen' => [TRUE, ThemeOptions::create(), 100];
    yield 'facade not fullscreen' => [FALSE, ThemeOptions::create(), ThemeInterface::DEFAULT_WIDTH];
    yield 'tester option wins over the facade' => [TRUE, ThemeOptions::create()->with(ThemeOption::Fullscreen, FALSE), ThemeInterface::DEFAULT_WIDTH];
  }

  public function testFacadeSettingMadeAfterTheTesterWasBuiltApplies(): void {
    $tui = new Tui($this->form());
    $tester = $this->facadeTester($tui)->columns(100);

    $tui->fullscreen();
    $tester->run();

    $this->assertSame(100, Ansi::width(explode("\n", $tester->frame())[0]));
  }

  #[DataProvider('dataProviderFacadeColourIsDrawnOnlyWhenForced')]
  public function testFacadeColourIsDrawnOnlyWhenForced(?bool $color, bool $expected): void {
    $tui = (new Tui($this->form()))->color($color);

    $tester = $this->facadeTester($tui);
    $tester->run();

    $this->assertSame($expected, preg_match('/\033\[[0-9;]*m/', $tester->output()) === 1);
  }

  /**
   * The facade's colour switch and whether the output carries colour.
   *
   * @return \Iterator<string, array{bool|null, bool}>
   *   The cases.
   */
  public static function dataProviderFacadeColourIsDrawnOnlyWhenForced(): \Iterator {
    yield 'left to detection' => [NULL, FALSE];
    yield 'forced on' => [TRUE, TRUE];
    yield 'forced off' => [FALSE, FALSE];
  }

  public function testFacadeGlyphSwitchApplies(): void {
    $tui = (new Tui($this->form()))->unicode(FALSE);

    $tester = $this->facadeTester($tui);
    $tester->run();

    $this->assertStringContainsString('> Courier', $tester->frame());
  }

  public function testTesterThemeReplacesTheFacadeTheme(): void {
    $tester = $this->facadeTester(new Tui($this->form()))->theme(new DefaultTheme(40, ThemeOptions::create()->with(ThemeOption::Color, FALSE)->with(ThemeOption::Unicode, FALSE)));
    $tester->run();

    $this->assertStringContainsString('> Courier', $tester->frame());
  }

  public function testTesterSuppliedValuesReachTheFacadeSession(): void {
    $answers = $this->facadeTester(new Tui($this->form()))->supplied(['courier' => 'Coast Runs'])->run();

    $this->assertSame('Coast Runs', $answers->value('courier'));
  }

  public function testTesterEditorReachesTheFacadeSession(): void {
    $form = Form::create('Delivery')->panel('Notes', 'notes_panel', static function (PanelBuilder $p): void {
      $p->textarea('Packing notes', 'notes')->default('Weighed')->externalEditor();
    });
    $editor = new ScreenTesterEditorFixture();

    $answers = $this->facadeTester(new Tui($form))->externalEditor($editor)->run(Key::named(KeyName::Enter), Key::named(KeyName::Enter), Key::char("\x05"), Key::named(KeyName::Tab));

    $this->assertSame(1, $editor->edits);
    $this->assertSame('Weighed at the bench', $answers->value('notes'));
  }

  #[DataProvider('dataProviderFacadeOwnedSettingIsRefused')]
  public function testFacadeOwnedSettingIsRefused(string $setter, \Closure $call): void {
    $tester = $this->facadeTester(new Tui($this->form()));

    $this->expectException(\LogicException::class);
    $this->expectExceptionMessage(sprintf('The Tui the tester was built from owns the setting %s() changes; configure the Tui instead.', $setter));

    $call($tester);
  }

  /**
   * Every setting a facade owns, and a call making it on the tester.
   *
   * @return \Iterator<string, array{string, \Closure(\DrevOps\PhpTui\Testing\ScreenTester): mixed}>
   *   The cases.
   */
  public static function dataProviderFacadeOwnedSettingIsRefused(): \Iterator {
    $stream = fopen('php://memory', 'r');
    yield 'keys' => ['keys', static fn(ScreenTester $t): ScreenTester => $t->keys(KeyMapManager::create('vim'))];
    yield 'collector' => ['collector', static fn(ScreenTester $t): ScreenTester => $t->collector(new Collector())];
    yield 'context' => ['context', static fn(ScreenTester $t): ScreenTester => $t->context(new Context())];
    yield 'layout' => ['layout', static fn(ScreenTester $t): ScreenTester => $t->layout(LayoutName::Default)];
    yield 'border' => ['border', static fn(ScreenTester $t): ScreenTester => $t->border(Border::Line)];
    yield 'clearOnExit' => ['clearOnExit', static fn(ScreenTester $t): ScreenTester => $t->clearOnExit(FALSE)];
    yield 'footer' => ['footer', static fn(ScreenTester $t): ScreenTester => $t->footer(FALSE)];
    yield 'live' => ['live', static fn(ScreenTester $t): ScreenTester => $t->live(static function (int $count): void {
    })];
    yield 'fit' => ['fit', static fn(ScreenTester $t): ScreenTester => $t->fit(static function (Size $size): void {
    })];
    yield 'watch' => ['watch', static fn(ScreenTester $t): ScreenTester => $t->watch($stream, static function ($s): void {
    })];
    yield 'unwatch' => ['unwatch', static fn(ScreenTester $t): ScreenTester => $t->unwatch($stream)];
    yield 'hints' => ['hints', static fn(ScreenTester $t): ScreenTester => $t->hints(static fn(array $hints): array => $hints)];
    yield 'confirmQuit' => ['confirmQuit', static fn(ScreenTester $t): ScreenTester => $t->confirmQuit(static fn(): bool => TRUE)];
  }

  /**
   * A tester over a facade, sized so a frame reads the same everywhere.
   */
  protected function facadeTester(Tui $tui): ScreenTester {
    return ScreenTester::fromTui($tui)->columns(60)->rows(10);
  }

  /**
   * A form of 2 panels whose fields open on defaults.
   */
  protected function form(): Form {
    return Form::create('Delivery')
      ->panel('Courier', 'courier_panel', static function (PanelBuilder $p): void {
        $p->text('Courier', 'courier')->default('Valley Runs');
      })
      ->panel('Label', 'label_panel', static function (PanelBuilder $p): void {
        $p->text('Crate label', 'label')->default('none');
      });
  }

  /**
   * A tester over a panel, sized so a frame reads the same everywhere.
   */
  protected function tester(Panel $panel): ScreenTester {
    return (new ScreenTester($panel))->columns(60)->rows(10);
  }

  /**
   * A panel holding the given blocks in its content region.
   */
  protected function panel(object ...$blocks): Panel {
    $panel = (new Panel('main', 'Delivery'))->layout(new PanelLayout());

    foreach ($blocks as $block) {
      /** @var \DrevOps\PhpTui\Block\BlockInterface $block */
      $panel->in(RegionName::Content)->add($block);
    }

    return $panel;
  }

}

/**
 * A layout whose header takes two rows rather than one.
 */
final class TallHeaderLayoutFixture extends AbstractLayout {

  /**
   * Construct the layout.
   */
  public function __construct() {
    parent::__construct(Axis::Rows);

    $this->region(RegionName::Header)->fixed(2);
    $this->region(RegionName::Content)->scrolls();
    $this->region(RegionName::Footer)->fixed(1);
  }

}

/**
 * A layout whose footer is drawn inside a border of its own.
 */
final class BoxedFooterLayoutFixture extends AbstractLayout {

  /**
   * Construct the layout.
   */
  public function __construct() {
    parent::__construct(Axis::Rows);

    $this->region(RegionName::Header)->fixed(1);
    $this->region(RegionName::Content)->scrolls();
    $this->region(RegionName::Footer)->fixed(3)->border(style: Border::Line);
  }

}

/**
 * An editor of the reader's own that answers without launching anything.
 */
final class ScreenTesterEditorFixture extends ExternalEditor {

  /**
   * The number of times the session handed a buffer to the editor.
   */
  public int $edits = 0;

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function isAvailable(): bool {
    return TRUE;
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function edit(string $initial, ?Terminal $terminal = NULL): string {
    $this->edits++;

    return $initial . ' at the bench';
  }

}
