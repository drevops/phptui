<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Tests\Unit\Screen;

use DrevOps\PhpTui\Block\Breadcrumb;
use DrevOps\PhpTui\Block\Markup;
use DrevOps\PhpTui\FormException;
use DrevOps\PhpTui\Screen\Axis;
use DrevOps\PhpTui\Screen\Capability\ScrollCapableTrait;
use DrevOps\PhpTui\Screen\Region;
use DrevOps\PhpTui\Screen\Sizing;
use DrevOps\PhpTui\Theme\BorderSide;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Tests the region: a named container that flows blocks and may scroll.
 */
#[CoversClass(Region::class)]
#[CoversTrait(ScrollCapableTrait::class)]
#[Group('screen')]
final class RegionTest extends TestCase {

  public function testNameIsHowBlockSaysWhereItGoes(): void {
    $this->assertSame('header', (new Region('header'))->name());
  }

  public function testDeclaringNeitherSizeIsWeightOfOne(): void {
    $region = new Region('content');

    $this->assertSame(Sizing::Flex, $region->sizing());
    $this->assertSame(1, $region->size());
  }

  public function testFixedTakesCellsAndClearsAnyShare(): void {
    $region = (new Region('header'))->flex(4)->fixed(1);

    $this->assertSame(Sizing::Fixed, $region->sizing());
    $this->assertSame(1, $region->size());
  }

  public function testFlexTakesShareAndClearsAnyFixedSize(): void {
    $region = (new Region('content'))->fixed(1)->flex(3);

    $this->assertSame(Sizing::Flex, $region->sizing());
    $this->assertSame(3, $region->size());
  }

  public function testContentTakesWhatItHoldsAndAsksForNoNumberOfItsOwn(): void {
    $region = (new Region('window-1'))->fixed(4)->content();

    // What it comes to is measured where blocks are drawn, so the declaration
    // carries no number at all.
    $this->assertSame(Sizing::Content, $region->sizing());
    $this->assertSame(0, $region->size());
  }

  public function testRegionDrawsRowsUntilItDeclaresItShowsWhatIsBehindThem(): void {
    $this->assertFalse((new Region('content'))->isPreviewing());
    $this->assertTrue((new Region('window-1'))->previews()->isPreviewing());
  }

  public function testBlocksFlowDownTheRegionUnlessToldOtherwise(): void {
    $this->assertSame(Axis::Rows, (new Region('content'))->flowAxis());
    $this->assertSame(Axis::Columns, (new Region('header'))->flow(Axis::Columns)->flowAxis());
  }

  public function testRegionIsPinnedUntilItDeclaresItScrolls(): void {
    $this->assertFalse((new Region('header'))->isScrolling());
    $this->assertTrue((new Region('content'))->scrolls()->isScrolling());
  }

  public function testSurfaceShowsWhatItWasMovedToAndNeverPastItsOwnEnd(): void {
    $region = (new Region('content'))->scrolls();

    $this->assertSame(0, $region->offset(20, 8));
    $this->assertSame(4, $region->scrollTo(4)->offset(20, 8));
    // Moving past the end shows the last of the contents rather than nothing.
    $this->assertSame(12, $region->scrollTo(40)->offset(20, 8));
    // Contents that fit are never moved at all.
    $this->assertSame(0, $region->offset(6, 8));
  }

  public function testSurfaceThatDoesNotScrollRefusesToBeMovedAndNamesItself(): void {
    $this->expectException(\LogicException::class);
    $this->expectExceptionMessage('Region "header" does not scroll, so it cannot be scrolled to row 2.');

    (new Region('header'))->scrollTo(2);
  }

  public function testRegionFollowsOnlyOnceDeclaredAndThenScrolls(): void {
    $this->assertFalse((new Region('log'))->isFollowing());
    $this->assertFalse((new Region('log'))->scrolls()->isFollowing());

    $region = (new Region('log'))->follows();

    $this->assertTrue($region->isFollowing());
    $this->assertTrue($region->isScrolling());
  }

  #[DataProvider('dataProviderFollowingRegionShowsTheEndOfItsContents')]
  public function testFollowingRegionShowsTheEndOfItsContents(int $content, int $visible, int $expected): void {
    $this->assertSame($expected, (new Region('log'))->follows()->offset($content, $visible));
  }

  public static function dataProviderFollowingRegionShowsTheEndOfItsContents(): \Iterator {
    yield 'fits' => [3, 8, 0];
    yield 'exactly fills' => [8, 8, 0];
    yield 'one over' => [9, 8, 1];
    yield 'grown further' => [40, 8, 32];
    yield 'no room' => [5, 0, 5];
  }

  public function testScrollingFollowingRegionLeavesItWhereItWasMoved(): void {
    $region = (new Region('log'))->follows()->scrollTo(3);

    $this->assertFalse($region->isFollowing());
    $this->assertSame(3, $region->offset(20, 8));
    $this->assertSame(3, $region->offset(30, 8));
  }

  public function testFollowingAgainPinsRegionBackToItsEnd(): void {
    $region = (new Region('log'))->follows()->scrollTo(3)->follows();

    $this->assertTrue($region->isFollowing());
    $this->assertSame(22, $region->offset(30, 8));
  }

  public function testEveryDeclarationChainsBackToTheRegion(): void {
    $region = new Region('content');

    $this->assertSame($region, $region->fixed(1));
    $this->assertSame($region, $region->flex(2));
    $this->assertSame($region, $region->content());
    $this->assertSame($region, $region->flow(Axis::Columns));
    $this->assertSame($region, $region->scrolls());
    $this->assertSame($region, $region->follows());
    $this->assertSame($region, $region->previews());
  }

  public function testRegionArrivesEmpty(): void {
    $this->assertSame([], (new Region('content'))->blocks());
  }

  public function testRegionTakesEveryKindOfBlockTheSameWay(): void {
    $region = new Region('content');
    $first = new Markup('intro', 'Pick the produce.');
    $second = new Breadcrumb();

    $region->add($first)->add($second);

    $this->assertSame([$first, $second], $region->blocks());
  }

  public function testAddingBlockChainsBackToTheRegion(): void {
    $region = new Region('content');

    $this->assertSame($region, $region->add(new Breadcrumb()));
    $this->assertSame($region, $region->tail(new Breadcrumb()));
  }

  public function testRegionPacksFromEitherEndOfTheAxisItRunsAlong(): void {
    $region = new Region('footer');
    $legend = new Breadcrumb();
    $version = new Markup('version', 'v1.2.3');

    $region->tail($version)->add($legend);

    // Which end a block was packed from is what says where it sits, so the one
    // written second still leads the region.
    $this->assertSame([$legend], $region->headBlocks());
    $this->assertSame([$version], $region->tailBlocks());
    $this->assertSame([$legend, $version], $region->blocks());
  }

  public function testPinnedBlocksLeadTheRegionInTheOrderTheyWerePinned(): void {
    $region = new Region('content');
    $intro = new Markup('intro', 'Pick the produce.');
    $first = new Markup('bench', 'Bench 4');
    $second = new Markup('shift', 'Shift 2');
    $prepended = new Breadcrumb();
    $version = new Markup('version', 'v1.2.3');

    $this->assertSame($region, $region->add($intro)->pin($first)->tail($version)->prepend($prepended)->pin($second));

    $this->assertSame([$first, $second], $region->pinnedBlocks());
    $this->assertSame([$first, $second, $prepended, $intro], $region->headBlocks());
    $this->assertSame([$first, $second, $prepended, $intro, $version], $region->blocks());
  }

  public function testRegionThatPinsNothingHoldsNoPinnedBlocks(): void {
    $this->assertSame([], (new Region('content'))->add(new Breadcrumb())->pinnedBlocks());
  }

  public function testRegionThatPacksNothingFromTheEndHoldsOnlyItsOwnRun(): void {
    $region = (new Region('content'))->add(new Breadcrumb());

    $this->assertSame([], $region->tailBlocks());
    $this->assertSame($region->headBlocks(), $region->blocks());
  }

  public function testFixedRejectsSizeNoRegionCouldHave(): void {
    $this->expectException(FormException::class);
    $this->expectExceptionMessage('A fixed size is a count of cells, so it cannot be 0.');

    (new Region('header'))->fixed(0);
  }

  public function testFlexRejectsShareThatWouldTakeNothing(): void {
    $this->expectException(FormException::class);
    $this->expectExceptionMessage('A flex share divides the remainder, so it cannot be 0.');

    (new Region('content'))->flex(0);
  }

  /**
   * Tests that each pad() call sets only the sides it names.
   *
   * @param list<array{int,int}> $declarations
   *   Each call to pad(): the sides, then the cells.
   * @param array<int,int> $expected
   *   The cells each side ends with, keyed by side.
   */
  #[DataProvider('dataProviderPadSetsTheCellsOfTheSidesItNames')]
  public function testPadSetsTheCellsOfTheSidesItNames(array $declarations, array $expected): void {
    $region = new Region('left');

    foreach ($declarations as [$sides, $cells]) {
      $this->assertSame($region, $region->pad($sides, $cells));
    }

    foreach ($expected as $side => $cells) {
      $this->assertSame($cells, $region->paddingOf($side), sprintf('Side %d.', $side));
    }
  }

  /**
   * Provides pad() declarations and the cells each side ends with.
   *
   * @return \Iterator<string, array{list<array{int, int}>, array<int, int>}>
   *   The cases.
   */
  public static function dataProviderPadSetsTheCellsOfTheSidesItNames(): \Iterator {
    $none = [BorderSide::TOP => 0, BorderSide::RIGHT => 0, BorderSide::BOTTOM => 0, BorderSide::LEFT => 0];
    yield 'never padded' => [[], $none];
    yield 'one side' => [[[BorderSide::RIGHT, 1]], [BorderSide::RIGHT => 1] + $none];
    yield 'combined sides' => [[[BorderSide::LEFT | BorderSide::RIGHT, 2]], [BorderSide::LEFT => 2, BorderSide::RIGHT => 2] + $none];
    yield 'every side' => [[[BorderSide::ALL, 1]], [BorderSide::TOP => 1, BorderSide::RIGHT => 1, BorderSide::BOTTOM => 1, BorderSide::LEFT => 1]];
    yield 'later call keeps other sides' => [[[BorderSide::LEFT, 1], [BorderSide::TOP, 3]], [BorderSide::LEFT => 1, BorderSide::TOP => 3] + $none];
    yield 'later call replaces a side' => [[[BorderSide::LEFT, 1], [BorderSide::LEFT, 4]], [BorderSide::LEFT => 4] + $none];
    yield '0 clears a side' => [[[BorderSide::ALL, 2], [BorderSide::BOTTOM, 0]], [BorderSide::TOP => 2, BorderSide::RIGHT => 2, BorderSide::BOTTOM => 0, BorderSide::LEFT => 2]];
    yield 'no side names nothing' => [[[BorderSide::NONE, 5]], $none];
  }

  public function testPadDefaultsToOneCell(): void {
    $region = (new Region('right'))->pad(BorderSide::LEFT);

    $this->assertSame(1, $region->paddingOf(BorderSide::LEFT));
  }

  public function testPaddingOfValueNamingNoSingleSideIsNothing(): void {
    $region = (new Region('right'))->pad(BorderSide::ALL, 2);

    $this->assertSame(0, $region->paddingOf(BorderSide::ALL));
  }

  public function testPadRejectsNegativeCells(): void {
    $this->expectException(FormException::class);
    $this->expectExceptionMessage('Padding is a count of blank cells, so it cannot be negative.');

    (new Region('left'))->pad(BorderSide::LEFT, -1);
  }

}
