# Security policy

This policy covers the **Vortex** template, its installer and the
`drevops/vortex-tooling` package. It explains how to report a
vulnerability and how to check that a release came from this repository.

## Supported versions

Security fixes go into the latest minor release of **Vortex** `1.x`. To
receive a fix, update your project to that release with
`ahoy update-vortex`.

Fixes to the tooling ship in a `drevops/vortex-tooling` patch release.
Projects install the tooling version that `composer.lock` holds, so a
project receives a patch after it runs
`composer update drevops/vortex-tooling` and commits the updated lock file.

## Report a vulnerability

Report a vulnerability privately, through
[GitHub private vulnerability reporting][report]. If you can't use it,
email security@drevops.com. Don't open a public issue or pull request for a
vulnerability.

Include these details in the report:

- The **Vortex** or `drevops/vortex-tooling` version
- The affected file, script or setting
- The steps to reproduce the issue, and its impact

The maintainers acknowledge a report within 14 days. The fix ships in a
**Vortex** or `drevops/vortex-tooling` release. A GitHub security advisory
published with that release names the affected and fixed versions.

## How releases are signed

The `Vortex - Release` workflow builds each release from its pushed tag and
attaches 5 files:

- `installer.php`, the installer of that release
- `vortex-template-<version>.tar.gz`, the template of that release
- `SHA256SUMS`, the SHA-256 checksums of the installer and the template
- `SHA256SUMS.asc`, a GPG signature of `SHA256SUMS`
- `vortex-<version>.intoto.jsonl`, the build attestations of the
  installer, the template and `SHA256SUMS`

The `Vortex Release Signing` key signs `SHA256SUMS`. Its public half is on
[keys.openpgp.org](https://keys.openpgp.org/search?q=BE1972E4A3147C3DC47CA41910EA19916EE32196),
with this fingerprint:

```text
BE19 72E4 A314 7C3D C47C  A419 10EA 1991 6EE3 2196
```

The installer checks the template package against the signed `SHA256SUMS`
before it uses the template. Without GnuPG, it checks only the checksum and
shows a warning.

GitHub Actions signs each attestation and ties the file to the commit and
the workflow run that built it. Every file goes on the release before it's
published, and immutable releases then lock the files and the tag.

`drevops/vortex-tooling` releases carry build attestations and no GPG
signature. Each attestation names the `vortex-mirror-tooling.yml` workflow
on `main` of `drevops/vortex`.

## Verify a release

To check a **Vortex** release with GPG, run these commands in an empty
directory, with the version in place of `1.43.0`. They import the key into
a keyring of its own, so `gpgv` trusts that key and no other:

```bash
BASE=https://github.com/drevops/vortex/releases/download/1.43.0
KEY=BE1972E4A3147C3DC47CA41910EA19916EE32196

curl -fsSLO $BASE/installer.php
curl -fsSLO $BASE/vortex-template-1.43.0.tar.gz
curl -fsSLO $BASE/SHA256SUMS
curl -fsSLO $BASE/SHA256SUMS.asc
curl -fsSL -o release-key.asc https://keys.openpgp.org/vks/v1/by-fingerprint/$KEY

gpg --show-keys release-key.asc
gpg --dearmor --output release-key.gpg release-key.asc
gpgv --keyring ./release-key.gpg SHA256SUMS.asc SHA256SUMS
sha256sum -c SHA256SUMS
```

Confirm that `gpg --show-keys` prints the preceding fingerprint and that
`gpgv` reports a good signature. On macOS, run
`shasum -a 256 -c SHA256SUMS` in place of `sha256sum -c SHA256SUMS`. The
last command prints `installer.php: OK` and
`vortex-template-1.43.0.tar.gz: OK`.

To check the attestation of the installer with the
[GitHub CLI](https://cli.github.com):

```bash
gh attestation verify installer.php --repo drevops/vortex
```

To check a `drevops/vortex-tooling` release, with the version in place of
`1.6.0`:

```bash
gh release download 1.6.0 --repo drevops/vortex-tooling --dir tooling-check
gh attestation verify tooling-check/vortex-tooling-1.6.0.tar.gz --bundle tooling-check/vortex-tooling-1.6.0.intoto.jsonl --repo drevops/vortex --signer-workflow drevops/vortex/.github/workflows/vortex-mirror-tooling.yml --source-ref refs/heads/main
```

The [installation guide][verify] explains what each check proves.

[report]: https://github.com/drevops/vortex/security/advisories/new
[verify]: https://www.vortextemplate.com/docs/installation/verify-installer
