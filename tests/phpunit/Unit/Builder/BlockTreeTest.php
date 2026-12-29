<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Tests\Unit\Builder;

use DrevOps\PhpTui\Block\Board;
use DrevOps\PhpTui\Block\Field;
use DrevOps\PhpTui\Block\Legend;
use DrevOps\PhpTui\Block\Listing;
use DrevOps\PhpTui\Block\Log;
use DrevOps\PhpTui\Block\Markup;
use DrevOps\PhpTui\Block\Panel;
use DrevOps\PhpTui\Block\Progress;
use DrevOps\PhpTui\Block\Table;
use DrevOps\PhpTui\Block\TableSpec;
use DrevOps\PhpTui\Block\Tree;
use DrevOps\PhpTui\Builder\FieldBuilder;
use DrevOps\PhpTui\Builder\Form;
use DrevOps\PhpTui\Builder\PanelBuilder;
use DrevOps\PhpTui\Condition\Condition;
use DrevOps\PhpTui\FormException;
use DrevOps\PhpTui\Screen\Layout\GridLayout;
use DrevOps\PhpTui\Screen\Layout\LayoutManager;
use DrevOps\PhpTui\Screen\Layout\LayoutName;
use DrevOps\PhpTui\Screen\Layout\RegionName;
use DrevOps\PhpTui\Tests\Fixtures\Screen\Layout\OrchardLayoutName;
use DrevOps\PhpTui\Tests\Fixtures\Screen\Layout\OrchardRegion;
use DrevOps\PhpTui\Tests\Fixtures\Screen\Layout\RegionlessLayout;
use DrevOps\PhpTui\Tests\Fixtures\Screen\Layout\StallLayout;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Tests the tree of blocks a declaration writes.
 */
#[CoversClass(Form::class)]
#[CoversClass(PanelBuilder::class)]
#[CoversClass(FieldBuilder::class)]
#[Group('builder')]
final class BlockTreeTest extends TestCase {

  protected function setUp(): void {
    LayoutManager::reset();
  }

  protected function tearDown(): void {
    LayoutManager::reset();
  }

  /**
   * Tests that a declaration writes the kind of block its answer needs.
   *
   * @param \Closure $declare
   *   The declaration, given the panel builder.
   * @param class-string $expected
   *   The block class it writes.
   */
  #[DataProvider('dataProviderDeclarationWritesTheBlockItsAnswerNeeds')]
  public function testDeclarationWritesTheBlockItsAnswerNeeds(\Closure $declare, string $expected): void {
    $panel = $this->panel($declare);

    $this->assertInstanceOf($expected, $panel->in(RegionName::Content)->blocks()[0]);
  }

  /**
   * Data provider for testDeclarationWritesTheBlockItsAnswerNeeds().
   *
   * @return \Iterator<string,array{\Closure,string}>
   *   A declaration, and the block class it writes.
   */
  public static function dataProviderDeclarationWritesTheBlockItsAnswerNeeds(): \Iterator {
    yield 'a question collects' => [static fn(PanelBuilder $p): FieldBuilder => $p->text('Courier', 'courier'), Field::class];
    yield 'a choice collects' => [static fn(PanelBuilder $p): FieldBuilder => $p->select('Basket', 'basket'), Field::class];
    yield 'a note only shows' => [static fn(PanelBuilder $p): Markup => $p->note('Fresh produce', 'intro'), Markup::class];
    yield 'markup only shows' => [static fn(PanelBuilder $p): Markup => $p->markup('Fresh produce', id: 'intro'), Markup::class];
    yield 'a progress row only runs' => [static fn(PanelBuilder $p): Progress => $p->progress('Packing', 'packing'), Progress::class];
    yield 'a table only shows' => [static fn(PanelBuilder $p): Table => $p->table('orders', ['Fruit']), Table::class];
    yield 'a log only shows' => [static fn(PanelBuilder $p): Log => $p->log('bench'), Log::class];
    yield 'a board only shows' => [static fn(PanelBuilder $p): Board => $p->board('bench'), Board::class];
    yield 'a listing only shows' => [static fn(PanelBuilder $p): Listing => $p->listing('crates'), Listing::class];
  }

  public function testBoardIsPlacedInTheRegionAndKnownByItsId(): void {
    $board = NULL;
    $panel = $this->panel(static function (PanelBuilder $p) use (&$board): void {
      $p->table('orders', ['Fruit']);
      $board = $p->board('bench')->row('Apple', '3');
    });

    $this->assertInstanceOf(Board::class, $board);
    $this->assertSame($board, $panel->in(RegionName::Content)->blocks()[1]);
    $this->assertSame(['orders', 'bench'], $panel->ids());
  }

  public function testListingIsPlacedInTheRegionAndKnownByItsId(): void {
    $listing = NULL;
    $panel = $this->panel(static function (PanelBuilder $p) use (&$listing): void {
      $p->table('orders', ['Fruit']);
      $listing = $p->listing('crates', ['FRUIT'])->rows(['a' => ['Apple']]);
    });

    $this->assertInstanceOf(Listing::class, $listing);
    $this->assertSame($listing, $panel->in(RegionName::Content)->blocks()[1]);
    $this->assertSame([['FRUIT']], $listing->headerCells());
    $this->assertSame(['orders', 'crates'], $panel->ids());
  }

  public function testPinnedAndTailedBlocksArePlacedAtEachEndOfTheRegion(): void {
    $bench = new Board('bench');
    $note = new Markup('note', 'Crates leave at noon.');
    $listing = NULL;
    $panel = $this->panel(static function (PanelBuilder $p) use ($bench, $note, &$listing): void {
      $p->tail($note);
      $listing = $p->listing('crates', ['FRUIT']);
      $p->pin($bench);
    });

    $region = $panel->in(RegionName::Content);

    $this->assertSame([$bench], $region->pinnedBlocks());
    $this->assertSame([$note], $region->tailBlocks());
    $this->assertSame([$bench, $listing, $note], $region->blocks());
  }

  #[DataProvider('dataProviderPinningOrTailingCountsAsPlacing')]
  public function testPinningOrTailingCountsAsPlacing(string $method): void {
    $this->expectException(FormException::class);

    $this->panel(static function (PanelBuilder $p) use ($method): void {
      $p->{$method}(new Markup('note', 'Crates leave at noon.'));
      $p->layout(LayoutName::Panel);
    });
  }

  public static function dataProviderPinningOrTailingCountsAsPlacing(): \Iterator {
    yield 'pinned' => ['pin'];
    yield 'tailed' => ['tail'];
  }

  public function testTableAndLogKeepWhatTheyWereDeclaredWith(): void {
    $table = NULL;
    $log = NULL;
    $panel = $this->panel(static function (PanelBuilder $p) use (&$table, &$log): void {
      $table = $p->table('orders', ['Fruit', 'Crates']);
      $log = $p->log('bench', 5);
    });

    $this->assertSame([$table, $log], $panel->in(RegionName::Content)->blocks());
    $this->assertInstanceOf(Table::class, $table);
    $this->assertInstanceOf(Log::class, $log);
    $this->assertSame(['Fruit', 'Crates'], $table->headerCells());
    $this->assertSame(5, $log->lineLimit());
    $this->assertSame(['orders', 'bench'], $panel->ids());
  }

  public function testBlocksAreInTheRegionInTheOrderTheyWereWritten(): void {
    $panel = $this->panel(static function (PanelBuilder $p): void {
      $p->text('Courier', 'courier');
      $p->markup('Weighed at the packing bench.', id: 'weighing');
      $p->number('Basket weight', 'weight');
    });

    $ids = array_map(static fn(object $block): string => method_exists($block, 'id') ? (string) $block->id() : '', $panel->in(RegionName::Content)->blocks());

    $this->assertSame(['courier', 'weighing', 'weight'], $ids);
  }

  public function testTheBlockIsPlacedAsItIsWrittenRatherThanCopiedLater(): void {
    $builder = new PanelBuilder('main', 'Delivery');
    $field = $builder->text('Courier', 'courier');
    $builder->seal();

    $this->assertSame($field->block(), $builder->block()->in(RegionName::Content)->blocks()[0]);
  }

  public function testWithoutDeclaredLayoutPanelKeepsItsOneRegion(): void {
    $this->assertSame(['content'], $this->panel(static function (PanelBuilder $p): void {
      $p->text('Courier', 'courier');
    })->regionLayout()->names());
  }

  #[DataProvider('dataProviderLayoutRegisteredAsThePanelLayoutArrangesThePanel')]
  public function testLayoutRegisteredAsThePanelLayoutArrangesThePanel(\Closure $declare): void {
    LayoutManager::register(LayoutName::Panel, StallLayout::class);

    $panel = $this->panel($declare);

    $this->assertInstanceOf(StallLayout::class, $panel->regionLayout());
    // A block that names no region goes in the first one the layout declares.
    $this->assertCount(1, $panel->in(OrchardRegion::Aside)->blocks());
  }

  public static function dataProviderLayoutRegisteredAsThePanelLayoutArrangesThePanel(): \Iterator {
    yield 'no layout named' => [static fn(PanelBuilder $p): FieldBuilder => $p->text('Courier', 'courier')];
    yield 'the shipped name' => [static fn(PanelBuilder $p): FieldBuilder => $p->layout(LayoutName::Panel)->text('Courier', 'courier')];
  }

  public function testNamedLayoutGivesThePanelTheRegionsItDeclares(): void {
    $panel = $this->panel(static function (PanelBuilder $p): void {
      $p->layout(LayoutName::TwoColumn);
      $p->in(RegionName::Left)->text('Courier', 'courier');
      $p->in(RegionName::Right)->number('Basket weight', 'weight');
    });

    $this->assertSame(['left', 'right'], $panel->regionLayout()->names());
    $this->assertCount(1, $panel->in(RegionName::Left)->blocks());
    $this->assertCount(1, $panel->in(RegionName::Right)->blocks());
  }

  public function testBlockGoesInTheFirstRegionUntilAnotherIsNamed(): void {
    $panel = $this->panel(static function (PanelBuilder $p): void {
      $p->layout(LayoutName::TwoColumn);
      $p->text('Courier', 'courier');
    });

    $this->assertCount(1, $panel->in(RegionName::Left)->blocks());
    $this->assertCount(0, $panel->in(RegionName::Right)->blocks());
  }

  public function testGridDrawsEachSubPanelInTheWindowThatNamesIt(): void {
    $panel = $this->panel(static function (PanelBuilder $p): void {
      $p->layout(2);
      $p->text('Courier', 'courier');
      $p->panel('Left', 'left', static fn(PanelBuilder $sp): FieldBuilder => $sp->text('One', 'one'));
      $p->panel('Right', 'right', static fn(PanelBuilder $sp): FieldBuilder => $sp->text('Two', 'two'));
      $p->markup('Every crate is weighed at the bench.', id: 'note');
    });

    // Each sub-panel goes in the window that names it, and where a row sits is
    // which of the pair around them it is in: written before the windows it is
    // above them, written after it is below.
    $this->assertSame([['above'], ['window-1', 'window-2'], ['below']], $panel->regionLayout()->lines());
    $courier = $panel->in(RegionName::Above)->blocks()[0] ?? NULL;
    $note = $panel->in(RegionName::Below)->blocks()[0] ?? NULL;

    $this->assertInstanceOf(Field::class, $courier);
    $this->assertInstanceOf(Markup::class, $note);
    $this->assertSame('courier', $courier->id());
    $this->assertSame('note', $note->id());
    $this->assertSame(['left', 'right'], array_map(static fn(Panel $child): string => $child->id(), $panel->children()));

    $grid = $panel->regionLayout();
    $this->assertInstanceOf(GridLayout::class, $grid);
    $this->assertSame($panel->children()[0], $grid->window(1)->blocks()[0]);
    $this->assertSame($panel->children()[1], $grid->window(2)->blocks()[0]);
  }

  /**
   * Tests that an arrangement a panel could not honour is refused.
   *
   * @param \Closure $declare
   *   The declaration, given the panel builder.
   * @param string $message
   *   The message it is refused with.
   */
  #[DataProvider('dataProviderArrangementThatCouldNotBeHonouredIsRefused')]
  public function testArrangementThatCouldNotBeHonouredIsRefused(\Closure $declare, string $message): void {
    $this->expectException(FormException::class);
    $this->expectExceptionMessage($message);

    $this->panel($declare);
  }

  /**
   * Data provider for testArrangementThatCouldNotBeHonouredIsRefused().
   *
   * @return \Iterator<string,array{\Closure,string}>
   *   A declaration the builder refuses, and the message it refuses it with.
   */
  public static function dataProviderArrangementThatCouldNotBeHonouredIsRefused(): \Iterator {
    yield 'a name beside a grid' => [
      static function (PanelBuilder $p): void {
        $p->layout(LayoutName::TwoColumn, 2);
      },
      'Panel "main" declares a layout name beside a grid of sub-panels',
    ];

    yield 'two names' => [
      static function (PanelBuilder $p): void {
        $p->layout(LayoutName::TwoColumn, LayoutName::Default);
      },
      'Panel "main" declares 2 layouts; a panel is arranged by one.',
    ];

    yield 'a name after the blocks' => [
      static function (PanelBuilder $p): void {
        $p->text('Courier', 'courier');
        $p->layout(LayoutName::TwoColumn);
      },
      'Panel "main" declares a layout after placing blocks in the one it had',
    ];

    yield 'a grid after the blocks' => [
      static function (PanelBuilder $p): void {
        $p->text('Courier', 'courier');
        $p->layout(2);
      },
      'Panel "main" declares a layout after placing blocks in the one it had',
    ];

    yield 'a visual row nothing could be dealt into' => [
      static function (PanelBuilder $p): void {
        $p->layout(0, 2);
      },
      'Every visual row of a grid holds at least one window.',
    ];
  }

  /**
   * Tests that a presentation is the same block laid out another way.
   *
   * @param \Closure $declare
   *   The declaration, given the panel builder.
   * @param bool $bordered
   *   Whether the block is drawn in a border.
   * @param bool $tabular
   *   Whether the block carries a grid.
   */
  #[DataProvider('dataProviderMarkupPresentationsAreOneBlockDrawnThreeWays')]
  public function testMarkupPresentationsAreOneBlockDrawnThreeWays(\Closure $declare, bool $bordered, bool $tabular): void {
    $block = $this->panel($declare)->in(RegionName::Content)->blocks()[0];

    $this->assertInstanceOf(Markup::class, $block);
    $this->assertSame($bordered, $block->isBordered());
    $this->assertSame($tabular, $block->tableSpec() instanceof TableSpec);
  }

  /**
   * Data provider for testMarkupPresentationsAreOneBlockDrawnThreeWays().
   *
   * @return \Iterator<string,array{\Closure,bool,bool}>
   *   A declaration, whether it is bordered, and whether it carries a grid.
   */
  public static function dataProviderMarkupPresentationsAreOneBlockDrawnThreeWays(): \Iterator {
    yield 'prose' => [
      static function (PanelBuilder $p): void {
        $p->markup('Every crate is weighed at the packing bench.', id: 'weighing');
      },
      FALSE,
      FALSE,
    ];

    yield 'a card' => [
      static function (PanelBuilder $p): void {
        $p->markup('Deliveries leave at dawn.', id: 'notice')->border();
      },
      TRUE,
      FALSE,
    ];

    yield 'a grid' => [
      static function (PanelBuilder $p): void {
        $p->markup('Yields per crate', id: 'yields')->table(['Produce', 'Crates'], [['Apple', '12']]);
      },
      FALSE,
      TRUE,
    ];

    yield 'a note is the same block' => [
      static function (PanelBuilder $p): void {
        $p->note('Ready to pack', 'packing')->body('Framed with a border.')->border();
      },
      TRUE,
      FALSE,
    ];
  }

  public function testNoteAndMarkupCarryTheSameTitleAndBody(): void {
    $panel = $this->panel(static function (PanelBuilder $p): void {
      $p->note('Ready to pack', 'note')->body('Packed at dawn.');
      $p->markup('Packed at dawn.', 'Ready to pack', 'markup');
    });

    $blocks = $panel->in(RegionName::Content)->blocks();
    $note = $blocks[0];
    $markup = $blocks[1];

    $this->assertInstanceOf(Markup::class, $note);
    $this->assertInstanceOf(Markup::class, $markup);
    $this->assertSame([$markup->titleText(), $markup->bodyText()], [$note->titleText(), $note->bodyText()]);
  }

  public function testMarkupAppearsOnlyWhenAnEarlierAnswerCallsForIt(): void {
    $block = $this->panel(static function (PanelBuilder $p): void {
      $p->markup('Organic crates need current certification.', id: 'certified')->when(Condition::eq('organic', TRUE));
    })->in(RegionName::Content)->blocks()[0];

    $this->assertInstanceOf(Markup::class, $block);
    $this->assertTrue($block->appliesTo(['organic' => TRUE]));
    $this->assertFalse($block->appliesTo(['organic' => FALSE]));
  }

  public function testSectionAppearsOnlyWhenAnEarlierAnswerCallsForIt(): void {
    $panel = $this->panel(static function (PanelBuilder $p): void {
      $p->panel('Certification', 'certification', static function (PanelBuilder $sp): void {
        $sp->when(Condition::eq('organic', TRUE));
        $sp->text('Certifier', 'certifier');
      });
    });

    $section = $panel->children()[0];

    $this->assertTrue($section->appliesTo(['organic' => TRUE]));
    $this->assertFalse($section->appliesTo(['organic' => FALSE]));
  }

  public function testChainOfRulesStepsEveryBlockInFromWhatItWaitsOn(): void {
    $form = Form::create('Orchard')
      ->panel('Produce order', 'order', static function (PanelBuilder $p): void {
        $p->confirm('Organic only?', 'organic');
        $p->text('Certifier', 'certifier')->when(Condition::eq('organic', TRUE));
        $p->markup('Certified crates are packed apart.', id: 'crates')->when(Condition::ne('certifier', ''));

        $p->panel('Renewal', 'renewal', static function (PanelBuilder $sp): void {
          $sp->when(Condition::ne('certifier', ''));
          $sp->text('Renewed on', 'renewed_on');
          $sp->confirm('Send a reminder?', 'reminder')->when(Condition::ne('renewed_on', ''));
        });

        $p->number('Quantity', 'quantity');
        // Nothing can take a legend off the form, so it waits on no answer and
        // the walk passes over it rather than stamping a chain on it.
        $p->add(new Legend());
      });

    $depths = [];

    foreach (Tree::panels($form->root()->children()[0]) as $section) {
      $depths[$section->id()] = $section->nesting();

      foreach ($section->blocks() as $block) {
        if ($block instanceof Field || $block instanceof Markup) {
          $depths[$block->id()] = $block->nesting();
        }
      }
    }

    // One step per rule in the chain, whatever kind of block carries it: a
    // section's rule is one such step, counted once by everything it holds, and
    // a block with a rule of its own is the next step in from there.
    $this->assertSame([
      'order' => 0,
      'organic' => 0,
      'certifier' => 1,
      'crates' => 2,
      'quantity' => 0,
      'renewal' => 2,
      'renewed_on' => 2,
      'reminder' => 3,
    ], $depths);
  }

  public function testRulesThatNameEachOtherStopRatherThanDeepenForever(): void {
    $form = Form::create('Orchard')
      ->panel('Produce order', 'order', static function (PanelBuilder $p): void {
        $p->confirm('Organic only?', 'organic')->when(Condition::eq('certified', TRUE));
        $p->confirm('Certified?', 'certified')->when(Condition::eq('organic', TRUE));
      });

    $depths = [];

    foreach ($form->root()->children()[0]->in(RegionName::Content)->blocks() as $block) {
      if ($block instanceof Field) {
        $depths[$block->id()] = $block->nesting();
      }
    }

    // Each rule names the other, so the walk reaches a block it is already on:
    // that step back contributes nothing and the chain ends there rather than
    // deepening forever.
    $this->assertSame(['organic' => 2, 'certified' => 1], $depths);
  }

  public function testNestedPanelIsBlockInTheRegionAndPanelYouCanGoInto(): void {
    $panel = $this->panel(static function (PanelBuilder $p): void {
      $p->text('Courier', 'courier');
      $p->panel('Advanced', 'advanced', static fn(PanelBuilder $sp): FieldBuilder => $sp->text('Web root', 'webroot'));
    });

    $blocks = $panel->in(RegionName::Content)->blocks();

    $this->assertInstanceOf(Panel::class, $blocks[1]);
    $this->assertSame([$blocks[1]], $panel->children());
  }

  public function testEveryDeclaredPanelHangsFromOneRoot(): void {
    $form = Form::create('Orchard')
      ->panel('Delivery', 'delivery', static fn(PanelBuilder $p): FieldBuilder => $p->text('Courier', 'courier'))
      ->panel('Packing', 'packing', static fn(PanelBuilder $p): FieldBuilder => $p->text('Bench', 'bench'));

    $root = $form->root();

    $this->assertSame('Orchard', $root->titleText());
    $this->assertSame(['delivery', 'packing'], array_map(static fn(Panel $panel): string => $panel->id(), $root->children()));
    // The tree is the declaration, so asking for it again is the same tree
    // rather than a second copy of it.
    $this->assertSame($root, $form->root());
  }

  public function testTheTreeIsWrittenOnceAndHandedBackAsItStands(): void {
    $form = Form::create('Orchard')->panel('Delivery', 'delivery', static function (PanelBuilder $p): void {
      $p->select('Basket contents', 'basket')->option('apple', 'Apple')->default('apple');
    });

    $block = $form->root()->children()[0]->in(RegionName::Content)->blocks()[0];

    $this->assertInstanceOf(Field::class, $block);
    $this->assertSame('apple', $block->value());

    // The tree is written once and handed back as it stands, so a second call
    // reaches the very blocks the first one did.
    $this->assertSame($block, $form->root()->children()[0]->in(RegionName::Content)->blocks()[0]);
  }

  public function testLayoutDeclaringNoRegionHasNowhereToPutBlock(): void {
    LayoutManager::register(OrchardLayoutName::Bare, RegionlessLayout::class);

    $this->expectException(FormException::class);
    $this->expectExceptionMessage('Panel "main" is arranged by a layout declaring no region');

    $this->panel(static function (PanelBuilder $p): void {
      $p->layout(OrchardLayoutName::Bare);
    });
  }

  /**
   * Declare a panel and hand back the block it declared.
   *
   * @param \Closure $declare
   *   The declaration, given the panel builder.
   *
   * @return \DrevOps\PhpTui\Block\Panel
   *   The panel block.
   */
  protected function panel(\Closure $declare): Panel {
    $builder = new PanelBuilder('main', 'Delivery');
    $declare($builder);
    $builder->seal();

    return $builder->block();
  }

}
