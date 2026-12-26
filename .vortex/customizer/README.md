# Vortex customizer

## Maintenance

```bash
composer install
composer lint
composer test
```

### Releasing

The customizer is packaged as a PHAR (`customizer.phar`). The
`Vortex - Deploy docs` workflow on `main` builds it from the `2.x` branch
and publishes it at https://www.vortextemplate.com/v2/install and
https://main--vortex-docs.netlify.app/v2/install. A pull request into `2.x`
gets a Netlify draft preview that serves its own build at `/v2/install`.

Pushes and tags on `2.x` publish nothing.
