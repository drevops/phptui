<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Screen\Layout;

/**
 * A name a layout declares a region under, and a block addresses it by.
 *
 * The set is open: the library ships {@see RegionName} for the regions its own
 * layouts declare, and a custom layout brings an enum of its own that
 * implements this interface for the regions it declares.
 *
 * @package DrevOps\PhpTui\Screen\Layout
 */
interface RegionNameInterface extends \BackedEnum {

}
