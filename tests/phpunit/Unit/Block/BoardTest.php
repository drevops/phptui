<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Tests\Unit\Block;

use DrevOps\PhpTui\Block\Board;
use DrevOps\PhpTui\Block\BoardItem;
use DrevOps\PhpTui\Block\Cells;
use DrevOps\PhpTui\Block\Spinner;
use DrevOps\PhpTui\Block\Styled;
use DrevOps\PhpTui\FormException;
use DrevOps\PhpTui\Terminal\Ansi;
use DrevOps\PhpTui\Tests\Fixtures\Block\Crate;
use DrevOps\PhpTui\Tests\Fixtures\Theme\BlankTheme;
use DrevOps\PhpTui\Tests\Fixtures\Theme\FloorTheme;
use DrevOps\PhpTui\Theme\DefaultTheme;
use DrevOps\PhpTui\Theme\ThemeOption;
use DrevOps\PhpTui\Theme\ThemeOptions;
use DrevOps\PhpTui\Theme\Tone;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Tests the board block: text and marks aligned in columns with no borders.
 */
#[CoversClass(Board::class)]
#[CoversClass(Cells::class)]
#[Group('block')]
final class BoardTest extends TestCase {

  public function testBoardHandsBackItsIdAndEntries(): void {
    $board = (new Board('bench'))->rule()->line('Apple')->row('Pear', ['Fig', Crate::Packed])->pair(['Plum'], ['Sorted'])->spread(['Kiwi'], ['3']);

    $this->assertSame('bench', $board->id());
    $this->assertSame([
      [BoardItem::Rule, []],
      [BoardItem::Line, [['Apple']]],
      [BoardItem::Row, [['Pear'], ['Fig', Crate::Packed]]],
      [BoardItem::Pair, [['Plum'], ['Sorted']]],
      [BoardItem::Spread, [['Kiwi'], ['3']]],
    ], $board->items());
  }

  public function testClearRemovesEveryEntry(): void {
    $board = (new Board('bench'))->line('Apple')->rule()->clear();

    $this->assertSame([], $board->items());
    $this->assertSame('', $board->render(self::theme()));
  }

  #[DataProvider('dataProviderBoardDrawsEachEntryKind')]
  public function testBoardDrawsEachEntryKind(\Closure $build, string $expected, bool $unicode = TRUE): void {
    $board = new Board('bench');
    $build($board);

    $this->assertSame($expected, $board->render(self::theme($unicode)));
  }

  public static function dataProviderBoardDrawsEachEntryKind(): \Iterator {
    yield 'a line joins its parts with nothing between them' => [
      static fn(Board $b): Board => $b->line('  ', Styled::strong('BENCH'), ' · ', 'Apple'),
      '  BENCH · Apple',
    ];
    yield 'rows align their cells in columns' => [
      static fn(Board $b): Board => $b->row('Apple', '3', Crate::Packed)->row('Pear', '12'),
      "Apple  3   ✓\nPear   12",
    ];
    yield 'a list cell draws its parts a space apart' => [
      static fn(Board $b): Board => $b->row([Crate::Packed, 'Apple'], 'packed')->row('Fig', 'waiting'),
      "✓ Apple  packed\nFig      waiting",
    ];
    yield 'a row trims the padding of an empty last cell' => [
      static fn(Board $b): Board => $b->row('Apple', '')->row('Pear', 'Sorted'),
      "Apple\nPear   Sorted",
    ];
    yield 'pairs line their dividers up with each other and with the rows' => [
      static fn(Board $b): Board => $b->row('Apple', '3')->pair(['Pear', '12'], ['Ok', 'now'])->pair(['Fig'], ['Sorted']),
      "Apple  3\nPear   12  │ Ok now\nFig        │ Sorted",
    ];
    yield 'a pair with no left cells leaves the space blank' => [
      static fn(Board $b): Board => $b->pair([], ['Sorted']),
      '  │ Sorted',
    ];
    yield 'a pair with nothing right of the divider ends at it' => [
      static fn(Board $b): Board => $b->pair(['Apple'], []),
      'Apple  │',
    ];
    yield 'a spread puts its right parts against the edge' => [
      static fn(Board $b): Board => $b->spread(['Bench'], ['run 3']),
      'Bench          run 3',
    ];
    yield 'a spread cuts its left parts to leave a gap before the right' => [
      static fn(Board $b): Board => $b->spread(['Weighing every crate today'], ['run 3']),
      'Weighing eve…  run 3',
    ];
    yield 'a spread with nothing at the right' => [
      static fn(Board $b): Board => $b->spread(['Bench'], []),
      'Bench' . str_repeat(' ', 15),
    ];
    yield 'a spread with nothing at the left' => [
      static fn(Board $b): Board => $b->spread([], ['run 3']),
      str_repeat(' ', 15) . 'run 3',
    ];
    yield 'a spread whose right parts fill the frame drops the left' => [
      static fn(Board $b): Board => $b->spread(['Bench'], [str_repeat('Pear ', 3) . 'Plum!']),
      'Pear Pear Pear Plum!',
    ];
    yield 'keyed arrays draw in their order' => [
      static fn(Board $b): Board => $b->row(['fruit' => 'Apple', 'mark' => Crate::Packed])->pair(['crate' => 'Pear'], ['step' => 'Ok'])->spread(['title' => 'Bench'], ['run' => '3']),
      "Apple ✓\nPear     │ Ok\nBench              3",
    ];
    yield 'a rule spans the frame' => [
      static fn(Board $b): Board => $b->rule(),
      str_repeat('─', 20),
    ];
    yield 'an ASCII rule spans the frame' => [
      static fn(Board $b): Board => $b->rule(),
      str_repeat('-', 20),
      FALSE,
    ];
    yield 'a mark draws its ASCII stand-in in ASCII' => [
      static fn(Board $b): Board => $b->row(Crate::Packed, Crate::Bruised, Crate::Waiting),
      '+  x  ~',
      FALSE,
    ];
    yield 'an ASCII pair divider' => [
      static fn(Board $b): Board => $b->pair(['Apple'], ['Sorted']),
      'Apple  | Sorted',
      FALSE,
    ];
    yield 'a mark with no ASCII stand-in leaves no separator' => [
      static fn(Board $b): Board => $b->row([Crate::Bare, 'Apple']),
      'Apple',
      FALSE,
    ];
    yield 'the same mark draws in Unicode' => [
      static fn(Board $b): Board => $b->row([Crate::Bare, 'Apple']),
      '★ Apple',
    ];
    yield 'empty styled text leaves no separator' => [
      static fn(Board $b): Board => $b->row([Styled::muted(''), 'Apple']),
      'Apple',
    ];
    yield 'an empty plain string still takes its separator' => [
      static fn(Board $b): Board => $b->row(['', 'Apple']),
      ' Apple',
    ];
    yield 'every line is cut to the frame' => [
      static fn(Board $b): Board => $b->line(str_repeat('Apple ', 5))->row(str_repeat('Pear', 6), 'Fig'),
      "Apple Apple Apple A…\nPearPearPearPearPea…",
    ];
    yield 'every line is cut to the frame with an ASCII ellipsis' => [
      static fn(Board $b): Board => $b->line(str_repeat('Apple ', 5))->pair([str_repeat('Pear', 4)], ['Sorted']),
      "Apple Apple Apple...\nPearPearPearPear ...",
      FALSE,
    ];
    yield 'a line that fills the frame exactly is not cut' => [
      static fn(Board $b): Board => $b->line(str_repeat('Pear', 5)),
      str_repeat('Pear', 5),
    ];
    yield 'a spread cuts its left parts with an ASCII ellipsis' => [
      static fn(Board $b): Board => $b->spread(['Weighing every crate today'], ['run 3']),
      'Weighing e...  run 3',
      FALSE,
    ];
  }

  #[DataProvider('dataProviderCutEndsInTheEllipsis')]
  public function testCutEndsInTheEllipsis(string $line, int $width, string $ellipsis, string $expected): void {
    $this->assertSame($expected, Cells::cut($line, $width, $ellipsis));
  }

  public static function dataProviderCutEndsInTheEllipsis(): \Iterator {
    yield 'a line that fits is untouched' => ['Apple', 5, '…', 'Apple'];
    yield 'a cut line is exactly the width' => ['Apples', 5, '…', 'Appl…'];
    yield 'the mark takes its cells from the end' => ['Apples', 5, '...', 'Ap...'];
    yield 'a mark as wide as the room is the whole line' => ['Apples', 3, '...', '...'];
    yield 'a mark wider than the room is left off' => ['Apples', 2, '...', 'Ap'];
    yield 'no room draws nothing' => ['Apples', 0, '…', ''];
    yield 'a style open at the cut is closed before the mark' => ["\e[1mApples", 5, '…', "\e[1mAppl\e[0m…"];
  }

  #[DataProvider('dataProviderTextIsCleanedBeforeItIsDrawn')]
  public function testTextIsCleanedBeforeItIsDrawn(string|Styled $part, string $expected): void {
    $this->assertSame($expected, (new Board('bench'))->line($part)->render(self::theme()));
  }

  public static function dataProviderTextIsCleanedBeforeItIsDrawn(): \Iterator {
    yield 'escape sequence' => ["Apple \x1b[31mred\x07", 'Apple [31mred'];
    yield 'line feed folds to a space' => ["Apple\nPear", 'Apple Pear'];
    yield 'carriage return folds to a space' => ["Apple\r\nPear", 'Apple Pear'];
    yield 'tab folds to a space' => ["Apple\tPear", 'Apple Pear'];
    yield 'styled text too' => [Styled::strong("Apple\x1b[2J\nPear"), 'Apple[2J Pear'];
  }

  #[DataProvider('dataProviderSpinnerDrawsTheThemesFrame')]
  public function testSpinnerDrawsTheThemesFrame(int $frame, bool $unicode): void {
    $theme = self::theme($unicode);
    $board = (new Board('bench'))->row(new Spinner(), 'Packing')->frame($frame);

    $this->assertSame($theme->progressSpinner($frame) . '  Packing', $board->render($theme));
  }

  public static function dataProviderSpinnerDrawsTheThemesFrame(): \Iterator {
    yield 'first frame' => [0, TRUE];
    yield 'a later frame' => [3, TRUE];
    yield 'a frame past the last wraps' => [13, TRUE];
    yield 'a negative frame' => [-2, TRUE];
    yield 'an ASCII frame' => [1, FALSE];
  }

  public function testEverySpinnerTurnsTogether(): void {
    $theme = self::theme();
    $glyph = $theme->progressSpinner(2);
    $board = (new Board('bench'))->line(new Spinner(), ' ', new Spinner())->frame(2);

    $this->assertSame($glyph . ' ' . $glyph, $board->render($theme));
  }

  public function testColumnsAlignOnVisibleWidthWhenPainted(): void {
    $theme = new DefaultTheme(24);
    $board = (new Board('bench'))->row(Styled::strong('Apple', Tone::Success), Crate::Packed, '3')->row('Fig', Crate::Bruised, '12')->pair([Styled::muted('Pear')], ['Sorted']);
    $drawn = $board->render($theme);

    $this->assertNotSame(Ansi::strip($drawn), $drawn);
    $this->assertSame("Apple  ✓  3\nFig    ✗  12\nPear   │ Sorted", Ansi::strip($drawn));
  }

  public function testPartsAreDrawnThroughTheTheme(): void {
    $theme = new DefaultTheme(24);
    $board = (new Board('bench'))->line(Styled::strong('Apple', Tone::Success), 'Pear', Crate::Bruised);
    $expected = $theme->boardText('Apple', Tone::Success, TRUE) . $theme->boardText('Pear') . $theme->boardMark('✗', 'x', Tone::Error);

    $this->assertSame($expected, $board->render($theme));
  }

  public function testFloorThemeDrawsTheBoardInAsciiWithNoEscapes(): void {
    $board = (new Board('bench'))->rule()->row(Crate::Packed, Styled::strong('Apple', Tone::Success))->pair([new Spinner()], ['Packing'])->spread(['Bench'], ['run 3']);

    $this->assertSame(str_repeat('-', 20) . "\n+  Apple\n|  | Packing\nBench          run 3", $board->render(new FloorTheme(20)));
  }

  public function testFloorThemeWithNoWidthStillDrawsOneColumn(): void {
    $this->assertSame("-\nA", (new Board('bench'))->rule()->line('Apple')->render(new FloorTheme()));
  }

  public function testThemeWithoutBoardElementsThrows(): void {
    $this->expectException(FormException::class);
    $this->expectExceptionMessage('cannot draw a board');

    (new Board('bench'))->line('Apple')->render(new BlankTheme());
  }

  /**
   * A borderless theme 20 columns wide, colour off.
   *
   * @param bool $unicode
   *   Whether it draws glyphs outside ASCII.
   *
   * @return \DrevOps\PhpTui\Theme\DefaultTheme
   *   The theme.
   */
  protected static function theme(bool $unicode = TRUE): DefaultTheme {
    return new DefaultTheme(24, ThemeOptions::create()->with(ThemeOption::Color, FALSE)->with(ThemeOption::Unicode, $unicode));
  }

}
