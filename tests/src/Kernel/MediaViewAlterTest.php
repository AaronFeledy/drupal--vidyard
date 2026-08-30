<?php

namespace Drupal\Tests\vidyard\Kernel;

use Drupal\Core\Entity\Entity\EntityViewDisplay;
use Drupal\Core\Security\TrustedCallbackInterface;
use Drupal\media\Entity\Media;
use Drupal\Tests\media\Traits\MediaTypeCreationTrait;
use Drupal\KernelTests\KernelTestBase;
use Drupal\vidyard\Hook\VidyardHooks;

/**
 * Tests hook_media_view_alter() against 10.4+/11 oEmbed field builds.
 *
 * Core's oEmbed formatter still *intends* an html_tag iframe, but the field
 * item is often missing (ResourceException), a lazy builder, or a nested
 * theme element. The alter must rebuild the v4 img from the source URL.
 *
 * @group vidyard
 */
class MediaViewAlterTest extends KernelTestBase implements TrustedCallbackInterface {

  use MediaTypeCreationTrait;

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
    'vidyard',
    'vidyard_test',
  ];

  /**
   * Source field name for the Vidyard media type under test.
   *
   * @var string
   */
  protected $fieldName;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('file');
    $this->installEntitySchema('media');
    $this->installSchema('file', ['file_usage']);
    $this->installConfig(['system', 'field', 'file', 'image', 'media']);
  }

  /**
   * {@inheritdoc}
   */
  public static function trustedCallbacks() {
    return ['dummyLazyBuilder'];
  }

  /**
   * No-op lazy builder so phpstan accepts a trusted #lazy_builder callback.
   *
   * The alter only needs a lazy builder present so it can unset it.
   *
   * @return array
   *   An empty render array.
   */
  public static function dummyLazyBuilder(): array {
    return [];
  }

  /**
   * Replaces a field-level lazy builder with the v4 img placeholder.
   */
  public function testRewritesLazyBuilderField(): void {
    [$media, $display] = $this->createPlayerMediaAndDisplay();

    $build = [
      '#media' => $media,
      $this->fieldName => [
        '#lazy_builder' => [[static::class, 'dummyLazyBuilder'], []],
        '#create_placeholder' => TRUE,
      ],
    ];
    $this->invokeMediaViewAlter($build, $media, $display);

    $this->assertV4Placeholder($build[$this->fieldName][0]);
    $this->assertArrayNotHasKey('#lazy_builder', $build[$this->fieldName]);
    $this->assertContains('vidyard/embed-v4', $build['#attached']['library']);
  }

  /**
   * Emits the v4 img when the formatter left no children (failed fetch).
   */
  public function testEmitsPlaceholderWhenFormatterLeftNoChildren(): void {
    [$media, $display] = $this->createPlayerMediaAndDisplay();

    $build = [
      '#media' => $media,
      $this->fieldName => [],
    ];
    $this->invokeMediaViewAlter($build, $media, $display);

    $this->assertV4Placeholder($build[$this->fieldName][0]);
  }

  /**
   * Replaces a nested theme/iframe item instead of mutating missing #tag keys.
   */
  public function testReplacesNestedThemeElement(): void {
    [$media, $display] = $this->createPlayerMediaAndDisplay();

    $build = [
      '#media' => $media,
      $this->fieldName => [
        '#theme' => 'field',
        0 => [
          '#theme' => 'media_oembed_iframe',
          'iframe' => [
            '#type' => 'html_tag',
            '#tag' => 'iframe',
            '#attributes' => ['src' => 'https://example.com/media/oembed'],
          ],
        ],
      ],
    ];
    $this->invokeMediaViewAlter($build, $media, $display);

    $this->assertV4Placeholder($build[$this->fieldName][0]);
    $this->assertArrayNotHasKey('iframe', $build[$this->fieldName][0]);
  }

  /**
   * Leaves non-Vidyard deltas as the core oEmbed output.
   */
  public function testLeavesNonVidyardDeltas(): void {
    [$media, $display] = $this->createPlayerMediaAndDisplay();

    $youtube = [
      '#type' => 'html_tag',
      '#tag' => 'iframe',
      '#attributes' => ['src' => 'https://example.com/media/oembed?url=youtube'],
    ];
    $build = [
      '#media' => $media,
      $this->fieldName => [
        0 => [
          '#theme' => 'media_oembed_iframe',
          'iframe' => [
            '#type' => 'html_tag',
            '#tag' => 'iframe',
          ],
        ],
        1 => $youtube,
      ],
    ];
    $this->invokeMediaViewAlter($build, $media, $display);

    $this->assertV4Placeholder($build[$this->fieldName][0]);
    $this->assertSame($youtube, $build[$this->fieldName][1]);
  }

  /**
   * Canonical full mode falls back to the saved default display.
   *
   * If this failed, a hand-built default display would not be the one
   * hook_media_view_alter() sees on $media->toUrl().
   */
  public function testCollectRenderDisplayFullFallsBackToDefault(): void {
    [$media] = $this->createPlayerMediaAndDisplay();
    $this->assertNull(EntityViewDisplay::load('media.vidyard_player.full'));

    $collected = EntityViewDisplay::collectRenderDisplay($media, 'full');
    $component = $collected->getComponent($this->fieldName);
    $this->assertSame('oembed', $component['type']);
    $this->assertNotEmpty($component['third_party_settings']['vidyard']['vidyard_responsive'] ?? NULL);
  }

  /**
   * Creates a Vidyard media item with responsive embed enabled on display.
   *
   * @return array{0: \Drupal\media\Entity\Media, 1: \Drupal\Core\Entity\Entity\EntityViewDisplay}
   *   The media entity and its default view display.
   */
  protected function createPlayerMediaAndDisplay(): array {
    $media_type = $this->createMediaType('vidyard', [
      'id' => 'vidyard_player',
      'label' => 'Vidyard player',
    ]);
    $this->fieldName = $media_type->getSource()->getSourceFieldDefinition($media_type)->getName();

    $display = $this->container->get('entity_display.repository')
      ->getViewDisplay('media', 'vidyard_player', 'default');
    $display->setComponent($this->fieldName, [
      'type' => 'oembed',
      'label' => 'hidden',
      'third_party_settings' => [
        'vidyard' => [
          'vidyard_responsive' => TRUE,
        ],
      ],
    ]);
    $display->save();

    $media = Media::create([
      'bundle' => 'vidyard_player',
      'name' => 'Nested hubs fixture',
      $this->fieldName => 'https://acme.hubs.vidyard.com/watch/abc123XYZ',
    ]);
    $media->save();

    return [$media, $display];
  }

  /**
   * Invokes this module's media view alter implementation.
   *
   * @param array $build
   *   The media entity render array.
   * @param \Drupal\media\Entity\Media $media
   *   The media entity.
   * @param \Drupal\Core\Entity\Entity\EntityViewDisplay $display
   *   The view display.
   */
  protected function invokeMediaViewAlter(array &$build, Media $media, EntityViewDisplay $display): void {
    $this->container->get(VidyardHooks::class)->mediaViewAlter($build, $media, $display);
  }

  /**
   * Asserts a v4 player html_tag render array.
   *
   * @param array $element
   *   A render array.
   */
  protected function assertV4Placeholder(array $element): void {
    $this->assertSame('html_tag', $element['#type']);
    $this->assertSame('img', $element['#tag']);
    $this->assertContains('vidyard-player-embed', $element['#attributes']['class']);
    $this->assertSame('abc123XYZ', $element['#attributes']['data-uuid']);
    $this->assertSame('4', $element['#attributes']['data-v']);
    $this->assertSame('https://play.vidyard.com/abc123XYZ.jpg', $element['#attributes']['src']);
  }

}
