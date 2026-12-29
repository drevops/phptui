<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Tests\Unit\Screen\Layout;

use DrevOps\PhpTui\FormException;
use DrevOps\PhpTui\Screen\Axis;
use DrevOps\PhpTui\Screen\Layout\AbstractLayout;
use DrevOps\PhpTui\Screen\Layout\DefaultLayout;
use DrevOps\PhpTui\Screen\Layout\GridLayout;
use DrevOps\PhpTui\Screen\Layout\LayoutInterface;
use DrevOps\PhpTui\Screen\Layout\LayoutManager;
use DrevOps\PhpTui\Screen\Layout\LayoutName;
use DrevOps\PhpTui\Screen\Layout\PanelLayout;
use DrevOps\PhpTui\Screen\Layout\TwoColumnLayout;
use DrevOps\PhpTui\Tests\Fixtures\Screen\Layout\OrchardLayoutName;
use DrevOps\PhpTui\Tests\Fixtures\Screen\Layout\OrchardRegion;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use org\bovigo\vfs\vfsStream;

/**
 * Tests the layout registry: three ways to reach a layout, one per call.
 */
#[CoversClass(LayoutManager::class)]
#[Group('screen')]
final class LayoutManagerTest extends TestCase {

  protected function setUp(): void {
    LayoutManager::reset();
  }

  protected function tearDown(): void {
    LayoutManager::reset();
  }

  public function testTheShippedLayoutsAreTheClassesThatShip(): void {
    $built = [];

    foreach (LayoutName::cases() as $name) {
      $built[$name->value] = LayoutManager::create($name)::class;
    }

    $this->assertSame([
      LayoutName::Default->value => DefaultLayout::class,
      LayoutName::Panel->value => PanelLayout::class,
      LayoutName::TwoColumn->value => TwoColumnLayout::class,
    ], $built);

    // The names are read from the directory, so a layout file with no case,
    // or a case with no layout file, fails here.
    $this->assertSame(array_column(LayoutName::cases(), 'value'), LayoutManager::names());
  }

  public function testTheDirectoryIsReadThroughStreamWrapper(): void {
    // A packaged library reads its own directory over phar://, which glob()
    // cannot do. vfsStream is a stream wrapper too, so it reproduces that
    // without building a PHAR.
    vfsStream::setup('layouts', NULL, [
      'PanelLayout.php' => '',
      'DefaultLayout.php' => '',
      'LayoutInterface.php' => '',
      'README.md' => '',
      'Nested' => [],
    ]);

    $files = (new \ReflectionMethod(LayoutManager::class, 'files'))->invoke(NULL, vfsStream::url('layouts'));

    $this->assertSame(['DefaultLayout', 'LayoutInterface', 'PanelLayout'], $files);
  }

  public function testEachCallHandsBackLayoutOfItsOwn(): void {
    // Two forms picking the same layout must not share its regions, or one
    // would see the other's blocks.
    $this->assertNotSame(LayoutManager::create(LayoutName::Default), LayoutManager::create(LayoutName::Default));
  }

  public function testConsumerRegistersItsOwnUnderShortName(): void {
    LayoutManager::register(OrchardLayoutName::Sidebar, SidebarLayoutFixture::class);

    $this->assertInstanceOf(SidebarLayoutFixture::class, LayoutManager::create(OrchardLayoutName::Sidebar));
    $this->assertSame(['default', 'panel', 'two-column', 'sidebar'], LayoutManager::names());
  }

  #[DataProvider('dataProviderRegisteringUnderShippedNameReplacesTheShippedLayout')]
  public function testRegisteringUnderShippedNameReplacesTheShippedLayout(LayoutName $name, string $shipped): void {
    LayoutManager::register($name, SidebarLayoutFixture::class);

    $this->assertSame(SidebarLayoutFixture::class, LayoutManager::create($name)::class);
    // A string is a class name, so it still builds the shipped class.
    $this->assertSame(LayoutManager::create($shipped)::class, $shipped);
    $this->assertSame(['default', 'panel', 'two-column'], LayoutManager::names());

    LayoutManager::reset();

    $this->assertSame(LayoutManager::create($name)::class, $shipped);
  }

  public static function dataProviderRegisteringUnderShippedNameReplacesTheShippedLayout(): \Iterator {
    yield 'default' => [LayoutName::Default, DefaultLayout::class];
    yield 'panel' => [LayoutName::Panel, PanelLayout::class];
    yield 'two columns' => [LayoutName::TwoColumn, TwoColumnLayout::class];
  }

  public function testCreateWithoutNameUsesTheLayoutRegisteredAsDefault(): void {
    LayoutManager::register(LayoutName::Default, SidebarLayoutFixture::class);

    $this->assertInstanceOf(SidebarLayoutFixture::class, LayoutManager::create());
  }

  public function testTheLastRegistrationUnderNameWins(): void {
    LayoutManager::register(LayoutName::Default, SidebarLayoutFixture::class);
    LayoutManager::register(LayoutName::Default, TwoColumnLayout::class);

    $this->assertInstanceOf(TwoColumnLayout::class, LayoutManager::create(LayoutName::Default));
  }

  public function testClassNameWorksWithoutRegistering(): void {
    $this->assertInstanceOf(SidebarLayoutFixture::class, LayoutManager::create(SidebarLayoutFixture::class));
  }

  public function testAnUnknownNameListsTheOnesThereAre(): void {
    $this->expectException(FormException::class);
    $this->expectExceptionMessage('Unknown layout "sidebar". Registered: default, panel, two-column.');

    LayoutManager::create(OrchardLayoutName::Sidebar);
  }

  public function testNameAsStringIsNotLookedUp(): void {
    // A string is a class name, so a shipped name spelled as one is unknown.
    $this->expectException(FormException::class);
    $this->expectExceptionMessage('Unknown layout "panel".');

    LayoutManager::create('panel');
  }

  public function testRegisteringSomethingThatIsNotLayoutIsRefused(): void {
    $this->expectException(FormException::class);
    $this->expectExceptionMessage('Layout class "stdClass" must implement ' . LayoutInterface::class . '.');

    LayoutManager::register(OrchardLayoutName::Bogus, \stdClass::class);
  }

  public function testBuildingSomethingThatIsNotLayoutIsRefused(): void {
    $this->expectException(FormException::class);
    $this->expectExceptionMessage('Unknown layout "stdClass".');

    LayoutManager::create(\stdClass::class);
  }

  public function testArrangementNobodyCanBuildIsRefusedWhereItIsNamed(): void {
    $this->expectException(FormException::class);
    $this->expectExceptionMessage('Layout class "' . AbstractLayout::class . '" cannot be built from a name alone.');

    LayoutManager::register(OrchardLayoutName::Abstract, AbstractLayout::class);
  }

  public function testBuildingArrangementNobodyCanBuildIsRefusedToo(): void {
    $this->expectException(FormException::class);
    $this->expectExceptionMessage('Layout class "' . AbstractLayout::class . '" cannot be built from a name alone.');

    LayoutManager::create(AbstractLayout::class);
  }

  public function testArrangementBuiltFromShapeIsNotReachedByName(): void {
    // A name carries no shape, and two grids of different shapes are different
    // arrangements, so the grid is not among the names a form can pick.
    $this->assertNotContains('grid', LayoutManager::names());

    $this->expectException(FormException::class);
    $this->expectExceptionMessage('Unknown layout "grid". Registered: default, panel, two-column.');

    LayoutManager::create(OrchardLayoutName::Grid);
  }

  public function testArrangementBuiltFromShapeIsRefusedByItsClassToo(): void {
    // The other two routes hand over no more than a name does, so what a name
    // cannot reach a class name cannot reach either.
    $this->expectException(FormException::class);
    $this->expectExceptionMessage('Layout class "' . GridLayout::class . '" cannot be built from a name alone.');

    LayoutManager::create(GridLayout::class);
  }

  public function testRegisteringArrangementBuiltFromShapeIsRefused(): void {
    $this->expectException(FormException::class);
    $this->expectExceptionMessage('Layout class "' . GridLayout::class . '" cannot be built from a name alone.');

    LayoutManager::register(OrchardLayoutName::Grid, GridLayout::class);
  }

}

/**
 * A layout registered by a consumer rather than shipped.
 */
final class SidebarLayoutFixture extends AbstractLayout {

  /**
   * Construct the layout.
   */
  public function __construct() {
    parent::__construct(Axis::Columns);

    $this->region(OrchardRegion::Sidebar)->fixed(24);
    $this->region(OrchardRegion::Main)->scrolls();
  }

}
