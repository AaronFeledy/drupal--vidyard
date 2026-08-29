<?php

namespace Drupal\vidyard_test;

use Drupal\Core\State\StateInterface;
use GuzzleHttp\Promise\FulfilledPromise;
use GuzzleHttp\Psr7\Response;
use Psr\Http\Message\RequestInterface;

/**
 * Intercepts oEmbed HTTP so tests never call Vidyard or oembed.com.
 */
class MockOembedMiddleware {

  /**
   * Distinctive official provider URL used to detect shadowing.
   */
  public const OFFICIAL_PROVIDER_URL = 'https://www.vidyard.com/';

  /**
   * Constructs a MockOembedMiddleware.
   *
   * @param \Drupal\Core\State\StateInterface $state
   *   The state service.
   */
  public function __construct(
    protected StateInterface $state,
  ) {}

  /**
   * Returns a Guzzle middleware callable.
   */
  public function __invoke(): callable {
    return function (callable $handler): callable {
      return function (RequestInterface $request, array $options) use ($handler) {
        $uri = (string) $request->getUri();

        if (str_contains($uri, 'oembed.com') && str_contains($uri, 'providers')) {
          return new FulfilledPromise(new Response(200, [
            'Content-Type' => 'application/json',
          ], json_encode($this->providersJson())));
        }

        if (str_contains($uri, 'api.vidyard.com') && str_contains($uri, 'oembed')) {
          $query = [];
          parse_str((string) parse_url($uri, PHP_URL_QUERY), $query);
          // Mirror production: v1.1 returns 406 unless format=json is present.
          if (($query['format'] ?? '') !== 'json') {
            return new FulfilledPromise(new Response(406, [
              'Content-Type' => 'application/json',
            ], json_encode([
              'error' => 'Invalid content-type. oEmbed only supports JSON, XML.',
            ])));
          }
          return new FulfilledPromise(new Response(200, [
            'Content-Type' => 'application/json',
          ], json_encode($this->oembedJson($uri))));
        }

        if (preg_match('#play\.vidyard\.com/.+\.jpg#i', $uri)) {
          return new FulfilledPromise(new Response(200, [
            'Content-Type' => 'image/jpeg',
          ], $this->tinyJpeg()));
        }

        return $handler($request, $options);
      };
    };
  }

  /**
   * Builds a providers.json payload.
   *
   * @return array<int, array<string, mixed>>
   *   An oembed.com-style provider list.
   */
  protected function providersJson(): array {
    $providers = [
      [
        'provider_name' => 'YouTube',
        'provider_url' => 'https://www.youtube.com/',
        'endpoints' => [
          [
            'url' => 'https://www.youtube.com/oembed',
            'schemes' => ['https://www.youtube.com/watch*'],
            'formats' => ['json'],
          ],
        ],
      ],
    ];

    if ($this->state->get('vidyard_test.include_official_vidyard', TRUE)) {
      $providers[] = [
        'provider_name' => 'Vidyard',
        'provider_url' => self::OFFICIAL_PROVIDER_URL,
        'endpoints' => [
          [
            'url' => 'https://api.vidyard.com/dashboard/v1.1/oembed',
            'schemes' => [
              'http://*.vidyard.com/*',
              'https://*.vidyard.com/*',
              'http://*.hubs.vidyard.com/*',
              'https://*.hubs.vidyard.com/*',
            ],
            'formats' => ['json'],
          ],
        ],
      ];
    }

    return $providers;
  }

  /**
   * Builds a Vidyard oEmbed video response without thumbnail_url.
   *
   * @param string $uri
   *   The oEmbed request URI.
   *
   * @return array<string, mixed>
   *   An oEmbed 1.0 video payload.
   */
  protected function oembedJson(string $uri): array {
    $query = [];
    parse_str((string) parse_url($uri, PHP_URL_QUERY), $query);
    $video_url = $query['url'] ?? 'https://play.vidyard.com/abc123XYZ';

    return [
      'type' => 'video',
      'version' => '1.0',
      'provider_name' => 'Vidyard',
      'provider_url' => 'https://vidyard.com/',
      'title' => 'Vidyard test video',
      'width' => 480,
      'height' => 270,
      'html' => sprintf('<iframe src="%s" width="480" height="270"></iframe>', $video_url),
    ];
  }

  /**
   * Returns a 1x1 JPEG so thumbnail downloads do not hit the network.
   */
  protected function tinyJpeg(): string {
    return (string) base64_decode('/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAAEBAQEBAQEBAQEBAQEBAQEBAQEBAQEBAQEBAQEBAQEBAQEBAQEBAQEBAQEBAQEBAQEBAQEBAQEBAQEBAQEBAQH/wAARCAABAAEDAREAAhEBAxEB/8QAFAABAAAAAAAAAAAAAAAAAAAACv/EABQQAQAAAAAAAAAAAAAAAAAAAAD/2gAMAwEAAhEDEQA/AKpgA//Z', TRUE);
  }

}
