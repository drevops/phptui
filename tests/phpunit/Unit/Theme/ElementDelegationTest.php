<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Tests\Unit\Theme;

use DrevOps\PhpTui\Block\Guide;
use DrevOps\PhpTui\Tests\Fixtures\Theme\OceanTheme;
use DrevOps\PhpTui\Theme\DefaultTheme;
use DrevOps\PhpTui\Theme\MonoTheme;
use DrevOps\PhpTui\Theme\ThemeOption;
use DrevOps\PhpTui\Theme\ThemeOptions;
use DrevOps\PhpTui\Theme\Tone;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Tests that elements sharing one hue move together, and only together.
 *
 * An element carries its own styling, and where two of them must agree on a
 * colour they draw it from the same place - which is what lets a theme repaint
 * a family in a line without knowing an element exists.
 */
#[CoversClass(DefaultTheme::class)]
#[Group('theme')]
final class ElementDelegationTest extends TestCase {

  #[DataProvider('dataProviderElementsSharingOneHueAreDrawnAlike')]
  public function testElementsSharingOneHueAreDrawnAlike(\Closure $one, \Closure $other): void {
    // Colour on, so the assertion compares the painted bytes rather than the
    // plain text both would fall back to.
    $theme = new DefaultTheme(80);

    $this->assertSame($other($theme), $one($theme));
  }

  public static function dataProviderElementsSharingOneHueAreDrawnAlike(): \Iterator {
    yield 'the two titles' => [
      static fn(DefaultTheme $t): string => $t->panelTitle('Delivery'),
      static fn(DefaultTheme $t): string => $t->markupTitle('Delivery'),
    ];
    yield 'the three selectors' => [
      static fn(DefaultTheme $t): string => $t->fieldSelector(TRUE),
      static fn(DefaultTheme $t): string => $t->panelSelector(TRUE),
    ];
    yield 'the field and option selectors' => [
      static fn(DefaultTheme $t): string => $t->fieldSelector(TRUE),
      static fn(DefaultTheme $t): string => $t->fieldOptionSelector(TRUE),
    ];
    yield 'a value and a summary of values' => [
      static fn(DefaultTheme $t): string => $t->fieldValue('apple'),
      static fn(DefaultTheme $t): string => $t->panelSummary('apple'),
    ];
    yield 'a field description and a line of markup' => [
      static fn(DefaultTheme $t): string => $t->fieldDescription('Pick the produce.'),
      static fn(DefaultTheme $t): string => $t->markupLine('Pick the produce.'),
    ];
    yield 'a panel description and a line of markup' => [
      static fn(DefaultTheme $t): string => $t->panelDescription('Pick the produce.'),
      static fn(DefaultTheme $t): string => $t->markupLine('Pick the produce.'),
    ];
    yield 'the focused option and the caret' => [
      static fn(DefaultTheme $t): string => $t->fieldOption('█', FALSE, TRUE),
      static fn(DefaultTheme $t): string => $t->fieldCaret(),
    ];
    yield 'the rule and the option separator' => [
      static fn(DefaultTheme $t): string => $t->renderRule(),
      static fn(DefaultTheme $t): string => $t->fieldOptionSeparator(),
    ];
    yield 'the rule and the board rule' => [
      static fn(DefaultTheme $t): string => $t->boardRule(),
      static fn(DefaultTheme $t): string => $t->renderRule(),
    ];
    yield 'the progress spinner and the board spinner' => [
      static fn(DefaultTheme $t): string => $t->boardSpinner(3),
      static fn(DefaultTheme $t): string => $t->progressSpinner(3),
    ];
    yield 'accent board mark and the caret' => [
      static fn(DefaultTheme $t): string => $t->boardMark('█', '|', Tone::Accent),
      static fn(DefaultTheme $t): string => $t->fieldCaret(),
    ];
    yield 'success board text and a value' => [
      static fn(DefaultTheme $t): string => $t->boardText('apple', Tone::Success),
      static fn(DefaultTheme $t): string => $t->fieldValue('apple'),
    ];
    yield 'warning board mark and the overflow marker' => [
      static fn(DefaultTheme $t): string => $t->boardMark('▲', '^', Tone::Warning),
      static fn(DefaultTheme $t): string => $t->chromeOverflowMarker(TRUE),
    ];
    yield 'error board text and a field error' => [
      static fn(DefaultTheme $t): string => $t->boardText('apple', Tone::Error),
      static fn(DefaultTheme $t): string => $t->fieldError('apple'),
    ];
    yield 'the board divider and a muted mark' => [
      static fn(DefaultTheme $t): string => $t->boardDivider(),
      static fn(DefaultTheme $t): string => $t->boardMark('│', '|', Tone::Muted),
    ];
    yield 'the board ellipsis and a muted mark' => [
      static fn(DefaultTheme $t): string => $t->boardEllipsis(),
      static fn(DefaultTheme $t): string => $t->boardMark('…', '...', Tone::Muted),
    ];
    yield 'the through guide and the board divider' => [
      static fn(DefaultTheme $t): string => $t->boardGuide(Guide::Through),
      static fn(DefaultTheme $t): string => $t->boardDivider(),
    ];
    yield 'the branch guide and a muted mark' => [
      static fn(DefaultTheme $t): string => $t->boardGuide(Guide::Branch),
      static fn(DefaultTheme $t): string => $t->boardMark('├', '|-', Tone::Muted),
    ];
    yield 'the last guide and a muted mark' => [
      static fn(DefaultTheme $t): string => $t->boardGuide(Guide::Last),
      static fn(DefaultTheme $t): string => $t->boardMark('└', '`-', Tone::Muted),
    ];
  }

  #[DataProvider('dataProviderBoardGuidesAndEllipsisFollowTheDisplayMode')]
  public function testBoardGuidesAndEllipsisFollowTheDisplayMode(bool $unicode, string $branch, string $last, string $through, string $ellipsis): void {
    $theme = new DefaultTheme(80, ThemeOptions::create()->with(ThemeOption::Color, FALSE)->with(ThemeOption::Unicode, $unicode));

    $this->assertSame($branch, $theme->boardGuide(Guide::Branch));
    $this->assertSame($last, $theme->boardGuide(Guide::Last));
    $this->assertSame($through, $theme->boardGuide(Guide::Through));
    $this->assertSame($ellipsis, $theme->boardEllipsis());
  }

  public static function dataProviderBoardGuidesAndEllipsisFollowTheDisplayMode(): \Iterator {
    yield 'unicode' => [TRUE, '├', '└', '│', '…'];
    yield 'ascii' => [FALSE, '|-', '`-', '|', '...'];
  }

  #[DataProvider('dataProviderStrongBoardTextWrapsItsToneInBold')]
  public function testStrongBoardTextWrapsItsToneInBold(?Tone $tone, bool $color, string $expected): void {
    $this->assertSame($expected, (new DefaultTheme(80, ThemeOptions::create()->with(ThemeOption::Color, $color)))->boardText('apple', $tone, TRUE));
  }

  public static function dataProviderStrongBoardTextWrapsItsToneInBold(): \Iterator {
    yield 'no tone' => [NULL, TRUE, "\e[1mapple\e[0m"];
    yield 'a tone' => [Tone::Success, TRUE, "\e[1m\e[32mapple\e[0m\e[0m"];
    yield 'colour off' => [Tone::Success, FALSE, 'apple'];
  }

  public function testPlainBoardTextIsTheTextItself(): void {
    $theme = new DefaultTheme(80);

    $this->assertSame('apple', $theme->boardText('apple'));
    $this->assertSame('✓', $theme->boardMark('✓', '+'));
    $this->assertSame('+', (new DefaultTheme(80, ThemeOptions::create()->with(ThemeOption::Unicode, FALSE)))->boardMark('✓', '+'));
  }

  #[DataProvider('dataProviderRepaintingOneHueMovesEveryElementDrawnFromIt')]
  public function testRepaintingOneHueMovesEveryElementDrawnFromIt(\Closure $element): void {
    // A named theme states a palette and never names an element, so the palette
    // is the only thing carrying its colours through.
    $default = new DefaultTheme(80);
    $mono = new MonoTheme(80);

    $this->assertNotSame($element($default), $element($mono));
  }

  public static function dataProviderRepaintingOneHueMovesEveryElementDrawnFromIt(): \Iterator {
    yield 'field selector' => [static fn(DefaultTheme $t): string => $t->fieldSelector(TRUE)];
    yield 'field option selector' => [static fn(DefaultTheme $t): string => $t->fieldOptionSelector(TRUE)];
    yield 'field value' => [static fn(DefaultTheme $t): string => $t->fieldValue('apple')];
    yield 'field caret' => [static fn(DefaultTheme $t): string => $t->fieldCaret()];
    yield 'field option marker' => [static fn(DefaultTheme $t): string => $t->fieldOptionMarker(TRUE, TRUE)];
    yield 'chrome border' => [static fn(DefaultTheme $t): string => $t->chromeBorder('----')];
    yield 'chrome overflow marker' => [static fn(DefaultTheme $t): string => $t->chromeOverflowMarker(TRUE)];
    yield 'panel title' => [static fn(DefaultTheme $t): string => $t->panelTitle('Delivery')];
    yield 'progress spinner' => [static fn(DefaultTheme $t): string => $t->progressSpinner(0)];
    yield 'board success text' => [static fn(DefaultTheme $t): string => $t->boardText('apple', Tone::Success)];
    yield 'board warning mark' => [static fn(DefaultTheme $t): string => $t->boardMark('▲', '^', Tone::Warning)];
    yield 'board accent mark' => [static fn(DefaultTheme $t): string => $t->boardMark('●', '*', Tone::Accent)];
  }

  public function testTheTwoOverflowMarksAreDrawnAlikeAndStatedApart(): void {
    $theme = new DefaultTheme(80);

    // A list that outran its page and a region that outran its space read the
    // same here, so a reader learns one mark rather than two.
    $this->assertSame($theme->chromeOverflowMarker(TRUE), $theme->fieldOverflowMarker(TRUE));
    $this->assertSame($theme->chromeOverflowMarker(FALSE), $theme->fieldOverflowMarker(FALSE));

    $diverged = new class(80) extends DefaultTheme {

      /**
       * {@inheritdoc}
       */
      #[\Override]
      public function fieldOverflowMarker(bool $above): string {
        return $above ? '<<' : '>>';
      }

    };

    // They are still two elements, so restyling either leaves the other where
    // the theme left it.
    $this->assertSame('<<', $diverged->fieldOverflowMarker(TRUE));
    $this->assertSame($theme->chromeOverflowMarker(TRUE), $diverged->chromeOverflowMarker(TRUE));
  }

  public function testRestatingTheSharedOverflowMarkMovesBothElements(): void {
    $restated = new class(80) extends DefaultTheme {

      /**
       * {@inheritdoc}
       */
      #[\Override]
      protected function overflowMarker(bool $above): string {
        return $above ? '<<' : '>>';
      }

    };

    $this->assertSame('<<', $restated->chromeOverflowMarker(TRUE));
    $this->assertSame('>>', $restated->chromeOverflowMarker(FALSE));
    $this->assertSame('<<', $restated->fieldOverflowMarker(TRUE));
    $this->assertSame('>>', $restated->fieldOverflowMarker(FALSE));
  }

  public function testThemeSubclassReachesEveryElementThroughOneRepaintedHue(): void {
    // The fixture repaints the accent alone, and every element drawn from it
    // follows without the theme mentioning any of them.
    $ocean = new OceanTheme(80);
    $default = new DefaultTheme(80);

    $this->assertSame($ocean->panelTitle('Delivery'), $ocean->markupTitle('Delivery'));
    $this->assertNotSame($default->panelTitle('Delivery'), $ocean->panelTitle('Delivery'));
    $this->assertNotSame($default->fieldSelector(TRUE), $ocean->fieldSelector(TRUE));
    $this->assertNotSame($default->fieldCaret(), $ocean->fieldCaret());

    // What the accent does not reach is untouched.
    $this->assertSame($default->fieldValue('apple'), $ocean->fieldValue('apple'));
  }

}
