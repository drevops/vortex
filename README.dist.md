[//]: # (#;< DRUPAL_THEME)

<div align="center">
  <a href="" rel="noopener">
  <img width=200px height=100px
    src="web/themes/custom/your_site_theme/logo.svg"
    alt="YOURSITE Logo"></a>
</div>

[//]: # (#;> DRUPAL_THEME)

<h1 align="center">YOURSITE</h1>

<div align="center">

Drupal 11 implementation of YOURSITE for YOURORG

[//]: # (#;< CI_PROVIDER_CIRCLECI)

[![CircleCI](https://circleci.com/gh/your_org/your_site.svg?style=shield)](https://circleci.com/gh/your_org/your_site)

[//]: # (#;> CI_PROVIDER_CIRCLECI)

[//]: # (#;< CI_PROVIDER_GHA)

[![Build, Test and
Deploy](https://github.com/your_org/your_site/actions/workflows/build-test-deploy.combined.yml/badge.svg)](https://github.com/your_org/your_site/actions/workflows/build-test-deploy.combined.yml)

[//]: # (#;> CI_PROVIDER_GHA)

![Drupal
11](https://img.shields.io/badge/Drupal-11-0678BE?logo=drupal&logoColor=white)

[//]: # (#;< CODE_COVERAGE_PROVIDER_CODECOV)

[![codecov](https://codecov.io/gh/your_org/your_site/graph/badge.svg)](https://codecov.io/gh/your_org/your_site)

[//]: # (#;> CODE_COVERAGE_PROVIDER_CODECOV)

[//]: # (#;< DEPS_UPDATE_PROVIDER)

![Automated
updates](https://img.shields.io/badge/Automated%20updates-RenovateBot-brightgreen.svg)

[//]: # (#;> DEPS_UPDATE_PROVIDER)

[//]: # (DO NOT REMOVE THE BADGE BELOW. IT IS USED BY VORTEX TO TRACK INTEGRATION)

[![Vortex](https://img.shields.io/badge/Vortex-VORTEX_VERSION_URLENCODED-65ACBC.svg)](https://github.com/drevops/vortex/tree/VORTEX_VERSION)

</div>

## Environments

- DEV: https://dev.your-site-domain.example
- STAGE: https://stage.your-site-domain.example
- PROD: https://www.your-site-domain.example

## Local environment setup

- Make sure you have the latest versions of the required software installed:
  [Docker](https://www.docker.com/),
  [Pygmy](https://github.com/pygmystack/pygmy), and
  [Ahoy](https://github.com/ahoy-cli/ahoy).
- Shut down any local web development services, such as Apache, Nginx,
  MySQL, or MAMP.
- Check out the project repository into one of the [supported Docker
  directories](https://docs.docker.com/desktop/settings-and-maintenance/settings/#virtual-file-shares).

[//]: # (#;< HOSTING_ACQUIA)

- Authenticate with Acquia Cloud API
  1. Create your Acquia Cloud API token:<br/>
     Acquia Cloud UI -> Account -> API tokens -> Create Token
  2. Copy `.env.local.example` to `.env.local`.
  3. Populate the `$VORTEX_HOSTING_ACQUIA_KEY` and
     `$VORTEX_HOSTING_ACQUIA_SECRET` environment variables in the
     `.env.local` file with the values generated in step 1.

[//]: # (#;> HOSTING_ACQUIA)

[//]: # (#;< HOSTING_LAGOON)

- Authenticate with Lagoon
  1. Create an SSH key and add it to your account in the [Lagoon
     Dashboard](https://dashboard.amazeeio.cloud/).
  2. Copy `.env.local.example` to `.env.local`.
  3. Update the `$VORTEX_HOSTING_LAGOON_SSH_FILE` environment variable in
     the `.env.local` file with the path to the SSH key.

[//]: # (#;> HOSTING_LAGOON)

- `pygmy up`

[//]: # (#;< !PROVISION_TYPE_PROFILE)

- `./scripts/vortex-tooling.sh`

[//]: # (#;< DB_PULL_ORIGIN)

- `ahoy up`

[//]: # (#;> DB_PULL_ORIGIN)

- `./vendor/bin/vortex pull db`

[//]: # (#;> !PROVISION_TYPE_PROFILE)

- `ahoy fresh`

## Project documentation

- [FAQs](docs/faqs.md)
- [Testing](docs/testing.md)

[//]: # (#;< CI_PROVIDER_ANY)

- [CI](docs/ci.md)

[//]: # (#;> CI_PROVIDER_ANY)

- [Deployment](docs/deployment.md)

---
<!-- markdownlint-disable-next-line MD013 -->
_This repository was created using the [Vortex](https://github.com/drevops/vortex) Drupal project template_
