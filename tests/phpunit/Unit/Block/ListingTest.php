<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Tests\Unit\Block;

use DrevOps\PhpTui\Block\Cells;
use DrevOps\PhpTui\Block\Listing;
use DrevOps\PhpTui\Block\Capability\RowSelectionCapableTrait;
use DrevOps\PhpTui\Block\Guide;
use DrevOps\PhpTui\Block\Spinner;
use DrevOps\PhpTui\Block\Styled;
use DrevOps\PhpTui\FormException;
use DrevOps\PhpTui\Terminal\Ansi;
use DrevOps\PhpTui\Tests\Fixtures\Block\Crate;
use DrevOps\PhpTui\Tests\Fixtures\Theme\BlankTheme;
use DrevOps\PhpTui\Tests\Fixtures\Theme\FloorTheme;
use DrevOps\PhpTui\Theme\AbstractTheme;
use DrevOps\PhpTui\Theme\DefaultTheme;
use DrevOps\PhpTui\Theme\ThemeOption;
use DrevOps\PhpTui\Theme\ThemeOptions;
use DrevOps\PhpTui\Theme\Tone;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Tests the listing block: borderless rows with one selected row.
 */
#[CoversClass(Listing::class)]
#[CoversClass(Cells::class)]
#[CoversClass(AbstractTheme::class)]
#[CoversClass(DefaultTheme::class)]
#[CoversTrait(RowSelectionCapableTrait::class)]
#[Group('block')]
final class ListingTest extends TestCase {

  public function testListingHandsBackItsIdHeadersAndRows(): void {
    $listing = (new Listing('crates', ['FRUIT', [Crate::Packed, 'STATE']]))->rows(['apple' => ['Apple', [Crate::Packed, 'packed']], 7 => ['Pear', 'waiting']]);

    $this->assertSame('crates', $listing->id());
    $this->assertSame([['FRUIT'], [Crate::Packed, 'STATE']], $listing->headerCells());
    $this->assertSame(['apple' => [['Apple'], [Crate::Packed, 'packed']], '7' => [['Pear'], ['waiting']]], $listing->rowCells());
  }

  public function testNestedRowsDrawInTimeThatFollowsTheirNumber(): void {
    $rows = array_fill(0, 60000, ['Fig']);
    $parents = array_fill(1, 59999, 0);
    $started = hrtime(TRUE);
    $listing = (new Listing('crates'))->rows($rows, $parents);

    $this->assertStringContainsString('Fig', $listing->render(self::theme(TRUE)));
    $this->assertLessThan(5, (hrtime(TRUE) - $started) / 1e9);
  }

  #[DataProvider('dataProviderListingDraws')]
  public function testListingDraws(\Closure $build, string $expected, bool $unicode = TRUE): void {
    $listing = new Listing('crates');
    $build($listing);

    $this->assertSame($expected, $listing->render(self::theme($unicode)));
  }

  public static function dataProviderListingDraws(): \Iterator {
    yield 'no rows draw nothing' => [
      static fn(Listing $l): Listing => $l,
      '',
    ];
    yield 'rows align their cells behind a blank gutter' => [
      static fn(Listing $l): Listing => $l->rows(['a' => ['Apple', '3'], 'p' => ['Pear', '12']]),
      "  Apple  3\n  Pear   12",
    ];
    yield 'the selected row carries the mark' => [
      static fn(Listing $l): Listing => $l->rows(['a' => ['Apple', '3'], 'p' => ['Pear', '12']])->select('p'),
      "  Apple  3\n❯ Pear   12",
    ];
    yield 'the header sits over the columns with a blank gutter' => [
      static fn(Listing $l): Listing => $l->headers(['FRUIT', 'CRATES'])->rows(['a' => ['Apple', '3']])->select('a'),
      "  FRUIT  CRATES\n❯ Apple  3",
    ];
    yield 'a header with no rows draws alone' => [
      static fn(Listing $l): Listing => $l->headers(['FRUIT']),
      '  FRUIT',
    ];
    yield 'a list cell draws its parts a space apart' => [
      static fn(Listing $l): Listing => $l->rows(['a' => [[Crate::Packed, 'Apple'], 'packed'], 'f' => ['Fig', 'waiting']]),
      "  ✓ Apple  packed\n  Fig      waiting",
    ];
    yield 'styled text draws its text' => [
      static fn(Listing $l): Listing => $l->rows(['a' => [Styled::strong('Apple', Tone::Accent), Styled::muted('ripe')]]),
      '  Apple  ripe',
    ];
    yield 'a spinner draws at the listing frame' => [
      static fn(Listing $l): Listing => $l->rows(['a' => [new Spinner(), 'Apple']])->frame(1),
      '  ⠙  Apple',
    ];
    yield 'a mark draws its stand-in in ASCII' => [
      static fn(Listing $l): Listing => $l->rows(['a' => [[Crate::Packed, 'Apple']]])->select('a'),
      '> + Apple',
      FALSE,
    ];
    yield 'text is sanitized and folded onto one line' => [
      static fn(Listing $l): Listing => $l->rows(['a' => ["Ap\nple\e[31m"]]),
      '  Ap ple[31m',
    ];
    yield 'a row wider than the frame ends in an ellipsis' => [
      static fn(Listing $l): Listing => $l->rows(['a' => [str_repeat('Apple', 6)]]),
      '  ' . substr(str_repeat('Apple', 6), 0, 17) . '…',
    ];
    yield 'a row wider than the frame ends in an ASCII ellipsis' => [
      static fn(Listing $l): Listing => $l->rows(['a' => [str_repeat('Apple', 6)]]),
      '  ' . substr(str_repeat('Apple', 6), 0, 15) . '...',
      FALSE,
    ];
    yield 'a row that fills the frame exactly is not cut' => [
      static fn(Listing $l): Listing => $l->rows(['a' => [substr(str_repeat('Apple', 6), 0, 18)]]),
      '  ' . substr(str_repeat('Apple', 6), 0, 18),
    ];
    yield 'a child row sits under its parent behind a guide' => [
      static fn(Listing $l): Listing => $l->rows(['pear' => ['Pear', 'split'], 'p1' => ['#15', 'ripe'], 'p2' => ['#16', 'green'], 'plum' => ['Plum', 'ripe']], ['p1' => 'pear', 'p2' => 'pear']),
      "  Pear     split\n    ├ #15  ripe\n    └ #16  green\n  Plum     ripe",
    ];
    yield 'a child row sits under its parent behind an ASCII guide' => [
      static fn(Listing $l): Listing => $l->rows(['pear' => ['Pear', 'split'], 'p1' => ['#15', 'ripe'], 'p2' => ['#16', 'green']], ['p1' => 'pear', 'p2' => 'pear']),
      "  Pear      split\n    |- #15  ripe\n    `- #16  green",
      FALSE,
    ];
    yield 'a child given before its parent is drawn after it' => [
      static fn(Listing $l): Listing => $l->rows(['p1' => ['#15'], 'plum' => ['Plum'], 'pear' => ['Pear']], ['p1' => 'pear']),
      "  Plum\n  Pear\n    └ #15",
    ];
    yield 'a deeper level carries its ancestor line past a sibling' => [
      static fn(Listing $l): Listing => $l->rows(['pear' => ['Pear'], 'p1' => ['#15'], 'p1a' => ['Seed'], 'p1b' => ['Stem'], 'p2' => ['#16'], 'p2a' => ['Leaf']], ['p1' => 'pear', 'p2' => 'pear', 'p1a' => 'p1', 'p1b' => 'p1', 'p2a' => 'p2']),
      "  Pear\n    ├ #15\n    │ ├ Seed\n    │ └ Stem\n    └ #16\n      └ Leaf",
    ];
    yield 'a deeper level carries its ASCII ancestor line past a sibling' => [
      static fn(Listing $l): Listing => $l->rows(['pear' => ['Pear'], 'p1' => ['#15'], 'p1a' => ['Seed'], 'p2' => ['#16']], ['p1' => 'pear', 'p2' => 'pear', 'p1a' => 'p1']),
      "  Pear\n    |- #15\n    |  `- Seed\n    `- #16",
      FALSE,
    ];
    yield 'the header is measured with the guides' => [
      static fn(Listing $l): Listing => $l->headers(['JOB', 'STEP'])->rows(['pear' => ['Pear', 'pick'], 'p1' => ['#15', 'wash']], ['p1' => 'pear'])->select('p1'),
      "  JOB      STEP\n  Pear     pick\n❯   └ #15  wash",
    ];
    yield 'a child row with no cells draws its guide' => [
      static fn(Listing $l): Listing => $l->rows(['pear' => ['Pear'], 'p1' => []], ['p1' => 'pear']),
      "  Pear\n    └",
    ];
    yield 'a parent entry for a row left out is ignored' => [
      static fn(Listing $l): Listing => $l->rows(['pear' => ['Pear'], 'plum' => ['Plum']], ['p1' => 'pear']),
      "  Pear\n  Plum",
    ];
    yield 'a cut child row ends in an ellipsis' => [
      static fn(Listing $l): Listing => $l->rows(['pear' => ['Pear'], 'p1' => [str_repeat('Seed', 6)]], ['p1' => 'pear']),
      "  Pear\n    └ " . substr(str_repeat('Seed', 6), 0, 13) . '…',
    ];
  }

  public function testCutRowClosesItsStyleBeforeTheEllipsis(): void {
    $listing = (new Listing('crates'))->rows(['a' => [Styled::strong(str_repeat('Apple', 6), Tone::Accent)]]);
    $drawn = $listing->render(new DefaultTheme(24, ThemeOptions::create()->with(ThemeOption::Color, TRUE)->with(ThemeOption::Unicode, TRUE)));
    $ellipsis = (new DefaultTheme(24, ThemeOptions::create()->with(ThemeOption::Color, TRUE)->with(ThemeOption::Unicode, TRUE)))->boardEllipsis();

    $this->assertStringEndsWith("\e[0m" . $ellipsis, $drawn);
    $this->assertSame(20, Ansi::width($drawn));
  }

  #[DataProvider('dataProviderChildRowsAreSelectedInTheOrderTheyAreDrawn')]
  public function testChildRowsAreSelectedInTheOrderTheyAreDrawn(int $moves, string $expected, int $line): void {
    $listing = (new Listing('crates', ['JOB']))->rows(['p1' => ['#15'], 'plum' => ['Plum'], 'pear' => ['Pear'], 'p2' => ['#16']], ['p1' => 'pear', 'p2' => 'pear'])->select('plum')->move($moves);

    $this->assertSame($expected, $listing->selected());
    $this->assertSame($line, $listing->trackedLine());
    $this->assertSame(['plum', 'pear', 'p1', 'p2'], array_map(strval(...), array_keys($listing->rowCells())));
  }

  public static function dataProviderChildRowsAreSelectedInTheOrderTheyAreDrawn(): \Iterator {
    yield 'the parent follows the row before it' => [1, 'pear', 2];
    yield 'the first child follows its parent' => [2, 'p1', 3];
    yield 'the last child follows its sibling' => [3, 'p2', 4];
  }

  public function testWiderThroughGuideKeepsTheLevelsAligned(): void {
    $theme = new class(24, ThemeOptions::create()->with(ThemeOption::Color, FALSE)) extends DefaultTheme {

      /**
       * {@inheritdoc}
       */
      #[\Override]
      public function boardGuide(Guide $guide): string {
        return $guide === Guide::Through ? '###' : '+';
      }

    };
    $listing = (new Listing('crates'))->rows(['pear' => ['Pear'], 'p1' => ['#15'], 'p1a' => ['Seed'], 'p2' => ['#16']], ['p1' => 'pear', 'p1a' => 'p1', 'p2' => 'pear']);

    $this->assertSame("  Pear\n    +   #15\n    ### +   Seed\n    +   #16", $listing->render($theme));
  }

  public function testParentOfNamesTheParentKey(): void {
    $listing = (new Listing('crates'))->rows(['pear' => ['Pear'], 7 => ['#15'], 'plum' => ['Plum']], [7 => 'pear']);

    $this->assertSame('pear', $listing->parentOf(7));
    $this->assertSame('pear', $listing->parentOf('7'));
    $this->assertNull($listing->parentOf('pear'));
    $this->assertNull($listing->parentOf('kiwi'));
  }

  public function testReplacingRowsDropsTheOldParents(): void {
    $listing = (new Listing('crates'))->rows(['pear' => ['Pear'], 'p1' => ['#15']], ['p1' => 'pear'])->rows(['pear' => ['Pear'], 'p1' => ['#15']]);

    $this->assertNull($listing->parentOf('p1'));
    $this->assertSame("  Pear\n  #15", $listing->render(self::theme()));
  }

  #[DataProvider('dataProviderWrongParentThrows')]
  public function testWrongParentThrows(array $rows, array $parents, string $message): void {
    $this->expectException(FormException::class);
    $this->expectExceptionMessage($message);

    (new Listing('crates'))->rows($rows, $parents);
  }

  public static function dataProviderWrongParentThrows(): \Iterator {
    yield 'a parent that is not a row' => [['p1' => ['#15']], ['p1' => 'pear'], 'Listing "crates" row "p1" names parent "pear", which is not among its rows.'];
    yield 'a row naming itself' => [['pear' => ['Pear']], ['pear' => 'pear'], 'Listing "crates" row "pear" descends from itself.'];
    yield 'a row descending from itself' => [['pear' => ['Pear'], 'plum' => ['Plum']], ['pear' => 'plum', 'plum' => 'pear'], 'Listing "crates" row "pear" descends from itself.'];
  }

  public function testColourSurvivesInTheDrawnRows(): void {
    $listing = (new Listing('crates'))->rows(['a' => [Styled::strong('Apple', Tone::Accent)]])->select('a');
    $drawn = $listing->render(new DefaultTheme(24, ThemeOptions::create()->with(ThemeOption::Color, TRUE)->with(ThemeOption::Unicode, TRUE)));

    $this->assertStringContainsString("\e[", $drawn);
    $this->assertSame('❯ Apple', Ansi::strip($drawn));
  }

  public function testFloorThemeDrawsPlainSelector(): void {
    $listing = (new Listing('crates', ['FRUIT']))->rows(['a' => ['Apple'], 'p' => ['Pear']])->select('a');

    $this->assertSame("  FRUIT\n> Apple\n  Pear", $listing->render(new FloorTheme(20)));
  }

  public function testThemeWithoutBoardElementsThrows(): void {
    $this->expectException(FormException::class);
    $this->expectExceptionMessage('cannot draw a listing');

    (new Listing('crates'))->rows(['a' => ['Apple']])->render(new BlankTheme());
  }

  #[DataProvider('dataProviderSelectionFollowsTheRules')]
  public function testSelectionFollowsTheRules(\Closure $build, ?string $expected, ?int $line): void {
    $listing = new Listing('crates');
    $build($listing);

    $this->assertSame($expected, $listing->selected());
    $this->assertSame($line, $listing->trackedLine());
  }

  public static function dataProviderSelectionFollowsTheRules(): \Iterator {
    $three = ['a' => ['Apple'], 'p' => ['Pear'], 'f' => ['Fig']];

    yield 'nothing is selected at first' => [static fn(Listing $l): Listing => $l->rows($three), NULL, NULL];
    yield 'a selected row is tracked at its position' => [static fn(Listing $l): Listing => $l->rows($three)->select('p'), 'p', 1];
    yield 'a header pushes the tracked line down' => [static fn(Listing $l): Listing => $l->headers(['FRUIT'])->rows($three)->select('p'), 'p', 2];
    yield 'selecting NULL clears it' => [static fn(Listing $l): Listing => $l->rows($three)->select('p')->select(NULL), NULL, NULL];
    yield 'moving with nothing selected selects the first row' => [static fn(Listing $l): Listing => $l->rows($three)->move(-1), 'a', 0];
    yield 'moving stops at the last row' => [static fn(Listing $l): Listing => $l->rows($three)->select('p')->move(5), 'f', 2];
    yield 'moving stops at the first row' => [static fn(Listing $l): Listing => $l->rows($three)->select('p')->move(-5), 'a', 0];
    yield 'moving an empty listing selects nothing' => [static fn(Listing $l): Listing => $l->move(1), NULL, NULL];
    yield 'replacing rows keeps the selection on its key' => [static fn(Listing $l): Listing => $l->rows($three)->select('p')->rows(['f' => ['Fig'], 'p' => ['Pear']]), 'p', 1];
    yield 'a gone key falls to the row at its position' => [static fn(Listing $l): Listing => $l->rows($three)->select('p')->rows(['a' => ['Apple'], 'f' => ['Fig']]), 'f', 1];
    yield 'a gone key falls to the last row when fewer remain' => [static fn(Listing $l): Listing => $l->rows($three)->select('f')->rows(['a' => ['Apple']]), 'a', 0];
    yield 'no rows left selects nothing' => [static fn(Listing $l): Listing => $l->rows($three)->select('f')->rows([]), NULL, NULL];
    yield 'a numeric key is selected as a string' => [static fn(Listing $l): Listing => $l->rows([3 => ['Apple'], 5 => ['Pear']])->select(5), '5', 1];
  }

  #[DataProvider('dataProviderHeaderRowIsTheLineHeld')]
  public function testHeaderRowIsTheLineHeld(array $headers, int $expected): void {
    $this->assertSame($expected, (new Listing('crates', $headers))->rows(['a' => ['Apple']])->heldLines());
  }

  public static function dataProviderHeaderRowIsTheLineHeld(): \Iterator {
    yield 'no header holds nothing' => [[], 0];
    yield 'a header holds its row' => [['FRUIT', 'WEIGHT'], 1];
  }

  public function testSelectingAnUnknownKeyThrows(): void {
    $this->expectException(FormException::class);
    $this->expectExceptionMessage('Listing "crates" has no row with key "kiwi" to select. Its rows: a.');

    (new Listing('crates'))->rows(['a' => ['Apple']])->select('kiwi');
  }

  /**
   * A borderless theme 24 columns wide, colour off.
   */
  protected static function theme(bool $unicode = TRUE): DefaultTheme {
    return new DefaultTheme(24, ThemeOptions::create()->with(ThemeOption::Color, FALSE)->with(ThemeOption::Unicode, $unicode));
  }

  public function testRowNestedTooDeeplyIsRefused(): void {
    $keys = array_map(static fn(int $index): string => 'crate' . $index, range(0, 101));
    $rows = array_fill_keys($keys, ['Crate']);
    $parents = array_combine(array_slice($keys, 1), array_slice($keys, 0, -1));

    $allowed = array_slice($rows, 0, 101);
    $this->assertCount(101, (new Listing('crates'))->rows($allowed, $parents)->rowCells());

    $this->expectException(FormException::class);
    $this->expectExceptionMessage('row "crate101" is nested more than 100 levels deep.');

    (new Listing('crates'))->rows($rows, $parents);
  }

  public function testMalformedRowsLeaveTheListingAsItWas(): void {
    $listing = (new Listing('crates'))->rows(['apple' => ['Apple'], 'pear' => ['Pear']])->select('pear');

    try {
      // @phpstan-ignore argument.type
      $listing->rows(['pear' => ['Pear'], 'apple' => NULL]);
      $this->fail('A row that is not a list is refused.');
    }
    catch (\Throwable $throwable) {
      $this->assertInstanceOf(\TypeError::class, $throwable);
      $this->assertSame('pear', $listing->selected());
      $this->assertSame(['apple', 'pear'], array_keys($listing->rowCells()));
    }
  }

  public function testLongCellDoesNotWidenTheOtherRows(): void {
    $this->assertSame([0 => 10, 1 => 4], Cells::widths([[str_repeat('a', 5000), 'pear'], ['fig', 'plum']], 10));
  }

}
