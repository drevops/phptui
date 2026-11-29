<?php

declare(strict_types=1);

namespace Playground\Themes;

use DrevOps\PhpTui\Theme\DefaultTheme;
use DrevOps\PhpTui\Theme\Sgr;

/**
 * The default theme plus one theme-invented option: a value "accent" colour.
 *
 * The whole recipe for a custom option: an enum implementing
 * ThemeOptionInterface that lists the values it allows, named in
 * optionTypes() - so an unknown option or a bad value still throws - and read
 * with enumOption(). A consumer sets it the same way as the built-ins:
 * `->option(AccentOption::Accent, Accent::Warm)`.
 */
class AccentTheme extends DefaultTheme {

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function optionTypes(): array {
    return [AccentOption::class, ...parent::optionTypes()];
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function value(string $text, bool $emphatic = FALSE): string {
    return match ($this->enumOption(AccentOption::Accent, Accent::class, Accent::Cool)) {
      Accent::Warm => $this->paint($this->emphasize(Sgr::of(Sgr::Yellow), $emphatic), $text),
      Accent::Mono => $this->paint($this->emphasize(Sgr::of(Sgr::Grey), $emphatic), $text),
      Accent::Cool => parent::value($text, $emphatic),
    };
  }

}
