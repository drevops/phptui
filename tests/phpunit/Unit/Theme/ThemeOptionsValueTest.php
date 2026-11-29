<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Tests\Unit\Theme;

use DrevOps\PhpTui\Tests\Fixtures\Theme\Accent;
use DrevOps\PhpTui\Tests\Fixtures\Theme\AccentOption;
use DrevOps\PhpTui\Theme\Border;
use DrevOps\PhpTui\Theme\FieldStyle;
use DrevOps\PhpTui\Theme\HAlign;
use DrevOps\PhpTui\Theme\Mode;
use DrevOps\PhpTui\Theme\Spacing;
use DrevOps\PhpTui\Theme\ThemeOption;
use DrevOps\PhpTui\Theme\ThemeOptions;
use DrevOps\PhpTui\Theme\VAlign;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Tests the theme options value and the shipped option enum.
 */
#[CoversClass(ThemeOptions::class)]
#[CoversClass(ThemeOption::class)]
#[Group('theme')]
final class ThemeOptionsValueTest extends TestCase {

  public function testWithReturnsACopy(): void {
    $empty = ThemeOptions::create();
    $set = $empty->with(ThemeOption::Color, FALSE);

    $this->assertFalse($empty->has(ThemeOption::Color));
    $this->assertNull($empty->get(ThemeOption::Color));
    $this->assertTrue($set->has(ThemeOption::Color));
    $this->assertFalse($set->get(ThemeOption::Color));
  }

  public function testWithReplacesAValue(): void {
    $options = ThemeOptions::create()->with(ThemeOption::Border, Border::Line)->with(ThemeOption::Border, Border::None);

    $this->assertSame(Border::None, $options->get(ThemeOption::Border));
    $this->assertCount(1, $options->entries());
  }

  public function testWithDefaultKeepsAStatedValue(): void {
    $options = ThemeOptions::create()->with(ThemeOption::Mode, Mode::Light);

    $this->assertSame(Mode::Light, $options->withDefault(ThemeOption::Mode, Mode::Dark)->get(ThemeOption::Mode));
    $this->assertTrue($options->withDefault(ThemeOption::Color, TRUE)->get(ThemeOption::Color));
  }

  public function testOverFallsBackToTheBase(): void {
    $base = ThemeOptions::create()->with(ThemeOption::Color, TRUE)->with(ThemeOption::Mode, Mode::Dark);
    $options = ThemeOptions::create()->with(ThemeOption::Color, FALSE)->over($base);

    $this->assertFalse($options->get(ThemeOption::Color));
    $this->assertSame(Mode::Dark, $options->get(ThemeOption::Mode));
  }

  public function testEntriesListEachOptionWithItsValue(): void {
    $options = ThemeOptions::create()->with(ThemeOption::Color, FALSE)->with(AccentOption::Accent, Accent::Warm);

    $this->assertSame([[ThemeOption::Color, FALSE], [AccentOption::Accent, Accent::Warm]], $options->entries());
  }

  #[DataProvider('dataProviderAllowed')]
  public function testAllowed(ThemeOption $option, ?array $expected): void {
    $this->assertSame($expected, $option->allowed());
  }

  public static function dataProviderAllowed(): \Iterator {
    yield 'mode' => [ThemeOption::Mode, Mode::cases()];
    yield 'spacing' => [ThemeOption::Spacing, Spacing::cases()];
    yield 'border' => [ThemeOption::Border, Border::cases()];
    yield 'field' => [ThemeOption::Field, FieldStyle::cases()];
    yield 'halign' => [ThemeOption::HAlign, HAlign::cases()];
    yield 'valign' => [ThemeOption::VAlign, VAlign::cases()];
    yield 'a switch' => [ThemeOption::Markdown, [TRUE, FALSE]];
    yield 'a size' => [ThemeOption::MaxHeight, NULL];
  }

}
