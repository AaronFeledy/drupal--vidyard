# Vidyard

Adds a Vidyard media type and lists Vidyard as a Remote Video oEmbed
provider so play.vidyard.com and hubs URLs can be stored as media.

For a full description of the module, visit the
[project page](https://www.drupal.org/project/vidyard).

Submit bug reports and feature suggestions, or track changes in the
[issue queue](https://www.drupal.org/project/issues/vidyard).

This GitHub repository is a mirror of
[git.drupalcode.org/project/vidyard](https://git.drupalcode.org/project/vidyard).
Releases are packaged from Drupal.org, not GitHub.

## Table of contents

- Requirements
- Installation
- Configuration
- Local development
- Tests and CI
- Maintainers

## Requirements

This module requires the following:

- Drupal 10.4 or 11
- Media (Drupal core)

No additional contributed modules are required.

## Installation

Install as you would normally install a contributed Drupal module. For further
information, see
[Installing Drupal Modules](https://www.drupal.org/docs/extending-drupal/installing-drupal-modules).

## Configuration

1. Enable the Media module if it is not already enabled.
2. Add a Vidyard media type (Administration → Structure → Media types →
   Add media type, source **Vidyard video**), and/or add Vidyard to the
   allowed providers on a Remote Video media type.
3. On Manage display, for the oEmbed formatter, optionally enable the
   third-party checkbox **Use Vidyard v4 player instead of the oEmbed
   iframe**. When enabled, Vidyard URLs render as Vidyard's v4 player
   placeholder (`img.vidyard-player-embed`) instead of the core oEmbed
   iframe.

## Local development

Lando uses `recipe: drupal11` (PHP 8.3) and generates a gitignored test
site under `.dev/`. Composer path-installs this module at
`web/modules/contrib/vidyard`.

```bash
# First boot: composer install in .dev/, then site:install + enable media
# and vidyard.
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

`SIMPLETEST_BASE_URL` and `SIMPLETEST_DB` are set on the appserver for
the Lando database
(`mysql://drupal11:drupal11@database/drupal11`).

Without Lando, create the same test site from the committed template:

```bash
composer install --working-dir=.dev
```

## Tests and CI

- **Unit:** UUID / URL parsing (`play.`, `share.`, `embed.`, `*.hubs.`,
  nested `a.b.vidyard.com`).
- **Kernel:** composed `ResourceFetcher` and `ProviderRepository`
  construct on Media 10.4+/11; thumbnail synthesis; official oembed.com
  Vidyard is not shadowed; `hook_media_view_alter()` rebuilds the v4 img
  from the source URL when the field is a lazy builder, empty, or a
  nested theme element.
- **Functional:** module enable, Remote Video allow-list,
  `vidyard_responsive` formatter setting, v4 view alter, and the
  anonymous node `media_embed` visitor path. oEmbed HTTP is mocked (no
  live `api.vidyard.com`).

GitLab CI uses the official contrib
[`gitlab_templates`](https://git.drupalcode.org/project/gitlab_templates)
include (PHPUnit, phpcs, phpstan).

## Maintainers

- Aaron Feledy - [arrow](https://www.drupal.org/u/arrow)
