<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Theme;

/**
 * A name a theme is selected by.
 *
 * The set is open: the library ships {@see ThemeName} for its own themes, and
 * a consumer brings an enum of its own that implements this interface and
 * registers each case with {@see ThemeManager::register()}.
 *
 * @package DrevOps\PhpTui\Theme
 */
interface ThemeNameInterface extends \BackedEnum {

}
