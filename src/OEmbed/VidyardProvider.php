<?php

namespace Drupal\vidyard\OEmbed;

use Drupal\media\OEmbed\Provider;
use Drupal\media\OEmbed\ProviderRepositoryInterface;

/**
 * Decorates the oEmbed provider repository to ensure Vidyard is available.
 *
 * The oembed.com registry already ships an official Vidyard provider that
 * points at the v1.1 / v4 endpoint. This decorator leaves that entry alone
 * when present and only injects a fallback definition when the remote
 * registry is missing Vidyard (offline, stale cache, or an older
 * providers.json).
 *
 * Implemented by composition so core ProviderRepository constructor changes
 * cannot fatal this module.
 */
class VidyardProvider implements ProviderRepositoryInterface {

  /**
   * Official Vidyard oEmbed endpoint (responsive v1.1 / v4 embed code).
   *
   * @see https://oembed.com/providers.json
   * @see https://developer.vidyard.com/apidoc/oembed/show_v1_1.html
   */
  public const FALLBACK_ENDPOINT = 'https://api.vidyard.com/dashboard/v1.1/oembed';

  /**
   * Constructs a VidyardProvider.
   *
   * @param \Drupal\media\OEmbed\ProviderRepositoryInterface $inner
   *   The decorated provider repository.
   */
  public function __construct(
    protected ProviderRepositoryInterface $inner,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function getAll() {
    $providers = $this->inner->getAll();

    if (!isset($providers['Vidyard'])) {
      $providers['Vidyard'] = $this->createFallbackProvider();
    }

    return $providers;
  }

  /**
   * {@inheritdoc}
   */
  public function get($provider_name) {
    $providers = $this->getAll();

    if (!isset($providers[$provider_name])) {
      throw new \InvalidArgumentException("Unknown provider '$provider_name'");
    }

    return $providers[$provider_name];
  }

  /**
   * Builds a Vidyard provider matching the official oembed.com definition.
   *
   * @return \Drupal\media\OEmbed\Provider
   *   Fallback provider using the v1.1 endpoint, not the legacy v1 URL.
   */
  protected function createFallbackProvider(): Provider {
    return new Provider('Vidyard', 'https://vidyard.com', [
      [
        'url' => self::FALLBACK_ENDPOINT,
        'schemes' => [
          'http://*.vidyard.com/*',
          'https://*.vidyard.com/*',
          'http://*.hubs.vidyard.com/*',
          'https://*.hubs.vidyard.com/*',
        ],
        'formats' => ['json'],
      ],
    ]);
  }

}
