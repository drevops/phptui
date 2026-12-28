<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Tests\Unit\Terminal;

use DrevOps\PhpTui\Terminal\Table;
use DrevOps\PhpTui\Theme\Border;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Tests the pure table geometry helper.
 */
#[CoversClass(Table::class)]
#[Group('terminal')]
final class TableTest extends TestCase {

  public function testRendersAlignedGrid(): void {
    $expected = [
      '┌───────┬────────┐',
      '│ Fruit │ Colour │',
      '├───────┼────────┤',
      '│ Apple │ Red    │',
      '│ Pear  │ Green  │',
      '└───────┴────────┘',
    ];

    $this->assertSame($expected, Table::render(['Fruit', 'Colour'], [['Apple', 'Red'], ['Pear', 'Green']], Border::Line, TRUE));
  }

  public function testRendersAsciiFallback(): void {
    $expected = [
      '+-------+--------+',
      '| Fruit | Colour |',
      '+-------+--------+',
      '| Apple | Red    |',
      '| Pear  | Green  |',
      '+-------+--------+',
    ];

    $this->assertSame($expected, Table::render(['Fruit', 'Colour'], [['Apple', 'Red'], ['Pear', 'Green']], Border::Line, FALSE));
  }

  public function testHonoursBorderStyle(): void {
    $lines = Table::render(['A', 'B'], [['c', 'd']], Border::Double, TRUE);

    // The double set carries its own corners, tees and cross.
    $this->assertStringContainsString('╔', $lines[0]);
    $this->assertStringContainsString('╦', $lines[0]);
    $this->assertStringContainsString('╬', $lines[2]);
    $this->assertStringContainsString('╩', $lines[4]);
  }

  public function testRaggedRowsPadAndWidenTheGrid(): void {
    // The short row pads to three cells; the long row widens the grid to fit.
    $expected = [
      '┌────┬────┬───┐',
      '│ H1 │ H2 │   │',
      '├────┼────┼───┤',
      '│ A  │    │   │',
      '│ B  │ C  │ D │',
      '└────┴────┴───┘',
    ];

    $this->assertSame($expected, Table::render(['H1', 'H2'], [['A'], ['B', 'C', 'D']], Border::Line, TRUE));
  }

  public function testEmptyHeadersDrawNoHeaderRow(): void {
    $expected = [
      '┌───┬───┐',
      '│ A │ B │',
      '└───┴───┘',
    ];

    $lines = Table::render([], [['A', 'B']], Border::Line, TRUE);

    $this->assertSame($expected, $lines);
    // No header means no header-separator rule.
    $this->assertStringNotContainsString('├', implode("\n", $lines));
  }

  public function testEmptyRowsDrawHeaderOnly(): void {
    $expected = [
      '┌──────┐',
      '│ Only │',
      '├──────┤',
      '└──────┘',
    ];

    $this->assertSame($expected, Table::render(['Only'], [], Border::Line, TRUE));
  }

  public function testNoColumnsRendersNothing(): void {
    $this->assertSame([], Table::render([], [], Border::Line, TRUE));
    $this->assertSame([], Table::render([], [[]], Border::Line, TRUE));
  }

  public function testEmptyColumnStillDrawsItsGutter(): void {
    // A column that is empty throughout has zero content width; it renders as
    // the bare one-column gutter each side.
    $expected = [
      '┌──┬───┐',
      '│  │ X │',
      '└──┴───┘',
    ];

    $this->assertSame($expected, Table::render([], [['', 'X']], Border::Line, TRUE));
  }

  public function testStylersWrapEachSegment(): void {
    $lines = Table::render(
      ['H'],
      [['x']],
      Border::Line,
      TRUE,
      0,
      static fn(string $cell): string => '<h>' . $cell . '</h>',
      static fn(string $cell): string => '<c>' . $cell . '</c>',
      static fn(string $glyphs): string => '<b>' . $glyphs . '</b>',
    );
    $joined = implode("\n", $lines);

    $this->assertStringContainsString('<b>┌───┐</b>', $joined);
    $this->assertStringContainsString('<h>H</h>', $joined);
    $this->assertStringContainsString('<c>x</c>', $joined);
    $this->assertStringContainsString('<b>│</b>', $joined);
  }

  #[DataProvider('dataProviderSelectedRowTakesItsOwnStyler')]
  public function testSelectedRowTakesItsOwnStyler(int $selected, bool $styled, array $expected): void {
    $lines = Table::render([], [['x'], ['y']], Border::Line, TRUE, 0, NULL, static fn(string $cell): string => '<c>' . $cell . '</c>', NULL, $selected, $styled ? static fn(string $cell): string => '<s>' . $cell . '</s>' : NULL);

    $this->assertSame($expected, [$lines[1], $lines[2]]);
  }

  public static function dataProviderSelectedRowTakesItsOwnStyler(): \Iterator {
    yield 'first row' => [0, TRUE, ['│ <s>x</s> │', '│ <c>y</c> │']];
    yield 'second row' => [1, TRUE, ['│ <c>x</c> │', '│ <s>y</s> │']];
    yield 'none selected' => [-1, TRUE, ['│ <c>x</c> │', '│ <c>y</c> │']];
    yield 'no selected styler' => [0, FALSE, ['│ <c>x</c> │', '│ <c>y</c> │']];
  }

  public function testOverflowShrinksAndEllipsizes(): void {
    // The single column cannot fit its cell in the cap, so it shrinks and the
    // cell is ellipsized rather than clipping the right border away.
    $expected = [
      '┌──────┐',
      '│ Name │',
      '├──────┤',
      '│ Wat… │',
      '└──────┘',
    ];

    $this->assertSame($expected, Table::render(['Name'], [['Watermelon']], Border::Line, TRUE, 8));
  }

  #[DataProvider('dataProviderOverflowKeepsTheStylingOfClippedCell')]
  public function testOverflowKeepsTheStylingOfClippedCell(bool $unicode, string $expected): void {
    $lines = Table::render([], [["\033[32mWatermelon\033[0m"]], Border::Line, $unicode, 8);

    $this->assertSame($expected, $lines[1]);
  }

  public static function dataProviderOverflowKeepsTheStylingOfClippedCell(): \Iterator {
    yield 'unicode ends the cut with an ellipsis' => [TRUE, "│ \033[32mWat…\033[0m │"];
    yield 'ascii hard-clips' => [FALSE, "| \033[32mWate\033[0m |"];
  }

  public function testOverflowHardClipsInAsciiMode(): void {
    $lines = Table::render(['Name'], [['Watermelon']], Border::Line, FALSE, 8);
    $joined = implode("\n", $lines);

    // ASCII has no ellipsis glyph, so an over-long cell is hard-clipped.
    $this->assertStringContainsString('| Wate |', $joined);
    $this->assertStringNotContainsString('…', $joined);
  }

  public function testFoldsCellLineBreaks(): void {
    // A cell that carries a line break stays one physical row, so the grid's
    // borders never desync - CRLF, CR and LF each fold to a space.
    $lines = Table::render(['H'], [["a\nb"], ["c\r\nd"], ["e\rf"]], Border::Line, TRUE);

    $this->assertCount(7, $lines);
    $this->assertStringContainsString('a b', $lines[3]);
    $this->assertStringContainsString('c d', $lines[4]);
    $this->assertStringContainsString('e f', $lines[5]);

    foreach ($lines as $line) {
      $this->assertStringNotContainsString("\n", $line);
    }
  }

  public function testOverflowFloorsColumnsAtOneColumn(): void {
    // Too many columns for the cap: every column shrinks to a single column and
    // the table is left as narrow as it can be, each cell an ellipsis.
    $lines = Table::render(['AA', 'BB'], [['CC', 'DD']], Border::Line, TRUE, 3);

    $this->assertCount(5, $lines);
    $this->assertSame('│ … │ … │', $lines[1]);
    $this->assertSame('│ … │ … │', $lines[3]);
  }

  /**
   * Tests that the widest columns shrink first, and evenly.
   *
   * @param list<string> $cells
   *   The cells of 1 row.
   * @param int $max_width
   *   The cap, in columns.
   * @param string $expected
   *   The drawn row.
   */
  #[DataProvider('dataProviderOverflowShrinksTheWidestColumns')]
  public function testOverflowShrinksTheWidestColumns(array $cells, int $max_width, string $expected): void {
    $this->assertSame($expected, Table::render([], [$cells], Border::Line, FALSE, $max_width)[1]);
  }

  public static function dataProviderOverflowShrinksTheWidestColumns(): \Iterator {
    yield 'the widest alone' => [['fig', 'watermelon'], 15, '| fig | water |'];
    yield 'an even share' => [['watermelon', 'watermelon'], 17, '| water | water |'];
    yield 'the spare column goes to the last' => [['watermelon', 'watermelon'], 18, '| water | waterm |'];
  }

  public function testWideCellsAndRowsAreMeasuredOnce(): void {
    $started = hrtime(TRUE);

    $this->assertSame(20, strlen(Table::render([], [[str_repeat('fig', 1000000)]], Border::Line, FALSE, 20)[1]));
    $this->assertCount(4002, Table::render([], [array_fill(0, 400, ''), ...array_fill(0, 3999, ['fig'])], Border::Line, FALSE));
    $this->assertLessThan(20, (hrtime(TRUE) - $started) / 1e9);
  }

  public function testTabInCellIsFoldedToSpace(): void {
    $rendered = implode("\n", Table::render([], [["Figs\tand plums"]], Border::Line, TRUE));

    $this->assertStringNotContainsString("\t", $rendered);
    $this->assertStringContainsString('Figs and plums', $rendered);
  }

}
