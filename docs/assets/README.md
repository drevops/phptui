# Terminal SVG assets

This directory holds the generated terminal renders that the project README and the documentation site embed. The scripts in [`../util`](../util) produce every file here, so don't edit them by hand.

## Naming convention

Each filename spells out the file's properties:

```text
<subject>-<mode>-<motion>[-bordered][-ascii][-no-ansi].svg
```

| Segment     | Values                 | Meaning                                            |
|-------------|------------------------|----------------------------------------------------|
| `subject`   | Such as `field-text`, `theme-midnight` or `progress-bar` | What the file shows: a field, another block, a panel demo, a theme preview or a primitive |
| `mode`      | `dark` \| `light`      | Color scheme                                       |
| `motion`    | `animated` \| `static` | An animation or a single frame                     |
| `-bordered` | Present when set       | Inside the rounded border frame (theme previews only) |
| `-ascii`    | Present when set       | Textual glyphs in place of the default Unicode     |
| `-no-ansi`  | Present when set       | No color, in place of the default color            |

A theme preview's subject carries the theme name, so its `mode` segment still reads `dark` or `light`: `theme-midnight-dark-static.svg`. Unicode and color are the unmarked defaults. `field-text-dark-animated.svg` is the dark Unicode color animation, and `field-text-dark-static-ascii-no-ansi.svg` is its ASCII static twin with no color.

Field cards and panel demos render at the default look, inside the rounded border frame, and carry no marker. Only the theme previews come both framed and borderless, so only they use the `-bordered` marker.

## What generates what

`update-assets.php` is the single entry point. Run without arguments, it records every live-terminal job in parallel and starts 4 deterministic generators beside them: `render-field-svgs.php`, `render-theme-svgs.php`, `render-progress-svgs.php` and `render-output-svgs.php`. After they finish, it renders the social card and runs `audit-svgs.php` over the whole set.

- **`update-assets.php`** records from a live terminal: the full panel demos, the field montage (`fields-*`), the option-group frames, the password-reveal frame, discovery, headless collection, the test harness and the custom `theme-ocean` recording. `--record <job>` re-runs 1 job.
- **`render-field-svgs.php`** drives every field through the library's own keystroke harness, with no terminal. It writes the animated cards (`field-*-dark-animated*.svg`) and the static screenshots (`field-*-dark-static*.svg`) in all 4 display modes, both framed by the rounded border. It renders the blocks beside the fields the same way, named for their subject: `markup-*`, `markup-markdown-*`, `markup-table-*`, `progress-row-*`, `live-table-*`, `live-log-*`, `board-*` and `live-listing-*`.
- **`render-anatomy-svgs.php`** draws the annotated diagrams on the field anatomy page (`anatomy-*`). It renders a real field frame through the keystroke harness and draws the callouts as vectors around it, so nothing is injected into the frame. Run it on its own: `update-assets.php` skips it, because the diagrams change when the callouts change.
- **`render-theme-svgs.php`** renders the built-in theme previews through the keystroke harness. Each adaptive theme gets `theme-<name>-<dark|light>-static[-bordered].svg`. `dos` gets only the dark and light pair, because it draws its own window on its own surface.
- **`render-progress-svgs.php`** writes the progress primitive's assets (`progress-spinner-*`, `progress-bar-*`). The primitive is a single line the theme redraws in place. The script drives it against an in-memory terminal and splits the output into frames on the carriage return. It renders the animation and 1 mid-run static frame in all 4 display modes, borderless.
- **`render-output-svgs.php`** writes the output primitives' assets (`output-box-*`, `output-card-*`, `output-table-*`, `output-status-*`, `output-definitions-*`, `output-text-*`). It drives each primitive against an in-memory terminal in all 4 display modes, borderless. These assets are static only, because the output primitives write finished lines and return.
- **`render-social-card.php`** writes the 1 non-SVG asset, `social-card.png`. It composes the 1200x630 Open Graph image from `quickstart-dark-static.svg` and the site branding, then screenshots it with agent-browser. `update-assets.php` runs it after the workers, because the SVG it composes must exist first. `themeConfig.image` in `docusaurus.config.js` references the image.

Every dark SVG gets its `-light-` twin in the same pass that writes it, so each pair stays in step. The shared `svg-light-twin.php` recolors the surface and foreground grays. The theme previews render their light palettes for real, and `theme-ocean-dark-animated.svg` has no light twin because it shows a custom palette. Every animated SVG is slowed to a shared playback factor, so the motion stays readable.
