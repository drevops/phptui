# TUI documentation site

The [phptui.dev](https://phptui.dev) documentation site, built with
[Docusaurus](https://docusaurus.io/).

The documentation content lives in [`content/`](content) as `.mdx` pages, and
[`sidebars.js`](sidebars.js) declares the sidebar - every page is listed there,
in the order it appears, so pages carry no `sidebar_position` frontmatter. A
page missing from the sidebar (or listed twice) fails the test suite.

## Local development

```bash
npm ci --ignore-scripts
npm start
```

This starts a local development server and opens a browser window. Most changes
are reflected live without having to restart the server.

## Build

```bash
npm run build
```

This generates static content into the `build` directory that can be served by
any static hosting service.

The build also writes `build/llms.txt` and `build/llms-full.txt` in the
[llms.txt format](https://llmstxt.org/) for AI agents.
[`docusaurus-plugin-llms`](https://github.com/rachfop/docusaurus-plugin-llms)
writes both files after the build, so `npm start` serves neither.

## Tests

```bash
npm run test
```

Runs the [Jest](https://jestjs.io/) component tests, the
[CSpell](https://cspell.org/) spell check over the content, and a
[Prettier](https://prettier.io/) formatting check. Add project-specific terms to
[`cspell.json`](cspell.json), and reformat with `npm run format`.

The diagrams under [`static/diagrams/`](static/diagrams) are draw.io files
exported to SVG; the [Contributing](content/contributing.mdx) page covers how to
update them.

## Publishing

The site is published to GitHub Pages on release (a pushed tag) by the
[`release-docs.yml`](../.github/workflows/release-docs.yml) workflow. The
released version is imprinted into the site footer through the `RELEASE_VERSION`
environment variable.

## Terminal recordings

The [`AsciinemaPlayer`](src/components/AsciinemaPlayer/AsciinemaPlayer.js)
component embeds interactive [asciinema](https://asciinema.org/) recordings.
Record a session to a cast file under `static/img/`:

```bash
asciinema rec --output-format asciicast-v2 static/img/demo.cast
```

Then embed the player in any `.mdx` page:

```jsx
import AsciinemaPlayer from '@site/src/components/AsciinemaPlayer';

<AsciinemaPlayer src="/img/demo.cast" autoPlay loop controls />
```
