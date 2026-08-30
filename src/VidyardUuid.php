<?php

namespace Drupal\vidyard;

/**
 * Extracts a Vidyard player UUID from player, share, and oEmbed URLs.
 */
final class VidyardUuid {

  /**
   * Matches Vidyard player URLs, including nested hubs subdomains.
   *
   * Examples:
   * - https://play.vidyard.com/{uuid}
   * - https://embed.vidyard.com/share/{uuid}
   * - https://share.vidyard.com/watch/{uuid}
   * - https://acme.hubs.vidyard.com/watch/{uuid}
   */
  public const PATTERN = '/(?:https?:)?\/\/(?:[a-zA-Z0-9-]+\.)+vidyard\.com\/(?:share\/|watch\/)?(?<id>[a-zA-Z0-9_-]+)/i';

  /**
   * Extracts a Vidyard UUID from a video URL or oEmbed resource URL.
   *
   * @param string|null $url
   *   A Vidyard watch/share/play URL, or an oEmbed endpoint URL whose `url`
   *   query parameter points at one.
   *
   * @return string|null
   *   The player UUID, or NULL if none can be parsed.
   */
  public static function fromUrl(?string $url): ?string {
    if ($url === NULL || $url === '') {
      return NULL;
    }

    $candidate = self::unwrapOembedUrl($url);

    // The API host matches *.vidyard.com and would otherwise capture
    // "dashboard" as a player UUID.
    $host = parse_url($candidate, PHP_URL_HOST);
    if (is_string($host) && preg_match('/(?:^|\.)api\.vidyard\.com$/i', $host)) {
      return NULL;
    }

    if (preg_match(self::PATTERN, $candidate, $matches)) {
      return $matches['id'];
    }

    return NULL;
  }

  /**
   * Returns the nested video URL when $url is an oEmbed resource request.
   *
   * Vidyard (and oEmbed in general) fetch resources from
   * https://api.vidyard.com/dashboard/v1.1/oembed?url={video-url}. The API
   * host would otherwise match the player regex and yield a false "dashboard"
   * ID, so unwrap first.
   *
   * @param string $url
   *   A video URL or oEmbed resource URL.
   *
   * @return string
   *   The unwrapped video URL, or the original string if nothing to unwrap.
   */
  private static function unwrapOembedUrl(string $url): string {
    $query = parse_url($url, PHP_URL_QUERY);
    if (!is_string($query) || $query === '') {
      return $url;
    }

    parse_str($query, $params);
    if (empty($params['url']) || !is_string($params['url'])) {
      return $url;
    }

    return $params['url'];
  }

}
