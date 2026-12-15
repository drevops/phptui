// @ts-check
// `@type` JSDoc annotations allow editor autocompletion and type checking
// (when paired with `@ts-check`).
// There are various equivalent ways to declare your Docusaurus config.
// @see https://docusaurus.io/docs/api/docusaurus-config

import {themes as prismThemes} from 'prism-react-renderer';

// The packaged One themes flatten variables, operators and functions into one
// blue; upstream One Dark/Light gives variables their own red, which keeps
// '$var->method()' chains readable. A later styles entry wins, so appending
// the variable override restores the upstream distinction.
const oneDark = {...prismThemes.oneDark, styles: [...prismThemes.oneDark.styles, {types: ['variable'], style: {color: 'hsl(355, 65%, 65%)'}}]};
const oneLight = {...prismThemes.oneLight, styles: [...prismThemes.oneLight.styles, {types: ['variable'], style: {color: 'hsl(5, 74%, 59%)'}}]};

/** @type {import('@docusaurus/types').Config} */
const config = {
  // The official slogan: it suffixes every page's <title> and stands alone as
  // the homepage title; the navbar carries the logo instead of a text brand.
  title: 'PHPTUI - Terminal user interfaces for PHP',
  tagline: 'Terminal user interfaces for PHP',
  favicon: 'img/favicon.ico',

  // The favicon setting emits one <link>. The PNG and Apple variants sit under
  // /img/ rather than the site root a browser probes, so each needs declaring.
  headTags: [
    {tagName: 'link', attributes: {rel: 'icon', type: 'image/png', sizes: '32x32', href: '/img/favicon-32x32.png'}},
    {tagName: 'link', attributes: {rel: 'icon', type: 'image/png', sizes: '16x16', href: '/img/favicon-16x16.png'}},
    {tagName: 'link', attributes: {rel: 'apple-touch-icon', sizes: '180x180', href: '/img/apple-touch-icon.png'}},
  ],

  // Set the production url of your site here.
  url: 'https://phptui.dev',
  // Set the /<baseUrl>/ pathname under which your site is served.
  // For GitHub pages deployment, it is often '/<projectName>/'.
  baseUrl: '/',

  // GitHub pages deployment config.
  organizationName: 'drevops',
  projectName: 'phptui',

  onBrokenLinks: 'throw',

  // Serve the generated widget SVGs (docs/assets) and the architecture diagrams
  // (docs/architecture) as static files alongside docs/static, so the pages can
  // reference them in place - without relocating the asset-generation pipeline
  // or the diagram sources maintained by the render-phptui-diagrams skill.
  staticDirectories: ['static', 'assets', 'architecture'],

  // Even if you don't use internationalization, you can use this field to set
  // useful metadata like html lang. For example, if your site is Chinese, you
  // may want to replace "en" with "zh-Hans".
  i18n: {
    defaultLocale: 'en',
    locales: ['en'],
  },

  presets: [
    [
      'classic',
      /** @type {import('@docusaurus/preset-classic').Options} */
      ({
        docs: {
          routeBasePath: '/',
          sidebarPath: './sidebars.js',
          path: 'content',
          editUrl: 'https://github.com/drevops/phptui/tree/main/docs/',
        },
        blog: false,
        theme: {
          customCss: './src/css/custom.css',
        },
        gtag: {
          trackingID: 'G-9LM6X8F3XL',
          anonymizeIP: true,
        },
      }),
    ],
  ],

  markdown: {
    mermaid: true,
    hooks: {
      onBrokenMarkdownLinks: 'warn',
    },
  },

  plugins: [
    [
      '@docusaurus/plugin-client-redirects',
      {
        // Pages that were absorbed into larger ones, or that moved, keep their
        // old URLs working.
        redirects: [
          {from: '/discovery', to: '/field-behaviour'},
          {from: '/self-describing-answers', to: '/headless-collection'},
          {from: '/fields/anatomy', to: '/themes'},
          {from: '/anatomy', to: '/themes'},
          {from: '/architecture', to: '/specification'},
        ],
      },
    ],
    [
      'docusaurus-plugin-llms',
      {
        // Matches the 'path' and 'routeBasePath' of the docs preset above, so
        // the links in 'llms.txt' resolve.
        docsDir: [{path: 'content', routeBasePath: '/'}],
        excludeImports: true,
        removeDuplicateHeadings: true,
      },
    ],
  ],

  themes: [
    [
      '@easyops-cn/docusaurus-search-local',
      /** @type {import("@easyops-cn/docusaurus-search-local").PluginOptions} */
      ({
        // @see https://github.com/easyops-cn/docusaurus-search-local#theme-options
        searchBarPosition: 'left',
        docsDir: 'content',
        docsRouteBasePath: '/',
        indexBlog: false,
        hashed: true,
        highlightSearchTermsOnTargetPage: true,
        explicitSearchResultPath: true,
      }),
    ],
    '@docusaurus/theme-mermaid',
  ],

  themeConfig:
  /** @type {import('@docusaurus/preset-classic').ThemeConfig} */
    ({
      // The social card lives in docs/assets (a static directory), generated
      // by docs/util/render-social-card.php as part of the asset pipeline.
      image: 'social-card.png',
      metadata: [
        {name: 'keywords', content: 'php, phptui, tui, terminal user interface, terminal forms, cli, console, prompts, interactive forms'},
      ],
      navbar: {
        title: '',
        logo: {
          alt: 'PHPTUI Logo',
          src: 'img/logo.svg',
        },
        items: [
          {
            to: '/introduction',
            label: 'Docs',
            position: 'left',
          },
          {
            label: 'Download',
            href: 'https://github.com/drevops/phptui/releases/latest',
            position: 'right',
            title: 'Download the latest version',
          },
          {
            href: 'https://github.com/drevops/phptui',
            label: 'GitHub',
            position: 'right',
            title: 'View source on GitHub',
          },
          {
            type: 'search',
            position: 'right',
          },
        ],
      },
      footer: {
        style: 'dark',
        links: [
          {
            label: 'GitHub',
            href: 'https://github.com/drevops/phptui',
          },
        ],
        copyright: `Version: ${process.env.RELEASE_VERSION || 'development'} <br/> Copyright ©${new Date().getFullYear()} DrevOps. Built with Docusaurus.`,
      },
      prism: {
        // One Dark sits on the same '#282c34' background as the dark
        // terminal recordings, so dark code blocks and recordings match;
        // One Light is its hue-matched twin for light mode.
        theme: oneLight,
        darkTheme: oneDark,
        additionalLanguages: ['php', 'bash'],
      },
      colorMode: {
        defaultMode: 'light',
        disableSwitch: false,
        respectPrefersColorScheme: true,
      },
    }),
};

export default config;
