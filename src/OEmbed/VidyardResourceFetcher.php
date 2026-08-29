<?php

namespace Drupal\vidyard\OEmbed;

use Drupal\Component\Utility\UrlHelper;
use Drupal\media\OEmbed\Resource;
use Drupal\media\OEmbed\ResourceFetcherInterface;
use Drupal\vidyard\VidyardUuid;

/**
 * Decorates Media's oEmbed resource fetcher to synthesize Vidyard thumbnails.
 *
 * Vidyard's oEmbed responses often omit thumbnail_url. Media needs a thumbnail
 * when creating media entities, so this decorator adds
 * https://play.vidyard.com/{uuid}.jpg when the inner fetcher returns a
 * thumbnail-less Vidyard resource.
 *
 * Implemented by composition (not subclassing ResourceFetcher) so core
 * constructor changes — such as the $timeout argument added in 10.4 — cannot
 * fatal this module.
 */
class VidyardResourceFetcher implements ResourceFetcherInterface {

  /**
   * Constructs a VidyardResourceFetcher.
   *
   * @param \Drupal\media\OEmbed\ResourceFetcherInterface $inner
   *   The decorated resource fetcher.
   */
  public function __construct(
    protected ResourceFetcherInterface $inner,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function fetchResource($url) {
    $resource = $this->inner->fetchResource(self::ensureJsonFormat($url));

    if ($resource->getThumbnailUrl()) {
      return $resource;
    }

    $provider = $resource->getProvider();
    if ($provider && $provider->getName() !== 'Vidyard') {
      return $resource;
    }

    $video_id = VidyardUuid::fromUrl($url);
    if (!$video_id) {
      return $resource;
    }

    return $this->withSynthesizedThumbnail($resource, $video_id);
  }

  /**
   * Rebuilds a resource with a synthesized Vidyard thumbnail.
   *
   * @param \Drupal\media\OEmbed\Resource $resource
   *   The resource returned by the inner fetcher.
   * @param string $video_id
   *   The Vidyard player UUID.
   *
   * @return \Drupal\media\OEmbed\Resource
   *   A new resource of the same type, with thumbnail metadata added.
   */
  protected function withSynthesizedThumbnail(Resource $resource, string $video_id): Resource {
    $width = $resource->getWidth() ?: 480;
    $height = $resource->getHeight() ?: 270;
    $author_url = $resource->getAuthorUrl();

    $arguments = [
      $resource->getHtml(),
      $resource->getWidth(),
      $resource->getHeight(),
      $resource->getProvider(),
      $resource->getTitle(),
      $resource->getAuthorName(),
      $author_url ? $author_url->getUri() : NULL,
      NULL,
      sprintf('https://play.vidyard.com/%s.jpg', $video_id),
      $width,
      $height,
    ];

    return match ($resource->getType()) {
      Resource::TYPE_VIDEO => Resource::video(...$arguments),
      Resource::TYPE_RICH => Resource::rich(...$arguments),
      default => $resource,
    };
  }

  /**
   * Adds format=json to a parsed Vidyard oEmbed resource URL.
   *
   * Vidyard's v1.1 endpoint has no {format} token, so core Endpoint never
   * appends a format. Without format=json the API returns HTTP 406.
   *
   * @param array $parsed_url
   *   A parsed URL from UrlHelper::parse() or hook_oembed_resource_url_alter().
   */
  public static function alterResourceUrl(array &$parsed_url): void {
    $path = $parsed_url['path'] ?? '';
    if (!self::isVidyardOembedEndpoint($path)) {
      return;
    }
    if (empty($parsed_url['query']['format'])) {
      $parsed_url['query']['format'] = 'json';
    }
  }

  /**
   * Ensures a Vidyard oEmbed URL includes format=json.
   *
   * @param string $url
   *   A resource URL, possibly already containing query parameters.
   *
   * @return string
   *   The URL with format=json when this is a Vidyard oEmbed endpoint.
   */
  public static function ensureJsonFormat($url): string {
    if (!is_string($url) || !self::isVidyardOembedEndpoint($url)) {
      return $url;
    }
    $parsed = UrlHelper::parse($url);
    self::alterResourceUrl($parsed);
    $query = UrlHelper::buildQuery($parsed['query'] ?? []);
    return $parsed['path'] . ($query !== '' ? '?' . $query : '');
  }

  /**
   * Whether $url is Vidyard's dashboard oEmbed endpoint.
   *
   * @param string $url
   *   A full URL or UrlHelper path (scheme + host + path).
   *
   * @return bool
   *   TRUE if this is api.vidyard.com …/oembed.
   */
  protected static function isVidyardOembedEndpoint(string $url): bool {
    return (bool) preg_match('#(?:^|://)api\.vidyard\.com/.+oembed#i', $url);
  }

  /**
   * Gets the Vidyard video ID from a video or oEmbed URL.
   *
   * @param string $url
   *   The URL for the Vidyard video, or an oEmbed resource URL.
   *
   * @return string|false
   *   The video id, or FALSE if an ID is not found.
   */
  public static function getIdFromUrl($url) {
    return VidyardUuid::fromUrl($url) ?? FALSE;
  }

}
