<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Tests\Unit\Screen;

use DrevOps\PhpTui\Block\Actions;
use DrevOps\PhpTui\Block\Breadcrumb;
use DrevOps\PhpTui\Block\Buttons;
use DrevOps\PhpTui\Block\Field;
use DrevOps\PhpTui\Block\Legend;
use DrevOps\PhpTui\Block\Markup;
use DrevOps\PhpTui\Block\Panel;
use DrevOps\PhpTui\Builder\PanelBuilder;
use DrevOps\PhpTui\FormException;
use DrevOps\PhpTui\Screen\Assembler;
use DrevOps\PhpTui\Screen\Collector;
use DrevOps\PhpTui\Screen\Layout\RegionName;
use DrevOps\PhpTui\Screen\ScreenRenderer;
use DrevOps\PhpTui\Tests\Fixtures\Screen\Layout\BareLayout;
use DrevOps\PhpTui\Tests\Fixtures\Screen\Layout\HomelessLayout;
use DrevOps\PhpTui\Tests\Fixtures\Screen\Layout\OrchardRegion;
use DrevOps\PhpTui\Tests\Fixtures\Screen\Layout\StallLayout;
use DrevOps\PhpTui\Theme\Border;
use DrevOps\PhpTui\Theme\DefaultTheme;
use DrevOps\PhpTui\Theme\ThemeOption;
use DrevOps\PhpTui\Theme\ThemeOptions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Tests that the hierarchy is what is there, not what you have to type.
 */
#[CoversClass(PanelBuilder::class)]
#[CoversClass(Assembler::class)]
#[Group('screen')]
final class BuilderTest extends TestCase {

  public function testThreeFieldFormNamesNoneOfTheHierarchy(): void {
    $panel = $this->panel(function (PanelBuilder $p): void {
      $p->text('Courier', 'courier')->default('Valley Runs');
      $p->number('Basket weight', 'weight')->default(1200);
      $p->confirm('Organic only?', 'organic')->default(TRUE);
    });

    $this->assertSame(['courier' => 'Valley Runs', 'weight' => 1200, 'organic' => TRUE], (new Collector())->collect($panel));
  }

  public function testMarkupBetweenTwoFieldsDoesNotChangeTheShapeOfTheCode(): void {
    $panel = $this->panel(function (PanelBuilder $p): void {
      $p->text('Courier', 'courier')->default('Valley Runs');
      $p->markup('Every crate is weighed at the packing bench.', id: 'weighing');
      $p->number('Basket weight', 'weight')->default(1200);
    });

    $blocks = $panel->regionLayout()->in(RegionName::Content)->blocks();

    $this->assertInstanceOf(Field::class, $blocks[0]);
    $this->assertInstanceOf(Markup::class, $blocks[1]);
    $this->assertInstanceOf(Field::class, $blocks[2]);
  }

  public function testTheAssemblerFurnishesTheScreenTheLayoutWouldNot(): void {
    $panel = $this->panel(function (PanelBuilder $p): void {
      $p->text('Courier', 'courier')->default('Valley Runs');
    });

    $screen = (new Assembler())->assemble($panel);

    // The layout declared three regions and named no block; the assembler put
    // the standard furniture in them - the buttons beside the panel rather
    // than among the rows it declared.
    $this->assertInstanceOf(Breadcrumb::class, $screen->in(RegionName::Header)->blocks()[0]);
    $this->assertInstanceOf(Legend::class, $screen->in(RegionName::Footer)->blocks()[0]);
    $this->assertSame($panel, $screen->in(RegionName::Content)->blocks()[0]);
    $this->assertInstanceOf(Actions::class, $screen->in(RegionName::Content)->blocks()[1]);

    // And nothing at all in the panel: the form declared one row, and one row
    // is what it still holds.
    $this->assertCount(1, $panel->in(RegionName::Content)->blocks());
  }

  public function testFormThatHidesItsButtonsIsAssembledWithNone(): void {
    $panel = $this->panel(function (PanelBuilder $p): void {
      $p->text('Courier', 'courier')->default('Valley Runs');
    })->buttons(new Buttons(FALSE));

    $this->assertSame([$panel], (new Assembler())->assemble($panel)->in(RegionName::Content)->blocks());
  }

  public function testLayoutSendsEachPieceWhereItSaysRatherThanWhereItsNamesSuggest(): void {
    $panel = $this->panel(function (PanelBuilder $p): void {
      $p->text('Courier', 'courier')->default('Valley Runs');
    });

    $screen = (new Assembler())->assemble($panel, StallLayout::class);

    // It declares neither a header nor a footer and still shows the trail,
    // because it says where the trail goes rather than being read for names.
    $this->assertInstanceOf(Breadcrumb::class, $screen->in(OrchardRegion::Aside)->blocks()[0]);
    $this->assertInstanceOf(Legend::class, $screen->in(OrchardRegion::Aside)->blocks()[1]);
    $this->assertSame($panel, $screen->in(OrchardRegion::Main)->blocks()[0]);
    $this->assertInstanceOf(Actions::class, $screen->in(OrchardRegion::Main)->blocks()[1]);
  }

  public function testLayoutThatRefusesFurnitureIsDrawnWithoutIt(): void {
    $screen = (new Assembler())->assemble($this->panel(), BareLayout::class);

    // Refusing is not the same as having nowhere: the regions are there, and
    // the layout still keeps the trail and the keys off the screen.
    $this->assertSame([], $screen->in(RegionName::Header)->blocks());
    $this->assertSame([], $screen->in(RegionName::Footer)->blocks());
    $this->assertCount(2, $screen->in(RegionName::Content)->blocks());
  }

  public function testLayoutWithNowhereToDrawTheFormIsRefusedWhereItIsNamed(): void {
    $this->expectException(FormException::class);
    $this->expectExceptionMessage('keeps no place for the form itself, so there is nowhere to draw it');

    (new Assembler())->assemble($this->panel(), HomelessLayout::class);
  }

  public function testAnAssembledScreenDrawsEndToEnd(): void {
    $panel = $this->panel(function (PanelBuilder $p): void {
      $p->text('Courier', 'courier')->default('Valley Runs');
    });

    $screen = (new Assembler())->assemble($panel);
    // The theme is told the frame is unboxed because the renderer is drawing it
    // unboxed: the buttons take their rules from the frame, so a theme that
    // claimed a border here would draw a line nothing joins.
    $rendered = (new ScreenRenderer(new DefaultTheme(40, ThemeOptions::create()->with(ThemeOption::Color, FALSE)->with(ThemeOption::Border, Border::None))))->render($screen, 40, 6);
    $lines = array_map(rtrim(...), explode("\n", $rendered));

    $this->assertSame('Delivery', $lines[0]);
    $this->assertSame('  Courier  Valley Runs', $lines[1]);
    $this->assertCount(6, $lines);
    $this->assertStringContainsString('to move', $lines[5]);
  }

  public function testTheAssembledLegendIsReadOutOfThePanelsOwnBindings(): void {
    $legend = (new Assembler())->assemble($this->panel())->in(RegionName::Footer)->blocks()[0];

    $this->assertInstanceOf(Legend::class, $legend);
    $this->assertSame('↑/↓ to move · ↵ to select · ESC to go back', $legend->render(new DefaultTheme(80, ThemeOptions::create()->with(ThemeOption::Color, FALSE))));
  }

  /**
   * Declare a panel and hand back the block it declared.
   *
   * @param \Closure|null $declare
   *   The declaration, given the panel builder; NULL declares an empty panel.
   *
   * @return \DrevOps\PhpTui\Block\Panel
   *   The panel block.
   */
  protected function panel(?\Closure $declare = NULL): Panel {
    $builder = new PanelBuilder('main', 'Delivery');

    if ($declare instanceof \Closure) {
      $declare($builder);
    }

    $builder->seal();

    return $builder->block();
  }

}
