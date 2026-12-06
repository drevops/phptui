<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Tests\Unit\Theme;

use DrevOps\PhpTui\Block\Guide;
use DrevOps\PhpTui\Input\KeyName;
use DrevOps\PhpTui\Tests\Fixtures\Theme\FloorTheme;
use DrevOps\PhpTui\Theme\AbstractTheme;
use DrevOps\PhpTui\Theme\Tone;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Tests the floor: every element answered with nothing but what it was given.
 */
#[CoversClass(AbstractTheme::class)]
#[Group('theme')]
final class AbstractThemeTest extends TestCase {

  #[DataProvider('dataProviderEveryStyledElementHandsBackTheStringItWasGiven')]
  public function testEveryStyledElementHandsBackTheStringItWasGiven(\Closure $draw): void {
    $this->assertSame('Orchard', $draw(new FloorTheme()));
  }

  public static function dataProviderEveryStyledElementHandsBackTheStringItWasGiven(): \Iterator {
    yield 'chrome border' => [static fn(FloorTheme $t): string => $t->chromeBorder('Orchard')];
    yield 'breadcrumb label' => [static fn(FloorTheme $t): string => $t->breadcrumbLabel('Orchard')];
    yield 'legend key' => [static fn(FloorTheme $t): string => $t->legendKey('Orchard')];
    yield 'legend description' => [static fn(FloorTheme $t): string => $t->legendDescription('Orchard')];
    yield 'field label' => [static fn(FloorTheme $t): string => $t->fieldLabel('Orchard')];
    yield 'field value' => [static fn(FloorTheme $t): string => $t->fieldValue('Orchard')];
    yield 'field badge' => [static fn(FloorTheme $t): string => $t->fieldBadge('Orchard')];
    yield 'field description' => [static fn(FloorTheme $t): string => $t->fieldDescription('Orchard')];
    yield 'field option note' => [static fn(FloorTheme $t): string => $t->fieldOptionNote('Orchard')];
    yield 'field option description' => [static fn(FloorTheme $t): string => $t->fieldOptionDescription('Orchard')];
    yield 'field error' => [static fn(FloorTheme $t): string => $t->fieldError('Orchard')];
    yield 'field draft' => [static fn(FloorTheme $t): string => $t->fieldDraft('Orchard')];
    yield 'field state' => [static fn(FloorTheme $t): string => $t->fieldState('Orchard')];
    yield 'field caption' => [static fn(FloorTheme $t): string => $t->fieldCaption('Orchard')];
    yield 'panel title' => [static fn(FloorTheme $t): string => $t->panelTitle('Orchard')];
    yield 'markup title' => [static fn(FloorTheme $t): string => $t->markupTitle('Orchard')];
    yield 'markup line' => [static fn(FloorTheme $t): string => $t->markupLine('Orchard')];
    yield 'progress caption' => [static fn(FloorTheme $t): string => $t->progressCaption('Orchard')];
    yield 'board text' => [static fn(FloorTheme $t): string => $t->boardText('Orchard')];
    yield 'board text in a strong tone' => [static fn(FloorTheme $t): string => $t->boardText('Orchard', Tone::Success, TRUE)];
  }

  #[DataProvider('dataProviderEveryGlyphFallsBackToWhatAsciiCanDraw')]
  public function testEveryGlyphFallsBackToWhatAsciiCanDraw(\Closure $draw): void {
    // Nothing outside ASCII, because the floor declares no Unicode - and every
    // mark still reads, because a form has to be usable without one.
    $drawn = (string) $draw(new FloorTheme());

    $this->assertSame($drawn, preg_replace('/[^\x20-\x7E]/', '', $drawn));
  }

  public static function dataProviderEveryGlyphFallsBackToWhatAsciiCanDraw(): \Iterator {
    yield 'overflow marker above' => [static fn(FloorTheme $t): string => $t->chromeOverflowMarker(TRUE)];
    yield 'overflow marker below' => [static fn(FloorTheme $t): string => $t->chromeOverflowMarker(FALSE)];
    yield 'field overflow marker above' => [static fn(FloorTheme $t): string => $t->fieldOverflowMarker(TRUE)];
    yield 'field overflow marker below' => [static fn(FloorTheme $t): string => $t->fieldOverflowMarker(FALSE)];
    yield 'breadcrumb separator' => [static fn(FloorTheme $t): string => $t->breadcrumbSeparator()];
    yield 'legend separator' => [static fn(FloorTheme $t): string => $t->legendSeparator()];
    yield 'field selector' => [static fn(FloorTheme $t): string => $t->fieldSelector(TRUE)];
    yield 'field help marker' => [static fn(FloorTheme $t): string => $t->fieldHelpMarker()];
    yield 'field option selector' => [static fn(FloorTheme $t): string => $t->fieldOptionSelector(TRUE)];
    yield 'field option marker chosen' => [static fn(FloorTheme $t): string => $t->fieldOptionMarker(TRUE)];
    yield 'field option marker unchosen' => [static fn(FloorTheme $t): string => $t->fieldOptionMarker(FALSE)];
    yield 'field option marker exclusive' => [static fn(FloorTheme $t): string => $t->fieldOptionMarker(TRUE, TRUE)];
    yield 'field option separator' => [static fn(FloorTheme $t): string => $t->fieldOptionSeparator()];
    yield 'field caret' => [static fn(FloorTheme $t): string => $t->fieldCaret()];
    yield 'field mask' => [static fn(FloorTheme $t): string => $t->fieldMask()];
    yield 'field loading' => [static fn(FloorTheme $t): string => $t->fieldLoading()];
    yield 'field scale' => [static fn(FloorTheme $t): string => $t->fieldScale(3, 1, 5, 'Fair')];
    yield 'panel selector' => [static fn(FloorTheme $t): string => $t->panelSelector(TRUE)];
    yield 'panel descend' => [static fn(FloorTheme $t): string => $t->panelDescend()];
    yield 'panel summary separator' => [static fn(FloorTheme $t): string => $t->panelSummarySeparator()];
    yield 'markup bullet' => [static fn(FloorTheme $t): string => $t->markupBullet()];
    yield 'key glyph' => [static fn(FloorTheme $t): string => $t->keyGlyph(KeyName::Escape)];
    yield 'progress spinner' => [static fn(FloorTheme $t): string => $t->progressSpinner(0)];
    yield 'progress track' => [static fn(FloorTheme $t): string => $t->progressTrack(4, 10)];
    yield 'board mark' => [static fn(FloorTheme $t): string => $t->boardMark('✓', '+', Tone::Success)];
    yield 'board spinner' => [static fn(FloorTheme $t): string => $t->boardSpinner(3)];
    yield 'board divider' => [static fn(FloorTheme $t): string => $t->boardDivider()];
    yield 'board rule' => [static fn(FloorTheme $t): string => $t->boardRule()];
    yield 'board ellipsis' => [static fn(FloorTheme $t): string => $t->boardEllipsis()];
    yield 'board guide' => [static fn(FloorTheme $t): string => $t->boardGuide(Guide::Last)];
  }

  #[DataProvider('dataProviderEveryPassageSpanHandsBackItsText')]
  public function testEveryPassageSpanHandsBackItsText(\Closure $draw): void {
    // A passage with nothing to style it is the passage, and a target nothing
    // can follow is written out rather than dropped with its styling.
    $this->assertSame('Orchard', $draw(new FloorTheme()));
  }

  public static function dataProviderEveryPassageSpanHandsBackItsText(): \Iterator {
    yield 'strong' => [static fn(FloorTheme $t): string => $t->markupStrong('Orchard')];
    yield 'emphasis' => [static fn(FloorTheme $t): string => $t->markupEmphasis('Orchard')];
    yield 'code' => [static fn(FloorTheme $t): string => $t->markupCode('Orchard')];
    yield 'panel description' => [static fn(FloorTheme $t): string => $t->panelDescription('Orchard')];
    yield 'panel summary' => [static fn(FloorTheme $t): string => $t->panelSummary('Orchard')];
    yield 'option match' => [static fn(FloorTheme $t): string => $t->fieldOptionMatch('Orchard')];
  }

  public function testFloorWritesOutTargetItCannotFollow(): void {
    $this->assertSame('Guide (https://example.com/guide)', (new FloorTheme())->markupLink('Guide', 'https://example.com/guide'));
  }

  public function testFloorTypesTheDraftAroundTheCaretAndSuppressesTheCompletion(): void {
    // Text nobody typed reads as text somebody did without something to set it
    // apart, and the floor has nothing to set it apart with.
    $floor = new FloorTheme();

    $this->assertSame('ab|cd', $floor->fieldInput('ab', 'cd', 'ef'));
    $this->assertSame('', $floor->fieldGhost('ef'));
  }

  public function testFloorLaysEveryRowOutAgainstTheSameGutter(): void {
    // A theme that would rather draw a flat list answers with no gutter at all.
    $this->assertSame('', (new FloorTheme())->chromeIndent(2));
  }

  public function testFloorKeepsOneColumnBetweenTwoThingsDrawnSideBySide(): void {
    // The floor draws no decoration, but two windows run against each other
    // read as one, so the least that keeps them apart is still spent.
    $this->assertSame(1, (new FloorTheme())->chromeGutter());
  }

  public function testGuidanceOpensWithMarkNothingCanStrip(): void {
    // Neither hue nor slant survives here, and a constraint sits directly under
    // an option's own text, so a mark is the one cue left to tell them apart.
    $floor = new FloorTheme();

    $this->assertSame('> Orchard', $floor->fieldConstraint('Orchard'));
    $this->assertNotSame($floor->fieldOptionDescription('Orchard'), $floor->fieldConstraint('Orchard'));
  }

  public function testMarkOnlyAppearsWhereThereIsSomethingToMark(): void {
    $floor = new FloorTheme();

    $this->assertSame(' ', $floor->fieldSelector(FALSE));
    $this->assertSame(' ', $floor->fieldOptionSelector(FALSE));
    $this->assertNotSame($floor->fieldOptionMarker(TRUE), $floor->fieldOptionMarker(FALSE));
  }

  public function testOptionIsItsOwnTextAndTheMarkBesideItIsNot(): void {
    // Selecting and marking come apart at the floor too: the option says what
    // it is, and the mark beside it says whether it was picked.
    $floor = new FloorTheme();

    $this->assertSame('Apple', $floor->fieldOption('Apple', TRUE));
    $this->assertSame('Apple', $floor->fieldOption('Apple', FALSE));
  }

  public function testFramingButtonBelongsToTheElementRatherThanTheBlock(): void {
    $floor = new FloorTheme();

    $this->assertSame('[ Submit ]', $floor->actionButton('Submit'));
    $this->assertSame('[ Submit ]', $floor->actionSelected('Submit'));
    $this->assertSame('  ', $floor->actionSeparator());

    // The floor spends no style, so which button would be pressed is a
    // question it cannot answer - and the mark saying where the cursor is is
    // the one signal that survives having nothing to paint with.
    $this->assertSame('>', $floor->actionSelector(TRUE));
    $this->assertSame(' ', $floor->actionSelector(FALSE));
  }

  public function testSeparatorsAndTalliesReadWithoutAnythingToDrawThemWith(): void {
    $floor = new FloorTheme();

    $this->assertSame(', ', $floor->fieldValueSeparator());
    $this->assertSame('4/10', $floor->progressCount(4, 10));
  }

  public function testSpinnerCyclesItsOwnFramesAndTrackFillsInProportion(): void {
    $floor = new FloorTheme();

    $this->assertSame($floor->progressSpinner(0), $floor->progressSpinner(4));
    $this->assertSame('[####------]', $floor->progressTrack(4, 10));
    $this->assertSame('[##########]', $floor->progressTrack(99, 10));
    $this->assertSame('[----------]', $floor->progressTrack(-1, 10));
  }

  public function testBoardDrawsMarksInAsciiAndSpinsTheProgressFrames(): void {
    $floor = new FloorTheme(5);

    $this->assertSame('+', $floor->boardMark('✓', '+'));
    $this->assertSame('', $floor->boardMark('★', ''));
    $this->assertSame($floor->progressSpinner(6), $floor->boardSpinner(6));
    $this->assertSame('|', $floor->boardDivider());
    $this->assertSame('-----', $floor->boardRule());
    $this->assertSame('...', $floor->boardEllipsis());
    $this->assertSame('|-', $floor->boardGuide(Guide::Branch));
    $this->assertSame('`-', $floor->boardGuide(Guide::Last));
    $this->assertSame('|', $floor->boardGuide(Guide::Through));
  }

}
