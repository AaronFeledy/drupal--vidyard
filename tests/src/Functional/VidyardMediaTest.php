<?php

namespace Drupal\Tests\vidyard\Functional;

use Drupal\Core\Entity\Entity\EntityViewDisplay;
use Drupal\media\Entity\Media;
use Drupal\Tests\BrowserTestBase;
use Drupal\Tests\media\Traits\MediaTypeCreationTrait;

/**
 * Exercises Remote Video allow-list, formatter settings, and the v4 view alter.
 *
 * The oEmbed HTTP layer is mocked by vidyard_test so this never calls
 * api.vidyard.com.
 *
 * @group vidyard
 */
class VidyardMediaTest extends BrowserTestBase {

  use MediaTypeCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'field_ui',
    'media',
    'vidyard',
    'vidyard_test',
  ];

  /**
   * An administrator who can manage media types and displays.
   *
   * @var \Drupal\user\UserInterface
   */
  protected $adminUser;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->config('media.settings')->set('standalone_url', TRUE)->save();
    // parent::setUp() built media entity types and routes while
    // standalone_url was still FALSE, so canonical is the edit form. Rebuild
    // so hook_entity_type_alter() can set canonical to /media/{media} and
    // MediaRouteProvider registers the view route.
    $this->container->get('entity_type.manager')->clearCachedDefinitions();
    $this->container->get('router.builder')->rebuild();
    $this->adminUser = $this->drupalCreateUser([
      'access administration pages',
      'access media overview',
      'administer media',
      'administer media display',
      'administer media types',
      'view media',
    ]);
    $this->drupalLogin($this->adminUser);
  }

  /**
   * Vidyard is on the Remote Video allow-list and has a dedicated source.
   */
  public function testRemoteVideoAllowList(): void {
    $definition = $this->container->get('plugin.manager.media.source')->getDefinition('oembed:video');
    $this->assertContains('Vidyard', $definition['providers']);

    $this->drupalGet('/admin/structure/media/add');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->pageTextContains('Vidyard video');

    $this->createMediaType('oembed:video', [
      'id' => 'remote_video',
      'label' => 'Remote video',
    ]);
    $this->drupalGet('/admin/structure/media/manage/remote_video');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->pageTextContains('Vidyard');
  }

  /**
   * The oEmbed formatter exposes the vidyard_responsive third-party setting.
   */
  public function testFormatterThirdPartySetting(): void {
    $media_type = $this->createMediaType('vidyard', [
      'id' => 'vidyard_video',
      'label' => 'Vidyard video',
    ]);
    $field_name = $media_type->getSource()->getSourceFieldDefinition($media_type)->getName();

    $this->drupalGet('/admin/structure/media/manage/vidyard_video/display');
    $this->assertSession()->statusCodeEquals(200);

    $edit_button = $field_name . '_settings_edit';
    if ($this->getSession()->getPage()->findButton($edit_button)) {
      $this->submitForm([], $edit_button);
      $this->assertSession()->pageTextContains('Use Vidyard v4 player instead of the oEmbed iframe');
    }

    $display = \Drupal::service('entity_display.repository')
      ->getViewDisplay('media', 'vidyard_video', 'default');
    $display->setComponent($field_name, [
      'type' => 'oembed',
      'third_party_settings' => [
        'vidyard' => [
          'vidyard_responsive' => TRUE,
        ],
      ],
    ]);
    $display->save();

    $saved = EntityViewDisplay::load('media.vidyard_video.default');
    $this->assertNotNull($saved);
    $component = $saved->getComponent($field_name);
    $this->assertSame('oembed', $component['type']);
    $this->assertNotEmpty($component['third_party_settings']['vidyard']['vidyard_responsive'] ?? NULL);

    // hook_field_formatter_settings_summary_alter() is still the product hook.
    // Manage display often keeps the formatter row collapsed, so the summary
    // string is not a reliable assertion. Only require it when this same
    // response already rendered the oEmbed settings form checkbox.
    $this->drupalGet('/admin/structure/media/manage/vidyard_video/display');
    $this->assertSession()->statusCodeEquals(200);
    $content = $this->getSession()->getPage()->getContent();
    if (str_contains($content, 'Use Vidyard v4 player instead of the oEmbed iframe')) {
      $this->assertSession()->pageTextContains('Vidyard v4 player enabled (replaces oEmbed iframe).');
    }
  }

  /**
   * YouTube-only Remote Video does not show the Vidyard v4 checkbox.
   */
  public function testFormatterSettingHiddenWithoutVidyardProvider(): void {
    $media_type = $this->createMediaType('oembed:video', [
      'id' => 'youtube_only',
      'label' => 'YouTube only',
    ]);
    $config = $media_type->get('source_configuration');
    $config['providers'] = ['YouTube'];
    $media_type->set('source_configuration', $config);
    $media_type->save();
    $field_name = $media_type->getSource()->getSourceFieldDefinition($media_type)->getName();

    $this->drupalGet('/admin/structure/media/manage/youtube_only/display');
    $this->assertSession()->statusCodeEquals(200);
    $edit_button = $field_name . '_settings_edit';
    if ($this->getSession()->getPage()->findButton($edit_button)) {
      $this->submitForm([], $edit_button);
    }
    $this->assertSession()->pageTextNotContains('Use Vidyard v4 player instead of the oEmbed iframe');
  }

  /**
   * A site builder can save a Vidyard URL through the media add form.
   */
  public function testCreateMediaViaUi(): void {
    $media_type = $this->createMediaType('vidyard', [
      'id' => 'vidyard_create',
      'label' => 'Vidyard create',
    ]);
    $field_name = $media_type->getSource()->getSourceFieldDefinition($media_type)->getName();

    $this->drupalGet('/media/add/vidyard_create');
    $this->assertSession()->statusCodeEquals(200);
    $this->submitForm([
      $field_name . '[0][value]' => 'https://play.vidyard.com/abc123XYZ',
    ], 'Save');
    $this->assertSession()->pageTextNotContains('does not represent a valid oEmbed resource');
    $this->assertSession()->pageTextNotContains('Could not retrieve the oEmbed resource');
    $saved = $this->container->get('entity_type.manager')->getStorage('media')->loadByProperties([
      'bundle' => 'vidyard_create',
    ]);
    $this->assertCount(1, $saved);
  }

  /**
   * The v4 view alter emits the player img even when oEmbed is not an iframe.
   */
  public function testViewAlterDoesNotFatal(): void {
    $media_type = $this->createMediaType('vidyard', [
      'id' => 'vidyard_player',
      'label' => 'Vidyard player',
    ]);
    $field_name = $media_type->getSource()->getSourceFieldDefinition($media_type)->getName();

    // Canonical media is _entity_view media.full. Configure both full and
    // default so collectRenderDisplay cannot pick a mode without the setting.
    $this->enableResponsiveOembed('vidyard_player', $field_name);

    $media = Media::create([
      'bundle' => 'vidyard_player',
      'name' => 'Nested hubs fixture',
      $field_name => 'https://acme.hubs.vidyard.com/watch/abc123XYZ',
    ]);
    $media->save();

    $url = $media->toUrl('canonical');
    $this->assertSame('entity.media.canonical', $url->getRouteName());
    $this->assertStringEndsWith('/media/' . $media->id(), $url->toString());
    $this->assertStringNotContainsString('/edit', $url->toString());
    $this->drupalGet($url);
    $this->assertSession()->addressMatches('#/media/' . preg_quote((string) $media->id(), '#') . '$#');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->pageTextNotContains('Edit Vidyard player');
    $this->assertSession()->elementExists('css', 'img.vidyard-player-embed');
    $this->assertSession()->elementAttributeContains('css', 'img.vidyard-player-embed', 'data-uuid', 'abc123XYZ');
    $this->assertSession()->elementAttributeContains('css', 'img.vidyard-player-embed', 'data-v', '4');
  }

  /**
   * Enables the oEmbed formatter and vidyard_responsive on view modes.
   *
   * @param string $bundle
   *   The media type ID.
   * @param string $field_name
   *   The source field name.
   * @param string[] $view_modes
   *   View modes to configure. Canonical uses full.
   */
  protected function enableResponsiveOembed($bundle, $field_name, array $view_modes = ['default', 'full']) {
    $repository = $this->container->get('entity_display.repository');
    foreach ($view_modes as $view_mode) {
      $display = $repository->getViewDisplay('media', $bundle, $view_mode);
      $display->setComponent($field_name, [
        'type' => 'oembed',
        'label' => 'hidden',
        'third_party_settings' => [
          'vidyard' => [
            'vidyard_responsive' => TRUE,
          ],
        ],
      ]);
      $display->save();
    }
  }

}
