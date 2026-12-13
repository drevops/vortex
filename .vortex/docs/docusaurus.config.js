// @ts-check
// `@type` JSDoc annotations allow editor autocompletion and type checking
// (when paired with `@ts-check`).
// There are various equivalent ways to declare your Docusaurus config.
// @see https://docusaurus.io/docs/api/docusaurus-config

import {themes as prismThemes} from 'prism-react-renderer';
import remarkReadingTime from 'remark-reading-time';
import remarkReadingTimeMdx from 'remark-reading-time/mdx';

import {docsVersions, llmsVersions, versionNavbarItems, versionRedirects} from './versions.js';

/** @type {import('@docusaurus/types').Config} */
const config = {
  title: 'Vortex - Drupal project template',
  tagline: 'Vortex documentation',
  favicon: 'img/favicon.ico',

  stylesheets: [
    {
      href: 'https://fonts.googleapis.com',
      rel: 'preconnect',
    },
    {
      href: 'https://fonts.gstatic.com',
      rel: 'preconnect',
      crossorigin: 'anonymous',
    },
    {
      href: 'https://fonts.googleapis.com/css2?family=Sora:wght@600;700;800&family=Plus+Jakarta+Sans:wght@400;500;600;700&family=JetBrains+Mono:wght@500;600&display=swap',
      rel: 'stylesheet',
    },
  ],

  // Set the production url of your site here
  url: 'https://www.vortextemplate.com/',
  // Set the /<baseUrl>/ pathname under which your site is served
  // For GitHub pages deployment, it is often '/<projectName>/'
  baseUrl: '/',

  // GitHub pages deployment config.
  organizationName: 'DrevOps',
  projectName: 'Vortex',

  onBrokenLinks: 'throw',
  onBrokenAnchors: 'warn',

  clientModules: ['./src/clientModules/legacyAnchors.js'],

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
          routeBasePath: '/docs',
          sidebarPath: './sidebars.js',
          path: 'content',
          // Please change this to your repo.
          // Remove this to remove the "edit this page" links.
          editUrl: 'https://github.com/drevops/vortex/tree/main/.vortex/docs/',
          // The MDX plugin exports the estimate as 'readingTime' on each doc,
          // so it must run after the plugin that computes it.
          remarkPlugins: [remarkReadingTime, remarkReadingTimeMdx],
          ...docsVersions,
        },
        blog: false,
        theme: {
          customCss: './src/css/custom.css',
        },
        gtag: {
          trackingID: 'G-9T1JR2V5RL',
          anonymizeIP: true,
        },
      }),
    ],
  ],

  markdown: {
    mermaid: true,
    hooks: {
      onBrokenMarkdownLinks: 'throw',
    },
  },

  themes: [
    [
      '@easyops-cn/docusaurus-search-local',
      /** @type {import("@easyops-cn/docusaurus-search-local").PluginOptions} */
      ({
        // @see https://github.com/easyops-cn/docusaurus-search-local#theme-options
        searchBarPosition: 'left',
        docsDir: 'content',
        docsRouteBasePath: '/docs',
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
      image: 'img/diagram-dark.png',
      navbar: {
        title: 'Vortex',
        logo: {
          alt: 'Vortex Logo',
          src: 'img/logo-vortex-dark.svg',
          srcDark: 'img/logo-vortex-light.svg',
        },
        items: [
          {
            label: 'Introduction',
            href: '/docs',
          },
          {
            label: 'Features',
            href: '/docs/features',
          },
          {
            label: 'Installation',
            href: '/docs/installation',
          },
          {
            label: 'Docs',
            href: '/docs/development',
          },
          {
            label: 'Support',
            href: '/docs/support',
          },
          {
            href: 'https://github.com/drevops/vortex',
            label: 'GitHub',
            position: 'right',
            title: 'View source on GitHub',
          },
          {
            href: 'https://drupal.slack.com/archives/CRE86HQTW',
            label: 'Slack',
            position: 'right',
            title: 'Join us on Slack',
          },
          ...versionNavbarItems,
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
            title: 'Product',
            items: [
              {
                label: 'Features',
                href: '/docs/features',
              },
              {
                label: 'FAQs',
                href: '/docs/faqs',
              },
            ],
          },
          {
            title: 'Resources',
            items: [
              {
                label: 'Documentation',
                href: '/docs',
              },
              {
                label: 'Support',
                href: '/docs/support',
              },
            ],
          },
          {
            title: 'Community',
            items: [
              {
                label: 'GitHub',
                href: 'https://github.com/drevops/vortex',
              },
              {
                label: 'Slack',
                href: 'https://drupal.slack.com/archives/CRE86HQTW',
              },
            ],
          },
        ],
        copyright: `Vortex version: ${process.env.RELEASE_VERSION || 'development'} <br/>Drupal is a <a class="copyright_link" href="https://www.drupal.org/about/trademark">registered trademark</a> of <a class="copyright_link" href="https://dri.es/">Dries Buytaert</a>.<br/>Copyright ©${new Date().getFullYear()} <a class="copyright_link" href="https://www.drevops.com/">DrevOps&reg;</a>. Built with <a class="copyright_link" href="https://docusaurus.io/">Docusaurus</a>.`,
      },
      prism: {
        theme: {
          ...prismThemes.github,
          plain: { ...prismThemes.github.plain, backgroundColor: '#f3f7fc' },
        },
        darkTheme: {
          ...prismThemes.dracula,
          plain: { ...prismThemes.dracula.plain, backgroundColor: '#111a2b' },
        },
        additionalLanguages: ['bash', 'json', 'php'],
      },
      colorMode: {
        defaultMode: 'light',
        disableSwitch: false,
        respectPrefersColorScheme: true,
      },
      docs: {
        sidebar: {
          autoCollapseCategories: true,
        },
      },
    }),

  plugins: [
    [
      'docusaurus-plugin-llms',
      {
        // Matches the 'path' and 'routeBasePath' of the docs preset above, so
        // the links in 'llms.txt' resolve.
        docsDir: [{path: 'content', routeBasePath: 'docs'}],
        description: 'Vortex is a Drupal project template for building and deploying Drupal sites. It ships a containerized local environment, testing and code quality tools, CI pipelines and integrations for the Acquia and Lagoon hosting platforms.',
        excludeImports: true,
        removeDuplicateHeadings: true,
        ...llmsVersions,
      },
    ],
    [
      '@docusaurus/plugin-client-redirects',
      {
        redirects: [
          ...versionRedirects,
          {
            from: ['/quickstart'],
            to: '/docs',
          },
          {
            from: ['/ci'],
            to: '/docs/continuous-integration',
          },
          {
            from: ['/drupal'],
            to: '/docs/development',
          },
          {
            from: ['/hosting'],
            to: '/docs/hosting',
          },
          {
            from: ['/tools'],
            to: '/docs/development',
          },
          {
            from: ['/workflows'],
            to: '/docs/development',
          },
          {
            from: ['/getting-started'],
            to: '/docs',
          },
          {
            from: ['/contributing'],
            to: '/docs/contributing',
          },
          {
            from: '/docs/drupal/test-mode',
            to: '/docs/development/modules/testmode',
          },
          {
            from: '/docs/contributing/maintenance/scripts',
            to: '/docs/contributing/maintenance/template',
          },
          {
            from: '/docs/contributing/maintenance/tests',
            to: '/docs/contributing/maintenance/template',
          },
          {
            from: ['/docs/getting-started'],
            to: '/docs',
          },
          {
            from: ['/docs/getting-started/architecture'],
            to: '/docs/architecture',
          },
          {
            from: ['/docs/getting-started/features'],
            to: '/docs/features',
          },
          {
            from: ['/docs/getting-started/installation'],
            to: '/docs/installation',
          },
          {
            from: ['/docs/getting-started/faqs'],
            to: '/docs/faqs',
          },
          {
            from: '/support',
            to: '/docs/support',
          },
          {
            from: '/features',
            to: '/docs/features',
          },
          {
            from: '/docs/workflows/testing',
            to: '/docs/development',
          },
          {
            from: '/docs/workflows/testing/phpunit',
            to: '/docs/development/testing/phpunit',
          },
          {
            from: '/docs/workflows/testing/behat',
            to: '/docs/development/testing/behat',
          },
          {
            from: '/docs/workflows/development',
            to: '/docs/development',
          },
          {
            from: '/docs/workflows/development/phpunit',
            to: '/docs/development/testing/phpunit',
          },
          {
            from: '/docs/workflows/development/behat',
            to: '/docs/development/testing/behat',
          },
          {
            from: '/docs/workflows/development/database',
            to: '/docs/development/provision',
          },
          {
            from: '/docs/workflows/development/debugging',
            to: '/docs/development/environment/debugging',
          },
          {
            from: '/docs/workflows/development/composer',
            to: '/docs/development/composer',
          },
          {
            from: '/docs/workflows/development/faqs',
            to: '/docs/development/faqs',
          },
          {
            from: '/docs/workflows/deployment',
            to: '/docs/deployment',
          },
          {
            from: '/docs/workflows/notifications',
            to: '/docs/deployment/notifications',
          },
          {
            from: '/docs/workflows/notifications/email',
            to: '/docs/deployment/notifications/email',
          },
          {
            from: '/docs/workflows/notifications/github',
            to: '/docs/deployment/notifications/github',
          },
          {
            from: '/docs/workflows/notifications/jira',
            to: '/docs/deployment/notifications/jira',
          },
          {
            from: '/docs/workflows/notifications/newrelic',
            to: '/docs/deployment/notifications/newrelic',
          },
          {
            from: '/docs/workflows/notifications/slack',
            to: '/docs/deployment/notifications/slack',
          },
          {
            from: '/docs/workflows/notifications/webhook',
            to: '/docs/deployment/notifications/webhook',
          },
          {
            from: '/docs/workflows/releasing',
            to: '/docs/releasing',
          },
          {
            from: '/docs/workflows/releasing/gitflow',
            to: '/docs/releasing/gitflow',
          },
          {
            from: '/docs/workflows/releasing/versioning',
            to: '/docs/releasing/versioning',
          },
          {
            from: '/docs/workflows',
            to: '/docs/architecture',
          },
          {
            from: '/docs/workflows/variables',
            to: '/docs/development/variables',
          },
          {
            from: '/docs/variables',
            to: '/docs/development/variables',
          },
          {
            from: '/docs/workflows/updating-vortex',
            to: '/docs/updating-vortex',
          },
          {
            from: '/docs/drupal/composer',
            to: '/docs/development/composer',
          },
          {
            from: '/docs/tools',
            to: '/docs/development',
          },
          {
            from: '/docs/tools/ahoy',
            to: '/docs/development/environment/ahoy',
          },
          {
            from: '/docs/tools/behat',
            to: '/docs/development/testing/behat',
          },
          {
            from: '/docs/tools/dclint',
            to: '/docs/development/code-quality/dclint',
          },
          {
            from: '/docs/tools/diffy',
            to: '/docs/development/visual-regression#diffy',
          },
          {
            from: '/docs/tools/docker',
            to: '/docs/development/environment/docker',
          },
          {
            from: '/docs/tools/doctor',
            to: '/docs/development/environment/doctor',
          },
          {
            from: '/docs/tools/drush',
            to: '/docs/development/environment/drush',
          },
          {
            from: '/docs/tools/eslint',
            to: '/docs/development/code-quality/eslint',
          },
          {
            from: '/docs/tools/gherkin-lint',
            to: '/docs/development/code-quality/gherkin-lint',
          },
          {
            from: '/docs/tools/git-artifact',
            to: '/docs/deployment/artifact',
          },
          {
            from: '/docs/tools/gitleaks',
            to: '/docs/development/security/secret-scanning',
          },
          {
            from: '/docs/tools/hadolint',
            to: '/docs/development/code-quality/hadolint',
          },
          {
            from: '/docs/tools/jest',
            to: '/docs/development/testing/jest',
          },
          {
            from: '/docs/tools/phpcs',
            to: '/docs/development/code-quality/phpcs',
          },
          {
            from: '/docs/tools/phpstan',
            to: '/docs/development/code-quality/phpstan',
          },
          {
            from: '/docs/tools/phpunit',
            to: '/docs/development/testing/phpunit',
          },
          {
            from: '/docs/tools/pygmy',
            to: '/docs/development/environment/pygmy',
          },
          {
            from: '/docs/tools/rector',
            to: '/docs/development/code-quality/rector',
          },
          {
            from: '/docs/tools/renovate',
            to: '/docs/development/dependency-updates',
          },
          {
            from: '/docs/tools/twig-cs-fixer',
            to: '/docs/development/code-quality/twig-cs-fixer',
          },
          {
            from: '/docs/drupal',
            to: '/docs/development',
          },
          {
            from: '/docs/drupal/composer-json',
            to: '/docs/development/composer',
          },
          {
            from: '/docs/drupal/settings',
            to: '/docs/development/settings',
          },
          {
            from: '/docs/drupal/provision',
            to: '/docs/development/provision',
          },
          {
            from: '/docs/drupal/update-hooks',
            to: '/docs/development/provision',
          },
          {
            from: '/docs/drupal/migrations',
            to: '/docs/development/migrations',
          },
          {
            from: '/docs/drupal/module-scaffold',
            to: '/docs/development/modules/module-scaffold',
          },
          {
            from: '/docs/drupal/theme-scaffold',
            to: '/docs/development/themes',
          },
          {
            from: '/docs/drupal/modules',
            to: '/docs/development/modules',
          },
          {
            from: '/docs/drupal/drupal-helpers',
            to: '/docs/development/modules/drupal-helpers',
          },
          {
            from: '/docs/drupal/generated-content',
            to: '/docs/development/modules/generated-content',
          },
          {
            from: '/docs/drupal/testmode',
            to: '/docs/development/modules/testmode',
          },
          {
            from: '/docs/development/database',
            to: '/docs/development/provision',
          },
          {
            from: '/docs/development/debugging',
            to: '/docs/development/environment/debugging',
          },
          {
            from: '/docs/development/phpunit',
            to: '/docs/development/testing/phpunit',
          },
          {
            from: '/docs/development/behat',
            to: '/docs/development/testing/behat',
          },
          {
            from: '/docs/development/jest',
            to: '/docs/development/testing/jest',
          },
          {
            from: '/docs/continuous-integration/parallelism',
            to: '/docs/continuous-integration',
          },
        ],
      },
    ],
  ],
};

export default config;
