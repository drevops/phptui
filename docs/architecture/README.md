# Architecture diagrams

This directory holds the PlantUML sources behind the diagrams on **[phptui.dev/specification](https://phptui.dev/specification#how-it-runs)** and the SVGs rendered from them. The docs site serves this directory as a static directory, so each `.svg` here is reachable at the site root.

| Source                  | Renders                                              | Shows                                                     |
| ----------------------- | ---------------------------------------------------- | --------------------------------------------------------- |
| `architecture.puml`     | `architecture.svg`, `architecture-dark.svg`          | The `src/` packages around the block tree, and their edges |
| `dataflow-collect.puml` | `dataflow-collect.svg`, `dataflow-collect-dark.svg`  | Headless collection, with no screen anywhere               |
| `dataflow-tui.puml`     | `dataflow-tui.svg`, `dataflow-tui-dark.svg`          | An interactive session, keys inward and drawing outward    |

The [How it runs](https://phptui.dev/specification#how-it-runs) part of [`docs/content/specification.mdx`](../content/specification.mdx) embeds the diagrams. It walks through what you assemble to build a form and what happens when the form runs. The walkthrough is derived from `src/`, so when the prose and the code disagree, the code wins.

## Regenerating

Each `.puml` renders to a light `.svg`, and the dark `-dark.svg` is derived from that light render. After you edit a source:

1. Render the light SVGs:

    ```bash
    plantuml -tsvg docs/architecture/*.puml
    ```

2. Derive the dark SVGs from them:

    ```bash
    node docs/util/derive-dark-diagram.js docs/architecture/*.svg
    ```

The [`render-phptui-diagrams`](../../.claude/skills/render-phptui-diagrams/SKILL.md) skill covers rendering, adding a new data-flow diagram and keeping the walkthrough current. After a structural change, update the walkthrough and re-render the diagrams in the same change, so the prose and the diagrams agree.
