# Release pipeline: setup

How plugin releases are built and published for the iService update server
(plan Part 2), and the GitHub settings to apply by hand (plan 2.3). Nothing
here is applied automatically.

## How it works

`.github/workflows/wp-plugin-release.yml` is called from each plugin's
`.github/workflows/release.yml` ([example](../examples/release.yml)).

**Build job** (no write token, no secrets, `persist-credentials: false`):

1. Finds the main file (one `*.php` in the root with `Plugin Name:`). It must
   be named after the repository (`<slug>.php`), and its `Update URI` must be
   exactly `https://updates.iservice.at/<slug>`.
2. Computes the version from the tags and the commit message flags (below).
3. `npm ci --ignore-scripts` (also in `divi5/` when it has a `package.json`),
   `npm run build`, then `composer install --no-dev --no-scripts --no-plugins`
   on the PHP from `Requires PHP`.
4. Packages `<slug>/` with the main file, `uninstall.php`, `includes/`,
   `assets/dist/`, `languages/`, `vendor/` and the runtime part of `divi5/`
   (`bootstrap.php`, `modules/`, `modules-json/`, `scripts/`, `styles/`), and
   writes the version into the packaged main file only.
5. Checks the zip with `ZipLayoutCheck` (SPEC.md 7) and uploads it as an
   artifact.

**Release job** (only on `main`, environment `release`, runs no build code):
downloads the zip, checks its SHA-256, gets a release App token, creates the
release (draft, upload, publish: so immutable releases lock it complete). The
tag `v<version>` is created on the merge commit by the App. The release notes
are GitHub's generated notes plus the zip's SHA-256.

On pull requests only the build job runs, so a broken package fails before the
merge. Releases of one repository run one after another.

### Versions and flags

Put the flags in the PR title: GitHub writes it into the merge commit. With
squash merges it is the commit title. `[minor]` and `[major]` count in every
commit since the last stable tag (so a flag isn't lost when its run was
skipped or replaced, e.g. after `[skip release]`); `[prerelease]` and
`[skip release]` count only in the merge commit itself.

| Flag | Last stable tag `v1.4.2` gives |
|---|---|
| none | `1.4.3` |
| `[minor]` | `1.5.0` |
| `[major]` | `2.0.0` |
| `[prerelease]` | `1.4.3-beta.1`, next time `1.4.3-beta.2`; combine with `[minor]`/`[major]` |
| `[skip release]` | no release |

- The base is the highest stable tag. Tags like `v1.2` are read as `1.2.0`, so
  the next version is `1.2.1` (SPEC.md 2.2: always X.Y.Z).
- Prereleases don't move the base: after `1.5.0-beta.2` a merge without flags
  gives `1.4.3`; use `[minor]` to release `1.5.0`.
- `[prerelease]` releases are GitHub prereleases and not "latest".
- No version-bump commit: the `Version:` header in the repository is no longer
  used and can stay as it is.
- Re-running a failed run releases the same version again: a commit that
  already has a release tag keeps it. A release that already exists is left
  alone.
- If several merges queue up, GitHub keeps only the newest pending run; its
  release contains the earlier changes and their `[minor]`/`[major]` flags.
- Release notes of a stable version list the changes since the previous
  stable version (betas included); a beta's notes start at the tag before it.

### Inputs

| Input | Default | |
|---|---|---|
| `node-version` | `24` | |
| `npm-script-allowlist` | empty | Packages whose install scripts must run, e.g. `sharp`. They are built with `npm rebuild` after `npm ci --ignore-scripts`. No current plugin needs one: the only packages with install scripts are `@parcel/watcher`, `fsevents` and `esbuild`, and the build works without them. |
| `composer-scripts` | `false` | Allow Composer scripts and plugins. No current plugin uses either. |

## Before a repository switches

- `Update URI: https://updates.iservice.at/<slug>` is in the main file (plan
  2.2). The build fails without it.
- In the repository's `checks.yml`, pass `check-release-version: false` to
  `plugin-checks.yml`. Otherwise release PRs into `main` fail, because that
  check wants a hand-set `Version` one step above the latest tag.
- Releases made before the switch were made by `github-actions[bot]`; the
  publisher accepts only releases by the release App. Each plugin needs one
  release through the new pipeline before the publisher can serve it.

## GitHub settings

The organisation is on GitHub Team (rulesets and environments for private
repositories). Menu names are as of late 2026; if one has moved, search the
settings page for the setting's name.

### 1. Organisation: Actions

Organisation **Settings → Actions → General**:

- **Policies:** "Allow iService-dev, and select non-iService-dev, actions and
  reusable workflows", with this allowlist:
  ```
  actions/checkout@*,
  actions/setup-node@*,
  actions/upload-artifact@*,
  actions/download-artifact@*,
  actions/create-github-app-token@*,
  shivammathur/setup-php@*
  ```
  Also check **Require actions to be pinned to a full-length commit SHA**, but
  only after `plugin-checks.yml` and `plugin-release.yml` are pinned too: they
  still use tags (`@v7`, `@v2`) and would stop working.
- **Workflow permissions:** "Read repository contents and packages
  permissions"; uncheck **Allow GitHub Actions to create and approve pull
  requests**.

Repository `iService-dev/.github` **Settings → Actions → General → Access**:
"Accessible from repositories in the 'iService-dev' organization". Private
reusable workflows can't be called from other repositories without it.

### 2. Organisation: releases, accounts, Dependabot

- **Immutable releases:** on for all repositories (organisation **Settings →
  Repository → Releases**, or per repository **Settings → General →
  Releases**). The release job warns when a new release isn't immutable.
- **Authentication security:** require two-factor authentication; owners use
  passkeys or security keys. Keep the number of owners small.
- **Dependabot access to `.github`:** organisation **Settings → Code security →
  Global settings → Grant Dependabot access to private and internal
  repositories**: add `iService-dev/.github`. Without it Dependabot can't
  update the pinned SHA in the plugin repositories.

### 3. Release GitHub App

Organisation **Settings → Developer settings → GitHub Apps → New GitHub App**:

- Name e.g. `iService Release`. Homepage: any URL. **Webhook:** off.
- **Repository permissions:** Contents: Read and write. Metadata: Read-only
  (set automatically). Nothing else.
- **Where can this GitHub App be installed?** Only on this account.
- After creating it: note the **Client ID**, generate a **private key**.
- **Install App** → iService-dev → **Only select repositories** → the
  `is-*-plugin` repositories.

Store the private key offline (with the other signing material) and delete
the downloaded file once it is in the environments.

Then:

- Organisation **Settings → Secrets and variables → Actions → Variables → New
  organization variable**: `RELEASE_APP_CLIENT_ID` = the Client ID, for the
  `is-*-plugin` repositories (it isn't secret).
- The private key goes into each plugin repository's `release` environment
  (next section).
- Note the App's bot login, `<app-slug>[bot]`: the publisher's "release
  author" check needs it.

> **Watch on the first test:** if creating the release fails with "workflow
> scope may be required" (it can happen when the released commit changes
> files in `.github/workflows/`, which the switch PR does), the App needs
> **Workflows: Read and write** as well, and the token step needs
> `permission-workflows: write`. Report it; don't widen the App without a
> decision.

### 4. Read-only GitHub App for the publisher

A second App, e.g. `iService Update Publisher`: **Repository permissions:**
Contents: Read-only, Metadata: Read-only; webhook off; only on this account;
installed on the `is-*-plugin` repositories only. Its key goes to the
publisher (plan 4b), never into GitHub.

### 5. Environment `release` in each plugin repository

Repository **Settings → Environments → New environment** `release`:

- **Deployment branches and tags:** "Selected branches and tags" → add branch
  rule `main`. No other rules.
- **Environment secrets:** `RELEASE_APP_PRIVATE_KEY` = the App's private key
  (the whole PEM).
- No required reviewers (releases are automatic). If you add any later, leave
  "Allow administrators to bypass" unchecked.

For all repositories at once (run as an org owner, with the key file at hand):

```bash
for r in $(gh repo list iService-dev --limit 200 --json name --jq '.[].name | select(test("^is-.*-plugin$"))'); do
  gh api -X PUT "repos/iService-dev/$r/environments/release" --input - <<<'{"deployment_branch_policy":{"protected_branches":false,"custom_branch_policies":true}}'
  gh api -X POST "repos/iService-dev/$r/environments/release/deployment-branch-policies" -f name=main -f type=branch
  gh secret set RELEASE_APP_PRIVATE_KEY --env release --repo "iService-dev/$r" < release-app.private-key.pem
done
```

### 6. Rulesets

Organisation **Settings → Repository → Rulesets** (organisation rulesets
target many repositories at once).

**Branch ruleset `main`**, target repositories: `is-*-plugin`, `.github`,
`is-update-platform`; target branch: default branch.

- Require a pull request before merging: 1 approval; dismiss stale approvals
  when new commits are pushed; require approval of the most recent reviewable
  push; require review from Code Owners.
- Require status checks to pass: `release / Build` (the build job of
  `release.yml`) and `checks / Plugin checks`, once every repository has them.
- Block force pushes. Restrict deletions.
- **Bypass list:** Organization admin, bypass mode **For pull requests only**.

Bypasses show up in the ruleset's **Rule insights** and the audit log. GitHub
Team has no audit log streaming, so alerting on a bypass needs something
extra (e.g. an organisation webhook for `repository_ruleset` and branch
protection events into the alert channel): **decision needed**.

**CODEOWNERS:** in each repository, a `.github/CODEOWNERS` with
`/.github/ @iService-dev/<owners-team>` so workflow changes need an owner's
review.

**Tag ruleset `release tags`**, target repositories: `is-*-plugin` only (not
`.github`, whose own version tags you push by hand, and not
`is-update-platform`); target tags: include `refs/tags/v*`.

- Restrict creations, restrict updates, restrict deletions, block force
  pushes.
- **Bypass list:** only the release App (`iService Release`), mode
  **Always**. Not the org admins.

### 7. Each plugin repository

- Add `.github/workflows/release.yml` from [the example](../examples/release.yml)
  with the SHA of the current tag of this repository, and delete `deploy.yml`.
- Add `.github/dependabot.yml` from [the example](../examples/dependabot.yml).
- `checks.yml`: `with: check-release-version: false`.

## Test on one plugin first

Pick a small plugin with few users, e.g. `is-tracking-plugin` (it also covers
`uninstall.php`).

1. **This repository:** merge, then tag the merge commit (`git tag v1.0.0`,
   push the tag). Note its commit SHA.
2. **Settings:** apply sections 1–6 for this one repository (org settings once).
3. **Branch `dev` of the plugin:** set the `Update URI` line, add
   `release.yml` (pinned to the SHA from step 1) and `dependabot.yml`, delete
   `deploy.yml`, set `check-release-version: false` in `checks.yml`. Open the
   PR `dev` → `main` with `[prerelease]` in the title.
4. **On the PR:** the `release / Build` job runs. Download its artifact and
   check the zip: one top folder `<slug>/`, `Version` = the computed beta
   version, `Update URI` correct, `uninstall.php` there, no `src/` or
   `node_modules/`. Check the log: "npm ci --ignore-scripts", Composer with
   `--no-scripts`, "zip check ... ok".
5. **Merge.** Expect a release `v<next>-beta.1`:
   ```bash
   gh api repos/iService-dev/is-tracking-plugin/releases/tags/v1.0.10-beta.1 \
     --jq '{author: .author.login, prerelease, immutable, assets: [.assets[] | {name, uploader: .uploader.login, digest}]}'
   ```
   Author and uploader are the App's bot, `prerelease: true`, `immutable:
   true`, exactly one zip, and its `digest` equals the SHA-256 in the notes.
   The tag points at the merge commit, and the release isn't "Latest".
6. **Negative checks** (plan, Verification → Pipeline):
   - Build job: the log's "GITHUB_TOKEN Permissions" shows only `Contents: read`.
   - Upload another asset to the release: refused (immutable).
   - Push a `v9.9.9` tag by hand as an admin: refused (tag ruleset).
   - Run `release.yml` from another branch with `workflow_dispatch`: the
     release job is skipped; a job using the `release` environment from that
     branch is refused.
   - On a branch, set `Update URI: false`: the PR build fails.
   - Optional: add a dependency with a `postinstall` the build needs: the
     build fails until it's on `npm-script-allowlist`.
   - Release created by hand in the UI: the publisher must ignore it (test
     with the publisher).
   - Re-run the release job of the test run: it reports "already released".
7. **Stable:** merge another PR without flags: expect `v1.0.10`, marked
   "Latest", not a prerelease.

Then roll out to all `is-*-plugin` repositories in one go.

## Maintaining this repository

- `zip-check/` holds copies of the protocol reference code and vectors: see
  [zip-check/README.md](../zip-check/README.md).
- `scripts/next-version.sh` and `scripts/set-version.php` have tests in
  `scripts/tests/`.
- The workflow embeds `scripts/` and `zip-check/` (a reusable workflow can't
  load files of its own repository at the pinned SHA). After changing them,
  run `php tools/embed.php`; CI checks the embedded copy.
- CI (`.github/workflows/ci.yml`) runs the zip vectors on PHP 7.4, 8.1 and
  8.5, the script tests, the embed check and actionlint.
- After a change, tag a new version (`v1.1.0`); Dependabot proposes it in the
  plugin repositories.
- `plugin-release.yml` and `actions/plugin-version/` are the previous release
  path. Delete them once no repository calls them.
