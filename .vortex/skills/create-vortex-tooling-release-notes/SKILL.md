---
name: create-vortex-tooling-release-notes
description: Use when preparing release notes for the 'drevops/vortex-tooling' Composer package, published as a read-only mirror of '.vortex/tooling/' from the Vortex monorepo. Builds a tooling-only changelog from the previous release tag (or a commit) up to the release being prepared, enriches each entry from its monorepo pull request and issue, and writes consumer-facing notes. The notes are written before the release and passed as the 'notes' input of the 'Vortex - Mirror tooling' workflow, so the skill ends by printing the 'gh workflow run' command. It also replaces the default notes of a published release, which end with a 'release-tooling:default-notes' marker. Releases rarely align with Vortex releases, so the range is driven by tooling tags, not by a Vortex tag. Triggers on phrases like 'tooling release notes', 'vortex-tooling release notes', 'release notes for vortex-tooling', 'release the tooling'.
user-invocable: true
---

# Create Vortex Tooling Release Notes

Generate consumer-facing release notes for the `drevops/vortex-tooling`
Composer package.

`drevops/vortex-tooling` is a **read-only mirror** of the `.vortex/tooling/`
directory in the `drevops/vortex` monorepo. The `vortex-mirror-tooling.yml`
workflow copies that directory to the mirror on every push to `main`, so
the mirror's history is mostly noise: it holds 1 commit per push, empty when
the push didn't touch the tooling, and none for a push that a newer one
overtook. A manual run of the same workflow creates every tooling release,
and releases rarely align with Vortex releases, so "what changed since the
last tooling release" can't be read off a Vortex tag. This skill rebuilds
that set from the monorepo history and turns it into release notes.

## When to use

- A new `drevops/vortex-tooling` release is about to be created and needs
  notes and a version. This is the usual case: the notes go into the
  `notes` input of the workflow run.
- A published release still holds the default notes that the workflow
  writes when its `notes` input is empty, or has no notes at all.
- You want to see what tooling changes have accumulated since the last
  release, and which version they call for.

Run it from a `drevops/vortex` clone with `git` and an authenticated GitHub
CLI (`gh`). It produces notes and a command only: it doesn't start the
workflow, tag, publish or otherwise change the `drevops/vortex-tooling`
repository. The release is the maintainer's call.

## How the reconciliation works

Every commit published to `drevops/vortex-tooling` records its origin in
the commit body as `Source: drevops/vortex@<SHA>`. Each release tag
therefore points back to an exact monorepo commit. That is the anchor:
resolve the previous release and the release being prepared to their
source SHAs, then list the monorepo commits between them that changed
shipped tooling files.

Only part of `.vortex/tooling/` ships to consumers. `tests/`, `playground/`,
and the dotfiles are `export-ignore`d from the Composer archive; `src/`,
`composer.json`, `README.md`, and `LICENSE` are what consumers receive.
Filtering the log to the shipped paths removes both the empty mirror
commits and every unrelated monorepo commit in 1 step.

## Inputs

The range runs from a **lower bound**, the previous release, to an
**upper bound**, the release being prepared. The user can name either bound
as a tooling release tag or a monorepo commit SHA.

| Bound | Default |
|-------|---------|
| Lower (`FROM`) | The highest published release below the upper bound. |
| Upper (`TO`) | `origin/main`, for a release not created yet. |

3 common shapes:

- **The next release, not created yet** (the usual case): give nothing, or
  only the lower bound. The range is "previous release to `origin/main`",
  and you choose the new version in Step 4.
- **A release published with default notes**: give the release's version.
  The workflow ends its default notes with a
  `<!-- release-tooling:default-notes -->` marker. Treat a body with that
  marker, an empty body or a body that holds nothing but a
  `**Full Changelog**` line as notes to replace.
- **Notes for an older release**: give both bounds as tags, for example
  `1.4.0` and `1.5.0`. The new version is the upper tag.

## Process

### Step 1: Resolve the range bounds to monorepo source SHAs

List the mirror's releases, newest first:

```bash
gh release list -R drevops/vortex-tooling --json tagName,isDraft,isPrerelease,publishedAt
```

**Upper bound.** Use the bound the user named. A version that isn't on the
mirror yet is a release not created yet, and so is no bound at all. Without
a named bound, also view the newest release:

```bash
gh release view <TAG> -R drevops/vortex-tooling --json tagName,body,url
```

When its body holds the `<!-- release-tooling:default-notes -->` marker, is
empty or holds only a `**Full Changelog**` line, tell the user that the
newest release still needs its notes, and ask whether to write those
instead of the next release's.

**Lower bound.** Use the bound the user named. Otherwise take the highest
published release below the upper bound from the list. Drafts don't count,
since a draft has no tag until it's published.

Resolve each bound to a monorepo commit SHA:

- **A published release**: its tag exists on the mirror. Read the source
  SHA from the mirror commit body:

  ```bash
  gh api repos/drevops/vortex-tooling/commits/<TAG> --jq '.commit.message'
  ```

  Parse the `Source: drevops/vortex@<SHA>` line from the output; that
  `<SHA>` is the bound.
- **A release not created yet**: the workflow releases the `main` commit it
  runs on, so the upper bound is `origin/main`. Fetch it first:

  ```bash
  git fetch origin
  ```

- **A commit SHA**: use it directly.

Don't use the local `HEAD` as the upper bound. The release is cut from
`main`, and the local checkout may be a feature branch or behind
`origin/main`.

Confirm each resolved SHA is a commit in the local clone, which makes this
command print `commit`:

```bash
git cat-file -t <SHA>
```

If `git cat-file` fails, the local clone is behind; run `git fetch origin`
and retry, and stop with a clear message if it still can't be found.

Then confirm the range runs forward:

```bash
git merge-base --is-ancestor <FROM_SHA> <TO_SHA>
```

A non-zero exit means the lower bound isn't an ancestor of the upper bound,
so the bounds are reversed or on different branches. Stop and tell the
user, rather than reporting the empty range as "no changes" in Step 2.

Tell the user the resolved range before going on, for example "Preparing
the next release since `1.5.1`", so a wrong guess is caught early.

### Step 2: Build the tooling-only changelog

List the monorepo commits between `FROM_SHA` and `TO_SHA` that changed a
shipped tooling file, newest first:

```bash
git log <FROM_SHA>..<TO_SHA> --no-merges --pretty=format:'%H%x09%s' -- .vortex/tooling/ ':(exclude).vortex/tooling/tests' ':(exclude).vortex/tooling/playground' ':(exclude).vortex/tooling/.gitattributes' ':(exclude).vortex/tooling/.gitignore'
```

The path filter is the heart of the skill: it keeps only commits that
touched files consumers actually receive, discarding the empty mirror
commits and every non-tooling monorepo commit.

If the command returns nothing, there is nothing to release. Tell the user
"No tooling changes shipped since `<lower-bound>`; no release needed" and
stop. Do not write an empty notes file.

Each output line is a commit: a full SHA, a tab, then the subject. The
subject already carries the entry shape these notes use - an optional
`[#ISSUE]` prefix and a trailing `(#PR)` reference, for example:

```
f8e1361b…	[#2643] Hardened the host-side database-download tooling scripts. (#2648)
```

### Step 3: Enrich each entry from its pull request

Read
`.vortex/skills/prepare-vortex-release/references/release-notes-entries.md`
and follow its "Research" section. **The pull requests and issues live in
`drevops/vortex`, never in `drevops/vortex-tooling`** (the mirror has none):

1. **Fetch the pull request** named by the trailing `(#NNN)`, for every
   entry that a dependency bot didn't author:

   ```bash
   gh pr view 2648 --repo drevops/vortex --json title,body,labels,author
   ```

   Use `author.login` for the author in the summary line.
2. **Fetch the linked issue** named by a `[#NNN]` prefix when the pull
   request leaves the reader's problem unclear:

   ```bash
   gh issue view 2643 --repo drevops/vortex --json title,body
   ```

3. **Read the diff** when the descriptions are uninformative, and to check a
   removal, a rename or a changed default. The diff is in the monorepo, so
   read it locally:

   ```bash
   git show <SHA> -- .vortex/tooling/src
   ```

   New or renamed `VORTEX_*` environment variables, changed defaults, and
   added or removed scripts are the signals that matter most.

A pull request often changes the template as well as the tooling. Describe
only the part that ships in the package.

### Step 4: Determine the version

`PREVIOUS_VERSION` is the lower-bound tag. When the lower bound is a bare
commit, it's that commit's short SHA instead, so the heading names the range
the notes actually cover.

- **The release exists**: `NEW_VERSION` is its tag. Check it against the
  rules below and warn the user before writing if it looks wrong. Don't
  change the release.
- **The release isn't created yet**: suggest `NEW_VERSION` by bumping the
  highest published release according to the nature of the changes, then
  **confirm it with the user** before writing.

The workflow accepts a version with no `v` that's higher than every
published release. A pre-release takes an `-alpha`, `-beta` or `-rc` suffix
with an optional number, such as `1.6.0-rc.1`; the workflow stops on any
other suffix.

- **Major** (e.g. `2.0.0`): a shipped script was removed or renamed; an
  environment variable consumers set was removed or renamed; a default
  behaviour changed in a way that breaks existing usage; the PHP requirement
  in `composer.json` was raised in a breaking way.
- **Minor** (e.g. `1.6.0`): a new script or a new opt-in capability, flag,
  or environment variable was added; new behaviour that existing projects
  are unaffected by.
- **Patch** (e.g. `1.5.2`): a bug fix, a hardening or robustness change, an
  internal refactor with no contract change, or documentation fixes.

Consumer projects require `~X.Y.Z` in their `composer.json`, so they install
a new patch release on their next fresh install, without a Vortex update. A
minor or major release reaches them only when Vortex raises that
constraint. Remind the user to raise the constraint in root `composer.json`
of `drevops/vortex` for a minor or major release, as the "Raise the
constraint" section of
`.vortex/docs/content/contributing/maintenance/tooling.mdx` describes.

### Step 5: Write the notes and print the command

Write the file to `.artifacts/release-notes-tooling-<NEW_VERSION>.md` (for
example `release-notes-tooling-1.6.0.md`) using the structure and rules
below. Give the user the file path, the list of breaking changes and every
title you rewrote. Don't print the whole file.

**The release isn't created yet.** Print the command that starts the
release with the notes as the `notes` input. Fill in `NEW_VERSION`, and put
the resolved upper-bound SHA in place of `UPPER_SHA`:

```bash
gh workflow run vortex-mirror-tooling.yml --repo drevops/vortex --ref main -f version=NEW_VERSION -f sha=UPPER_SHA -F notes=@.artifacts/release-notes-tooling-NEW_VERSION.md
```

The workflow stops when `main` has moved past `UPPER_SHA`, because the
notes would miss the newer changes. Write the notes again from the new
`origin/main` in that case.

Tell the maintainer to run it from the repository root, then to open the
run, check the summary of `Build and attest archive` and approve the
`tooling-release` deployment. Don't run the command yourself.

**The release exists.** Give the release's URL from Step 1, and tell the
maintainer to click **Edit** on it, replace the notes with the file's
contents and click **Update release**. A published release keeps its notes
editable.

## Output structure

````markdown
## What's new since PREVIOUS_VERSION

### Breaking changes

<details>
<summary><b>[<a href="https://github.com/drevops/vortex/issues/NNN">#NNN</a>] Short title.</b> author (<a href="https://github.com/drevops/vortex/pull/NNN">#NNN</a>)</summary>

Lead: what changed and what it means for the project, with **the thing that broke** in bold.

#### Before and after

```diff
-  old line
+  new line
```

#### What to do

1. **The action to take**, in 1 sentence.

</details>

### Highlights

<details>
<summary><b>[<a href="https://github.com/drevops/vortex/issues/NNN">#NNN</a>] Short title.</b> author (<a href="https://github.com/drevops/vortex/pull/NNN">#NNN</a>)</summary>

Lead: what the reader can do now, with **the new capability** in bold.

#### How it works

```text
plain ASCII diagram, at most 8 lines and 70 columns
```

</details>

### Other changes

<details>
<summary><b>Short title.</b> author (<a href="https://github.com/drevops/vortex/pull/NNN">#NNN</a>)</summary>

Lead: what changed, with **the changed thing** in bold.

</details>

### Dependency updates

<details>
<summary><b>1 update</b> by renovate[bot]</summary>

- Update dependency X to Y renovate[bot] (https://github.com/drevops/vortex/pull/NNN)

</details>

**Full Changelog**: https://github.com/drevops/vortex-tooling/compare/PREVIOUS_VERSION...NEW_VERSION
````

A range that starts at a bare commit ends without the `**Full Changelog**`
line: its `PREVIOUS_VERSION` is a `drevops/vortex` SHA, which isn't a ref on
the mirror.

## Formatting rules

`.vortex/skills/prepare-vortex-release/references/release-notes-entries.md`
sets the format of every entry: the block, the title, the lead, the visuals
and the steps. The rules below add what's specific to the tooling.

### Sections

Keep the entries of each section in the order of Step 2, newest first.

- **Breaking changes**: omit the heading when no entry is breaking. The
  tooling's public surface is the **script contract**: script names under
  `src/`, the environment variables they read, their arguments, their
  observable side effects, and the `composer.json` platform requirement.
- **Highlights**: pick the 5-7 most consumer-relevant entries that aren't
  breaking. Favor new scripts and new capabilities over internal hardening,
  refactors and doc fixes. Omit the heading when the release is too small to
  have meaningful highlights.
- **Other changes**: every remaining entry that a person authored.
- **Dependency updates**: every entry from a dependency bot, in 1 block.
  Omit the heading when there are none. These are rare here, since the
  package only requires PHP.

### References

The notes are published to the `drevops/vortex-tooling` mirror, where a bare
`#NNN` links to that repository's own numbering or to nothing. **Link every
issue and pull request to `drevops/vortex`**:

- In a `<summary>`, write an HTML link, because GitHub doesn't parse
  Markdown there. The leading `[#NNN]` of the subject becomes
  `[<a href="https://github.com/drevops/vortex/issues/NNN">#NNN</a>]`, and
  the trailing `(#NNN)` becomes
  `(<a href="https://github.com/drevops/vortex/pull/NNN">#NNN</a>)`.
- Everywhere else, write the full URL or a Markdown link.
- A `[#NNN]` prefix can name a pull request instead of an issue. Link it to
  `/pull/NNN` in that case.
- Leave out the issue when the subject has no `[#NNN]` prefix, and the pull
  request when a direct push has no `(#NNN)`.

### Size

The notes are passed as an input of a manual workflow run, and GitHub
accepts at most 65,535 characters for all inputs together. Keep the file
under 60,000 characters, which this command counts:

```bash
wc -m .artifacts/release-notes-tooling-<NEW_VERSION>.md
```

When the file is longer, drop visuals from the highlights and then shorten
the leads under Other changes. Keep every entry and every `What to do`.

### Footer

The `**Full Changelog**` line points at the **mirror** repository,
`drevops/vortex-tooling`, using `PREVIOUS_VERSION...NEW_VERSION`. The link
resolves once the workflow publishes the `NEW_VERSION` tag on that
repository. Only a range that starts at a release tag has the line.

## Validation checklist

Before reporting back, verify the checklist in `release-notes-entries.md`,
then verify:

- File saved to `.artifacts/release-notes-tooling-<NEW_VERSION>.md`, under
  60,000 characters.
- First line is `## What's new since <PREVIOUS_VERSION>`.
- The number of entries, counting each item under Dependency updates, equals
  the number of commits from Step 2.
- Every reference links to `https://github.com/drevops/vortex/...`. No bare
  `#NNN` remains outside a link.
- Pull request and issue lookups used `--repo drevops/vortex`.
- The `**Full Changelog**` URL targets `drevops/vortex-tooling`, and only a
  range that starts at a release tag has the line.
- The file holds no `<!-- release-tooling:default-notes -->` marker.
- For a release not created yet, the printed `gh workflow run` command names
  `NEW_VERSION` in both the `version` input and the notes file path.

## Command rules - CRITICAL

Every Bash tool call must contain exactly ONE simple command. No `&&`, `||`,
`;`, `|`, command substitution `$(...)`, herestrings, or heredocs. When you
need several commands, make several separate Bash calls. This applies to
every `git` and `gh` invocation above.
