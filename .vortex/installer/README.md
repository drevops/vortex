# Vortex installer

## Maintenance

    composer install
    composer lint
    composer test

### Releasing

The installer is packaged as a PHAR and attached to each GitHub release by
the `Vortex - Release` workflow, which runs on a pushed version tag.
https://www.vortextemplate.com/install redirects to the installer of the
latest release. See the
[release guide](https://www.vortextemplate.com/docs/contributing/maintenance/release).
