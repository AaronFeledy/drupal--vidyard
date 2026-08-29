<?php

namespace Drupal\Tests\vidyard\Unit;

use Drupal\Tests\UnitTestCase;
use Drupal\vidyard\OEmbed\VidyardResourceFetcher;
use Drupal\vidyard\VidyardUuid;

/**
 * Tests Vidyard UUID extraction from player, share, and oEmbed URLs.
 *
 * @group vidyard
 * @coversDefaultClass \Drupal\vidyard\VidyardUuid
 */
class VidyardUuidTest extends UnitTestCase {

  /**
   * @covers ::fromUrl
   * @dataProvider providerUrls
   */
  public function testFromUrl(?string $url, ?string $expected): void {
    $this->assertSame($expected, VidyardUuid::fromUrl($url));
  }

  /**
   * Wrappers must stay in lockstep so nested-subdomain URLs work everywhere.
   *
   * @covers \Drupal\vidyard\OEmbed\VidyardResourceFetcher::getIdFromUrl
   * @dataProvider providerUrls
   */
  public function testResourceFetcherWrapper(?string $url, ?string $expected): void {
    $this->assertSame($expected ?? FALSE, VidyardResourceFetcher::getIdFromUrl($url));
  }

  /**
   * URLs that must produce a UUID, plus cases that must not.
   */
  public static function providerUrls(): array {
    $uuid = 'njifKy4aJ5PgdYMf9GRNjU';

    return [
      'play host' => ["https://play.vidyard.com/$uuid", $uuid],
      'http play host' => ["http://play.vidyard.com/$uuid", $uuid],
      'protocol-relative play' => ["//play.vidyard.com/$uuid", $uuid],
      'embed share' => ["https://embed.vidyard.com/share/$uuid", $uuid],
      'share watch' => ["https://share.vidyard.com/watch/$uuid", $uuid],
      'official video host' => ["https://video.vidyard.com/watch/$uuid", $uuid],
      'nested hubs subdomain' => ["https://acme.hubs.vidyard.com/watch/$uuid", $uuid],
      'a.b.vidyard.com nested subdomain' => ["https://a.b.vidyard.com/watch/$uuid", $uuid],
      'deeper nested hubs' => ["https://foo.bar.hubs.vidyard.com/watch/$uuid", $uuid],
      'hyphenated subdomain' => ["https://acme-corp.hubs.vidyard.com/watch/$uuid", $uuid],
      'oembed v1.1 endpoint' => [
        "https://api.vidyard.com/dashboard/v1.1/oembed?url=https://share.vidyard.com/watch/$uuid",
        $uuid,
      ],
      'legacy v1 endpoint with format' => [
        "https://api.vidyard.com/dashboard/v1/oembed.json?url=https://play.vidyard.com/$uuid",
        $uuid,
      ],
      'oembed must not return dashboard' => [
        'https://api.vidyard.com/dashboard/v1.1/oembed',
        NULL,
      ],
      'unrelated url' => ['https://www.youtube.com/watch?v=dQw4w9WgXcQ', NULL],
      'empty string' => ['', NULL],
      'null' => [NULL, NULL],
    ];
  }

}
