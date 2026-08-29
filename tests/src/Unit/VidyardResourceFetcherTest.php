<?php

namespace Drupal\Tests\vidyard\Unit;

use Drupal\media\OEmbed\Provider;
use Drupal\media\OEmbed\Resource;
use Drupal\media\OEmbed\ResourceFetcherInterface;
use Drupal\Tests\UnitTestCase;
use Drupal\vidyard\OEmbed\VidyardResourceFetcher;

/**
 * Tests thumbnail synthesis on the composed resource fetcher decorator.
 *
 * @group vidyard
 * @coversDefaultClass \Drupal\vidyard\OEmbed\VidyardResourceFetcher
 */
class VidyardResourceFetcherTest extends UnitTestCase {

  /**
   * @covers ::fetchResource
   */
  public function testSynthesizesMissingVidyardThumbnail(): void {
    $provider = $this->vidyardProvider();
    $inner_resource = Resource::video('<p>embed</p>', 640, 360, $provider, 'Demo');

    $inner = $this->createMock(ResourceFetcherInterface::class);
    $inner->expects($this->once())
      ->method('fetchResource')
      ->with($this->callback(function ($url) {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        return ($query['format'] ?? '') === 'json'
          && str_contains($url, 'api.vidyard.com');
      }))
      ->willReturn($inner_resource);

    $fetcher = new VidyardResourceFetcher($inner);
    $resource = $fetcher->fetchResource($this->oembedUrl());

    $this->assertSame('https://play.vidyard.com/abc123XYZ.jpg', $resource->getThumbnailUrl()->getUri());
    $this->assertSame(640, $resource->getThumbnailWidth());
    $this->assertSame(360, $resource->getThumbnailHeight());
    $this->assertSame('<p>embed</p>', $resource->getHtml());
  }

  /**
   * @covers ::fetchResource
   */
  public function testLeavesExistingThumbnailAlone(): void {
    $provider = $this->vidyardProvider();
    $inner_resource = Resource::video(
      '<p>embed</p>',
      640,
      360,
      $provider,
      'Demo',
      NULL,
      NULL,
      NULL,
      'https://play.vidyard.com/already.jpg',
      320,
      180
    );

    $inner = $this->createMock(ResourceFetcherInterface::class);
    $inner->method('fetchResource')->willReturn($inner_resource);

    $fetcher = new VidyardResourceFetcher($inner);
    $resource = $fetcher->fetchResource($this->oembedUrl());

    $this->assertSame('https://play.vidyard.com/already.jpg', $resource->getThumbnailUrl()->getUri());
    $this->assertSame(320, $resource->getThumbnailWidth());
  }

  /**
   * @covers ::fetchResource
   */
  public function testIgnoresNonVidyardProviders(): void {
    $provider = new Provider('YouTube', 'https://www.youtube.com', [
      ['url' => 'https://www.youtube.com/oembed'],
    ]);
    $inner_resource = Resource::video('<p>yt</p>', 640, 360, $provider, 'YT');

    $inner = $this->createMock(ResourceFetcherInterface::class);
    $inner->method('fetchResource')->willReturn($inner_resource);

    $fetcher = new VidyardResourceFetcher($inner);
    $resource = $fetcher->fetchResource('https://www.youtube.com/oembed?url=https://youtu.be/dQw4w9WgXcQ');

    $this->assertNull($resource->getThumbnailUrl());
  }

  /**
   * Official-style Vidyard provider used by the tests.
   */
  protected function vidyardProvider(): Provider {
    return new Provider('Vidyard', 'https://vidyard.com', [
      ['url' => 'https://api.vidyard.com/dashboard/v1.1/oembed'],
    ]);
  }

  /**
   * Sample v1.1 oEmbed resource URL without format=json.
   */
  protected function oembedUrl(): string {
    return 'https://api.vidyard.com/dashboard/v1.1/oembed?url=https://play.vidyard.com/abc123XYZ';
  }

  /**
   * @covers ::ensureJsonFormat
   */
  public function testEnsureJsonFormatAppendsJson(): void {
    $out = VidyardResourceFetcher::ensureJsonFormat($this->oembedUrl());
    parse_str((string) parse_url($out, PHP_URL_QUERY), $query);
    $this->assertSame('json', $query['format'] ?? NULL);
    $this->assertSame('https://play.vidyard.com/abc123XYZ', $query['url'] ?? NULL);
  }

  /**
   * @covers ::ensureJsonFormat
   */
  public function testEnsureJsonFormatLeavesExistingFormat(): void {
    $xml = $this->oembedUrl() . '&format=xml';
    $out = VidyardResourceFetcher::ensureJsonFormat($xml);
    parse_str((string) parse_url($out, PHP_URL_QUERY), $query);
    $this->assertSame('xml', $query['format'] ?? NULL);
  }

  /**
   * @covers ::ensureJsonFormat
   */
  public function testEnsureJsonFormatIgnoresNonVidyardUrls(): void {
    $youtube = 'https://www.youtube.com/oembed?url=https://youtu.be/dQw4w9WgXcQ';
    $this->assertSame($youtube, VidyardResourceFetcher::ensureJsonFormat($youtube));
  }

}
