<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Theme\Capability;

/**
 * A theme that can dim text behind something drawn over it.
 *
 * Declaring this lets a driver draw 1 thing over another and keep the text
 * behind visible but subdued. Blanking that text loses the reader's place, and
 * leaving it at full weight makes the 2 layers compete.
 *
 * @package DrevOps\PhpTui\Theme\Capability
 */
interface DimCapableInterface {

  /**
   * Dim text, so what is drawn over it reads as being in front.
   *
   * @param string $text
   *   The text.
   *
   * @return string
   *   The dimmed text.
   */
  public function dim(string $text): string;

}
