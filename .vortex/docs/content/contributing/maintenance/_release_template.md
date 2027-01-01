## [VERSION] - [SHORT TITLE]

[Very short summary, 1-3 sentences. E.g. "This release updates the base template to Drupal X.Y, improves the installer UX, and expands documentation for local dev."]

---

## 🔍 Highlights

<details>
<summary><b>[#ISSUE] [Short title, about 60 characters].</b> [author] (#PR)</summary>

[1-2 sentences: what the reader can do now, with **the new capability** in bold]

#### How it works

```text
[Optional: ASCII diagram, at most 8 lines and 70 columns]
```

</details>

---

## 💥 Breaking changes

<details>
<summary><b>[#ISSUE] [Short title that names what breaks].</b> [author] (#PR)</summary>

[1-2 sentences: what changed and what it means for the project, with **the thing that broke** in bold]

#### Before and after

```diff
-  [old line]
+  [new line]
```

#### What to do

1. **[The action to take]**, [in 1 sentence].

</details>

[If none] None.

---

## What's new since [PREVIOUS_VERSION]

[Each change appears once: here, in Highlights or in Breaking changes]

### 🌀 Template

#### ✨ New

<details>
<summary><b>[#ISSUE] [Short title].</b> [author] (#PR)</summary>

[1-2 sentences: the new feature and how to turn it on, with **the new thing** in bold]

</details>

#### 🛠 Changed

[Same blocks: improvements, refactors, behavior changes that aren't breaking]

#### 🐞 Fixed

[Same blocks: bug fixes]

#### ⬆️ Updated

<details>
<summary><b>[N] updates</b> by renovate[bot]</summary>

- [Original title] renovate[bot] (#PR)

</details>

---

### 🧰 Tooling

[Link to the `drevops/vortex-tooling` release that ships with this version, then the same sub-sections]
[If none] None.

---

### 🎛 Installer

[Same sub-sections: options, flows, flags, prompts, installer bugs]

---

### 📖 Documentation

[Same sub-sections: pages, guides, rewrites, corrections]

---

## 📋 Release checklist

- [ ] Updated all dependencies outside of the schedule.
- [ ] Updated container images to the latest versions and checked that `@see` links are working.
- [ ] Updated PHP version in `composer.json` for `config.platform`.
- [ ] Updated PHP version in `phpcs.xml` for `testVersion`.
- [ ] Updated PHP version in `phpstan.neon` for `phpVersion`.
- [ ] Checked for a newer Lagoon CLI release, and updated its version and checksums in the tooling before the tooling release.
- [ ] Released `drevops/vortex-tooling` with the `Vortex - Mirror tooling` workflow before the Vortex tag when the tooling changed, and required the release with a tilde constraint in `composer.json` so the requirement stays within that version's minor.
- [ ] Updated minor version of all packages in `composer.json`.
- [ ] Updated minor version of dependencies in theme's `package.json`.
- [ ] Updated `ghcr.io/drevops/ci-runner` in `.github/workflows/vortex-test-common.yml` and the `cimg/php` image digests and Docker Compose and Buildx plugins in `.circleci/config.yml` to the latest versions.
- [ ] Incremented the database cache version in `.circleci/config.yml` and `.github/workflows/build-test-deploy.yml`.
- [ ] Updated documentation.
- [ ] Regenerated the installer snapshots.
- [ ] Re-recorded the demo videos.
- [ ] Ran the evals of the `update-consumer-vortex` skill and looked into every case below 100%.
- [ ] Pushed the Vortex tag and approved the `installer-signing` deployment.

---

**Full Changelog**: https://github.com/drevops/vortex/compare/[PREVIOUS_VERSION]...[NEW_VERSION]

[CONTRIBUTORS]
