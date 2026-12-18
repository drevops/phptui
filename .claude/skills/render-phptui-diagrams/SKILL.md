---
name: render-phptui-diagrams
description: Use when updating the TUI diagrams under docs/static/diagrams/ after a structural change in src/, re-exporting their SVGs after editing a .drawio file, or adding a new data-flow (sequence) diagram. Triggers on "render diagrams", "export the diagrams", "update the architecture diagrams", "add a data-flow diagram for <flow>".
---

# Render TUI diagrams

`docs/static/diagrams/` holds the TUI engine's diagrams as draw.io files (`.drawio`), each exported to a light `<name>.svg` and a dark `<name>-dark.svg`:

- `architecture.drawio` - the `src/` classes grouped into packages, with the dependencies between the packages
- `dataflow-collect.drawio` - the headless collection lifecycle, `Tui::collect()` (a sequence diagram)
- `dataflow-tui.drawio` - the interactive panel-TUI loop, `ScreenController::run()` (a sequence diagram)

The "How it runs" part of `docs/content/specification.mdx` embeds the SVGs, and the "Diagrams" section of `docs/content/contributing.mdx` lists the sources with the export commands.

All content is derived from the source under `src/`, never from design docs. If the diagrams and the code disagree, the code wins.

## Prerequisite

The draw.io desktop app provides the `drawio` CLI (`brew install --cask drawio`). Draw new or reshaped diagrams with the `drawio-skill` skill.

## Task A - re-export every SVG

After editing any `.drawio` file, run these from `docs/static/diagrams/` for each `<name>`, then confirm each `.svg` changed and stop:

```bash
drawio -x -f svg --theme light -t --embed-svg-fonts false -o <name>.svg <name>.drawio
drawio -x -f svg --theme dark -t --embed-svg-fonts false -o <name>-dark.svg <name>.drawio
```

`--theme dark` maps each fill to a dark tint of the same hue, so the dark SVG never needs a hand-drawn twin. `-t` leaves the background transparent so each SVG sits on the site's own surface. `--embed-svg-fonts false` keeps each file small; browsers fall back to Helvetica or Arial.

Open both SVGs in a browser and look at them before committing: an export that completes is not proof the boxes and labels fit.

## Task B - add a new data-flow diagram

1. **Trace the flow from source.** Pick the entry method (such as `Tui::collect()` or `ScreenController::run()`) and follow it through the classes it calls: `InputResolver`, the discovery specs, `Deriver`, `Derive` and `Transform`, `Condition`, `HandlerRegistry`, then `Answers`, the theme and the blocks on the way out.
2. **Write the sequence** as participants and messages for the `drawio-skill` sequence layout (`seqlayout.py`): a forward call for each step and a return for each result. Loops and branches become notes on the lifeline that runs them, as in `dataflow-collect.drawio`.
3. **Generate** `docs/static/diagrams/dataflow-<flow>.drawio`, widen any note whose text overflows, and export both SVGs (Task A).
4. **List** it in the table in the "Diagrams" section of `docs/content/contributing.mdx`.
5. **Embed** it in the "How it runs" part of `docs/content/specification.mdx` with `<ThemedImage>`, so it follows the site's dark-mode toggle:

   ```jsx
   <ThemedImage alt="<caption>" sources={{light: useBaseUrl('/diagrams/dataflow-<flow>.svg'), dark: useBaseUrl('/diagrams/dataflow-<flow>-dark.svg')}} width="100%" />
   ```

## Task C - keep the walkthrough current

The walkthrough is the "How it runs" part of `docs/content/specification.mdx`, and it is the only one. It walks through describing a form, attaching handlers, the headless collection lifecycle and the interactive TUI, embedding the 3 diagrams at the points they support. After any structural change (a new package or class, a changed lifecycle step, a new diagram), update the walkthrough's prose so it still matches `src/`, update the affected `.drawio` file, and re-export (Task A) in the same change.

The project keeps 2 pages about the library as a whole and no more: `specification.mdx` for how it works and `themes.mdx` for how it looks. Put a structural change on whichever of the 2 owns the question it answers; never start a third page for it.

## Conventions

- `architecture.drawio` draws each package as a titled container holding 1 box per class, with interfaces in italics and a dashed border. Arrows join packages, never single classes, so the diagram stays legible.
- Package colors use the draw.io palette, keyed by package: Declaring yellow (`#fff2cc`), Block blue (`#dae8fc`), Theme teal (`#b0e3e6`), Collecting green (`#d5e8d4`), Arranging red (`#f8cecc`), Terminal grey (`#f5f5f5`), Behavior purple (`#e1d5e7`), Driving orange (`#ffe6cc`). Reuse them when a new diagram needs package colors.
- Keep the sequence diagrams' styling identical across files (lifelines, return arrows, note color) so they read as a set.
