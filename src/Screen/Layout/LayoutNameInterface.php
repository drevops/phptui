<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Screen\Layout;

/**
 * A name a layout is picked by.
 *
 * The set is open: the library ships {@see LayoutName} for its own layouts,
 * and a consumer brings an enum of its own that implements this interface and
 * registers each case with {@see LayoutManager::register()}.
 *
 * @package DrevOps\PhpTui\Screen\Layout
 */
interface LayoutNameInterface extends \BackedEnum {

}
