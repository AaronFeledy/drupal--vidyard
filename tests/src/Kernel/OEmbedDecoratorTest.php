<?php

namespace Drupal\Tests\vidyard\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\media\OEmbed\ProviderRepositoryInterface;
use Drupal\media\OEmbed\ResourceFetcherInterface;
use Drupal\vidyard\OEmbed\VidyardProvider;
use Drupal\vidyard\OEmbed\VidyardResourceFetcher;
use Drupal\vidyard_test\MockOembedMiddleware;

/**
 * Tests composed oEmbed decorators on a Drupal 10.4+ / 11 Media container.
 *
 * @group vidyard
 */
class OEmbedDecoratorTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'field',
    'file',
    'image',
    'media',
    'system',
    'user',
    'views',
    'vidyard',
    'vidyard_test',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installConfig(['system', 'field', 'file', 'image', 'media']);
  }

  /**
   * Decorated services must instantiate (no ResourceFetcher ArgumentCountError).
   */
  public function testDecoratedServicesConstruct(): void {
    $fetcher = $this->container->get('media.oembed.resource_fetcher');
    $this->assertInstanceOf(ResourceFetcherInterface::class, $fetcher);
    $this->assertInstanceOf(VidyardResourceFetcher::class, $fetcher);

    $providers = $this->container->get('media.oembed.provider_repository');
    $this->assertInstanceOf(ProviderRepositoryInterface::class, $providers);
    $this->assertInstanceOf(VidyardProvider::class, $providers);
  }

  /**
   * Synthesizes a play.vidyard.com thumbnail when oEmbed omits thumbnail_url.
   */
  public function testSynthesizesMissingThumbnail(): void {
    $this->setOfficialProviderInRegistry(TRUE);

    $fetcher = $this->container->get('media.oembed.resource_fetcher');
    $resource = $fetcher->fetchResource(
      'https://api.vidyard.com/dashboard/v1.1/oembed?url=https://play.vidyard.com/abc123XYZ',
    );

    $this->assertSame('https://play.vidyard.com/abc123XYZ.jpg', $resource->getThumbnailUrl()->getUri());
    $this->assertSame(480, $resource->getThumbnailWidth());
    $this->assertSame(270, $resource->getThumbnailHeight());
    $this->assertSame('Vidyard test video', $resource->getTitle());
  }

  /**
   * Leaves the official oembed.com Vidyard provider in place.
   */
  public function testDoesNotShadowOfficialProvider(): void {
    $this->setOfficialProviderInRegistry(TRUE);

    $provider = $this->container->get('media.oembed.provider_repository')->get('Vidyard');
    $this->assertSame(MockOembedMiddleware::OFFICIAL_PROVIDER_URL, $provider->getUrl());
  }

  /**
   * Injects the v1.1 endpoint only when the remote registry omits Vidyard.
   */
  public function testInjectsFallbackWhenRegistryOmitsVidyard(): void {
    $this->setOfficialProviderInRegistry(FALSE);

    $provider = $this->container->get('media.oembed.provider_repository')->get('Vidyard');
    $this->assertSame('https://vidyard.com', $provider->getUrl());
    $this->assertSame(VidyardProvider::FALLBACK_ENDPOINT, $provider->getEndpoints()[0]->getUrl());
  }

  /**
   * Configures the mock registry and drops cached provider data.
   */
  protected function setOfficialProviderInRegistry(bool $present): void {
    $this->container->get('state')->set('vidyard_test.include_official_vidyard', $present);
    $this->container->get('keyvalue')->get('media')->delete('oembed_providers');
  }

}
