<?php

namespace Drupal\Tests\vidyard\Unit;

use Drupal\media\OEmbed\Provider;
use Drupal\media\OEmbed\ProviderRepositoryInterface;
use Drupal\Tests\UnitTestCase;
use Drupal\vidyard\OEmbed\VidyardProvider;

/**
 * Tests that Vidyard is injected only when the official registry lacks it.
 *
 * @group vidyard
 * @coversDefaultClass \Drupal\vidyard\OEmbed\VidyardProvider
 */
class VidyardProviderTest extends UnitTestCase {

  /**
   * @covers ::getAll
   */
  public function testDoesNotShadowOfficialProvider(): void {
    $official = new Provider('Vidyard', 'https://vidyard.com', [
      [
        'url' => 'https://api.vidyard.com/dashboard/v1.1/oembed',
        'schemes' => ['https://*.vidyard.com/*'],
      ],
    ]);

    $inner = $this->createMock(ProviderRepositoryInterface::class);
    $inner->expects($this->once())
      ->method('getAll')
      ->willReturn(['Vidyard' => $official]);

    $repository = new VidyardProvider($inner);
    $providers = $repository->getAll();

    $this->assertSame($official, $providers['Vidyard']);
  }

  /**
   * @covers ::getAll
   * @covers ::get
   */
  public function testInjectsFallbackWhenRegistryOmitsVidyard(): void {
    $inner = $this->createMock(ProviderRepositoryInterface::class);
    $inner->method('getAll')->willReturn([]);

    $repository = new VidyardProvider($inner);
    $provider = $repository->get('Vidyard');

    $this->assertSame('Vidyard', $provider->getName());
    $endpoints = $provider->getEndpoints();
    $this->assertNotEmpty($endpoints);
    $this->assertSame(VidyardProvider::FALLBACK_ENDPOINT, $endpoints[0]->getUrl());
  }

  /**
   * @covers ::get
   */
  public function testUnknownProviderThrows(): void {
    $inner = $this->createMock(ProviderRepositoryInterface::class);
    $inner->method('getAll')->willReturn([]);

    $this->expectException(\InvalidArgumentException::class);
    (new VidyardProvider($inner))->get('YouTube');
  }

}
