<?php

declare(strict_types=1);

namespace DrevOps\PhpTui\Theme;

/**
 * The display options the shipped themes read.
 *
 * The backing value names the option in an error message.
 *
 * @package DrevOps\PhpTui\Theme
 */
enum ThemeOption: string implements ThemeOptionInterface {

  // The dark or light palette, as a {@see Mode}.
  case Mode = 'mode';

  // Whether ANSI colour is drawn.
  case Color = 'color';

  // Whether Unicode glyphs are drawn rather than their ASCII stand-ins.
  case Unicode = 'unicode';

  // Whether the markdown subset in descriptions and notes is drawn.
  case Markdown = 'markdown';

  // Whether a conditional block is indented under what it depends on.
  case IndentConditional = 'indent_conditional';

  // The vertical rhythm, as a {@see Spacing}.
  case Spacing = 'spacing';

  // The frame border, as a {@see Border}.
  case Border = 'border';

  // The field input style, as a {@see FieldStyle}.
  case Field = 'field';

  // Whether the frame stretches to the whole terminal.
  case Fullscreen = 'fullscreen';

  // The horizontal anchor of a fullscreen frame, as an {@see HAlign}.
  case HAlign = 'halign';

  // The vertical anchor of a fullscreen frame, as a {@see VAlign}.
  case VAlign = 'valign';

  // The narrowest terminal a fullscreen frame draws in, in columns.
  case MinWidth = 'min_width';

  // The shortest terminal a fullscreen frame draws in, in rows.
  case MinHeight = 'min_height';

  // The widest a fullscreen frame grows, in columns; 0 leaves it uncapped.
  case MaxWidth = 'max_width';

  // The tallest a fullscreen frame grows, in rows; 0 leaves it uncapped.
  case MaxHeight = 'max_height';

  /**
   * {@inheritdoc}
   */
  public function allowed(): ?array {
    return match ($this) {
      self::Mode => Mode::cases(),
      self::Spacing => Spacing::cases(),
      self::Border => Border::cases(),
      self::Field => FieldStyle::cases(),
      self::HAlign => HAlign::cases(),
      self::VAlign => VAlign::cases(),
      self::Color, self::Unicode, self::Markdown, self::IndentConditional, self::Fullscreen => [TRUE, FALSE],
      self::MinWidth, self::MinHeight, self::MaxWidth, self::MaxHeight => NULL,
    };
  }

}
