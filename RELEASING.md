# Releasing

Follow this guide to release a new version of `drevops/phptui`. It's for maintainers with the Maintain or Admin role on the repository. It covers what a release publishes, the settings the release workflows need and the steps to publish a version. To change the code, follow [`CONTRIBUTING.md`](CONTRIBUTING.md).

## What a release publishes

A release attaches no assets. Composer installs the library from the version tag, so the tag is the release.

A version tag is 3 numbers with no `v`, such as `1.2.3`. Tag a commit on `main` only. The `tags` ruleset lets only the Maintain and Admin roles create, move or delete a tag.

The following workflows run around a release:

| Workflow | Runs on | What it does |
|---|---|---|
| `Draft release notes` | Every push to `main` and every tag | Keeps a draft release, with notes for every pull request merged into `main` and every commit pushed to it without one |
| `Release docs` | Every tag, or a manual run given a version | Builds the documentation site and deploys it to GitHub Pages at [phptui.dev](https://phptui.dev), with the tag as the version in the footer |

## Before your first release

`Release docs` fails until GitHub Pages accepts a deploy from a tag. To accept deploys from a tag, with the Admin role:

1. In **Settings > Pages**, set **Source** to **GitHub Actions**.
2. In **Settings > Environments > github-pages**, add a deployment rule with the **Tag** ref type and the `*.*.*` name pattern.
3. Delete the `main` branch rule, so a change on `main` can't deploy the site without a tag. To run `Release docs` manually after that, select a tag under **Use workflow from**.

## Release a version

A release starts on the repository's **Releases** page. Publishing a release creates its tag, and the tag starts the release workflows.

To release a version:

1. On the **Releases** page, click **Edit** on the draft release.
2. Set the tag to the new version on `main`, such as `1.2.3`. The draft proposes the next minor version, or the next CalVer version (`YY.M.N`) when the `RELEASE_VERSION_SCHEME` repository variable is `calver`.
3. Optional: Edit the release notes.
4. Delete any file attached to the draft. This project attaches none, and anyone with write access can add one.
5. Click **Publish release**. GitHub creates the tag.
6. On the **Actions** tab, open the `Release docs` run for the tag. Confirm that it passes and that the footer of [phptui.dev](https://phptui.dev) shows the new version.

## Change the release process

When the release process changes, update this guide in the same pull request as the workflow change. Keep these parts of the guide current:

- Where a release starts, and the buttons that start it
- What each workflow publishes, and where
- The settings each workflow needs
- The checks that confirm a release worked
