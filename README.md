# Vidyard

A Media source and oEmbed provider for the Vidyard video platform.

Requires **Drupal 10.4 or 11**.

This GitHub repository is a mirror of [git.drupalcode.org/project/vidyard](https://git.drupalcode.org/project/vidyard). Releases are packaged from Drupal.org, not GitHub.

## Local development (Lando)

Aaron maintains the official [`@lando/drupal`](https://github.com/lando/drupal) plugin. This repo is the **contrib module**, not a site — do not commit `vendor/` or a Drupal tree.

Lando uses `recipe: drupal11` (PHP 8.3) and generates a gitignored test site under `.dev/`. Composer path-installs this module at `web/modules/contrib/vidyard`.

```bash
# First boot: composer install in .dev/, then site:install + enable media and vidyard.
lando start

# Site: http://vidyard.lndo.site
# Login: admin / admin

# Re-enable after a reinstall.
lando drush en vidyard -y

# Run this module's PHPUnit suite (unit, kernel, functional).
lando phpunit
# or
lando test
```

`SIMPLETEST_BASE_URL` and `SIMPLETEST_DB` are set on the appserver for the Lando database (`mysql://drupal11:drupal11@database/drupal11`).

Without Lando, create the same test site from the committed template:

```bash
composer install --working-dir=.dev
```

## Tests and CI

- **Unit:** UUID / URL parsing (`play.`, `share.`, `embed.`, `*.hubs.`, nested `a.b.vidyard.com`).
- **Kernel:** composed `ResourceFetcher` and `ProviderRepository` construct on Media 10.4+/11; thumbnail synthesis; official oembed.com Vidyard is not shadowed; `vidyard_media_view_alter()` rebuilds the v4 img from the source URL when the field is a lazy builder, empty, or a nested theme element.
- **Functional:** module enable, Remote Video allow-list, `vidyard_responsive` formatter setting, v4 view alter, and the anonymous node `media_embed` visitor path. oEmbed HTTP is mocked (no live `api.vidyard.com`).

GitLab CI uses the official contrib [`gitlab_templates`](https://git.drupalcode.org/project/gitlab_templates) include (PHPUnit, phpcs, phpstan).
