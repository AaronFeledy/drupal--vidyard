<?php

namespace Drupal\Tests\vidyard\Functional;

use Drupal\filter\Entity\FilterFormat;
use Drupal\media\Entity\Media;
use Drupal\node\Entity\Node;
use Drupal\Tests\BrowserTestBase;
use Drupal\Tests\media\Traits\MediaTypeCreationTrait;
use Drupal\Tests\node\Traits\ContentTypeCreationTrait;
use Drupal\user\Entity\Role;
use Drupal\user\RoleInterface;

/**
 * Locks the editor → visitor path: body media_embed, then anonymous GET.
 *
 * A real user on D11.4.5 Lando created a Vidyard media item from a
 * play.vidyard.com URL, embedded it in a Basic page body via Media Library
 * (core writes <drupal-media data-entity-type="media" data-entity-uuid="…">),
 * published the node, logged out, and loaded the node as anonymous. CI does
 * not drive CKEditor 5 — setting the body value + filter format is the
 * reliable equivalent. The contract is Drupal output (placeholder img +
 * vidyard/embed-v4), not Vidyard CDN hydration.
 *
 * The oEmbed HTTP layer is mocked by vidyard_test so this never calls
 * api.vidyard.com or play.vidyard.com for a response body.
 *
 * @group vidyard
 */
class VidyardAnonymousEmbedTest extends BrowserTestBase {

  use ContentTypeCreationTrait;
  use MediaTypeCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'filter',
    'media',
    'node',
    'vidyard',
    'vidyard_test',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->config('media.settings')->set('standalone_url', TRUE)->save();
    // parent::setUp() built media entity types and routes while
    // standalone_url was still FALSE. Rebuild so canonical media is the
    // view route (media.full) rather than the edit form.
    $this->container->get('entity_type.manager')->clearCachedDefinitions();
    $this->container->get('router.builder')->rebuild();
  }

  /**
   * Anonymous visitors see the v4 placeholder and library on an embedded node.
   */
  public function testAnonymousNodeEmbedRendersV4Placeholder(): void {
    $type = $this->createMediaType('vidyard', [
      'id' => 'vidyard',
      'label' => 'Vidyard',
    ]);
    $field_name = $type->getSource()->getSourceFieldDefinition($type)->getName();
    // media_embed defaults to view mode "default". Canonical media uses
    // "full". Set the formatter on both so a missing display cannot produce
    // a false fail.
    $this->enableResponsiveOembed($type->id(), $field_name);

    $media = Media::create([
      'bundle' => $type->id(),
      'name' => 'Visitor embed fixture',
      $field_name => 'https://play.vidyard.com/abc123xyz',
    ]);
    $media->save();

    FilterFormat::create([
      'format' => 'vidyard_embed',
      'name' => 'Vidyard embed',
      'filters' => [
        'media_embed' => [
          'status' => TRUE,
          'settings' => [
            'default_view_mode' => 'default',
            'allowed_view_modes' => [],
            'allowed_media_types' => [],
          ],
        ],
      ],
    ])->save();

    $this->createContentType(['type' => 'page', 'name' => 'Basic page']);

    $node = Node::create([
      'type' => 'page',
      'title' => 'Visitor page with Vidyard embed',
      'status' => 1,
      'body' => [
        'value' => '<p>Before embed.</p><drupal-media data-entity-type="media" data-entity-uuid="' . $media->uuid() . '"></drupal-media><p>After embed.</p>',
        'format' => 'vidyard_embed',
      ],
    ]);
    $node->save();

    Role::load(RoleInterface::ANONYMOUS_ID)
      ->grantPermission('access content')
      ->grantPermission('view media')
      ->grantPermission('use text format vidyard_embed')
      ->save();

    // Entities were created via the API (no CKEditor). GET as anonymous —
    // the same visitor request after logging out on Lando.
    $this->drupalGet('node/' . $node->id());

    $assert = $this->assertSession();
    $assert->statusCodeEquals(200);
    $assert->pageTextContains('Visitor page with Vidyard embed');
    $assert->pageTextContains('Before embed.');
    $assert->pageTextContains('After embed.');
    $assert->elementNotExists('css', 'form.user-login-form');
    $assert->elementExists('css', 'img.vidyard-player-embed[data-uuid="abc123xyz"][data-v="4"]');
    // embed-v4 is an external header script; Drupal prints the src, not the
    // library id. Do not fetch play.vidyard.com — the tag is the contract.
    $assert->elementExists('css', 'script[src="https://play.vidyard.com/embed/v4.js"]');
    $this->assertStringNotContainsString('user/login', $this->getSession()->getCurrentUrl());
  }

  /**
   * Enables the oEmbed formatter and vidyard_responsive on view modes.
   *
   * @param string $bundle
   *   The media type ID.
   * @param string $field_name
   *   The source field name.
   * @param string[] $view_modes
   *   View modes to configure. media_embed uses default; canonical uses full.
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
