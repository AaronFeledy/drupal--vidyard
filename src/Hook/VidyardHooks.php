<?php

namespace Drupal\vidyard\Hook;

use Drupal\Core\Entity\Display\EntityViewDisplayInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Entity\FieldableEntityInterface;
use Drupal\Core\Field\FieldDefinitionInterface;
use Drupal\Core\Field\FieldItemInterface;
use Drupal\Core\Field\FormatterInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\media\MediaTypeInterface;
use Drupal\media\OEmbed\Provider;
use Drupal\vidyard\OEmbed\VidyardResourceFetcher;
use Drupal\vidyard\VidyardUuid;

/**
 * Hook implementations for Vidyard.
 */
class VidyardHooks {

  use StringTranslationTrait;

  /**
   * Constructs a VidyardHooks object.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entity_type_manager
   *   The entity type manager.
   */
  public function __construct(
    protected EntityTypeManagerInterface $entity_type_manager,
  ) {}

  /**
   * Implements hook_help().
   */
  #[Hook('help')]
  public function help($route_name, RouteMatchInterface $route_match): ?string {
    switch ($route_name) {
      case 'help.page.vidyard':
        $output = '';
        $output .= '<h3>' . $this->t('About') . '</h3>';
        $output .= '<p>' . $this->t('Adds a Vidyard media type and lists Vidyard as a provider on Remote Video so play.vidyard.com and hubs URLs can be stored as media.') . '</p>';
        $output .= '<h3>' . $this->t('Display') . '</h3>';
        $output .= '<p>' . $this->t("The core oEmbed iframe formatter still works. On Manage display, the oEmbed formatter can replace that iframe with Vidyard's v4 player placeholder (img.vidyard-player-embed) for Vidyard URLs.") . '</p>';
        return $output;

      default:
    }
    return NULL;
  }

  /**
   * Implements hook_oembed_resource_url_alter().
   *
   * Official oembed.com lists Vidyard at
   * https://api.vidyard.com/dashboard/v1.1/oembed with no {format} placeholder.
   * Core only substitutes a literal {format} token, so the resolved URL 406s
   * unless format=json is appended.
   */
  #[Hook('oembed_resource_url_alter')]
  public function oembedResourceUrlAlter(array &$parsed_url, Provider $provider): void {
    if ($provider->getName() !== 'Vidyard') {
      return;
    }
    VidyardResourceFetcher::alterResourceUrl($parsed_url);
  }

  /**
   * Implements hook_media_source_info_alter().
   */
  #[Hook('media_source_info_alter')]
  public function mediaSourceInfoAlter(array &$sources): void {
    // Add Vidyard as an available provider for the Remote Video media source.
    if (!in_array('Vidyard', $sources['oembed:video']['providers'] ?? [], TRUE)) {
      $sources['oembed:video']['providers'][] = 'Vidyard';
    }
  }

  /**
   * Implements hook_field_formatter_third_party_settings_form().
   */
  #[Hook('field_formatter_third_party_settings_form')]
  public function fieldFormatterThirdPartySettingsForm(
    FormatterInterface $plugin,
    FieldDefinitionInterface $field_definition,
    $view_mode,
    array $form,
    FormStateInterface $form_state,
  ): array {
    $element = [];

    if ($plugin->getPluginId() == 'oembed' && $this->fieldSourceIncludesVidyard($field_definition)) {
      $element = [
        'vidyard_responsive' => [
          '#type' => 'checkbox',
          '#title' => $this->t('Use Vidyard v4 player instead of the oEmbed iframe'),
          '#description' => $this->t("Replaces the core oEmbed iframe with Vidyard's v4 placeholder image for Vidyard URLs. Leave unchecked to keep the iframe."),
          '#default_value' => $plugin->getThirdPartySetting('vidyard', 'vidyard_responsive'),
        ],
      ];
    }
    return $element;
  }

  /**
   * Implements hook_field_formatter_settings_summary_alter().
   */
  #[Hook('field_formatter_settings_summary_alter')]
  public function fieldFormatterSettingsSummaryAlter(array &$summary, array $context): void {
    // Summarize the v4 player setting only when this field can use Vidyard.
    /** @var \Drupal\Core\Field\FormatterInterface $formatter */
    $formatter = $context['formatter'];
    $field_definition = $context['field_definition'] ?? NULL;
    if ($formatter->getPluginId() != 'oembed' || !$field_definition instanceof FieldDefinitionInterface) {
      return;
    }
    if (!$this->fieldSourceIncludesVidyard($field_definition)) {
      return;
    }
    if ($formatter->getThirdPartySetting('vidyard', 'vidyard_responsive')) {
      $summary[] = $this->t('Vidyard v4 player enabled (replaces oEmbed iframe).');
    }
  }

  /**
   * Implements hook_ENTITY_TYPE_view_alter() for media.
   */
  #[Hook('media_view_alter')]
  public function mediaViewAlter(array &$build, EntityInterface $entity, EntityViewDisplayInterface $display): void {
    if (!$entity instanceof FieldableEntityInterface) {
      return;
    }

    // Core sandboxes oEmbed HTML in an iframe. Vidyard's v4 player is a script
    // that upgrades a trusted img placeholder; we emit that ourselves so the
    // script is not trapped in the oEmbed iframe. Do not assume the formatter
    // left an html_tag iframe at $build[$name][$delta] — on 10.4+/11 the item
    // may be a nested theme wrapper, a lazy builder, or missing entirely if
    // resource fetch failed. Always rebuild from the source-field URL.
    foreach ($display->getComponents() as $name => $options) {
      if (empty($options['third_party_settings']['vidyard']['vidyard_responsive'])) {
        continue;
      }
      if (!$entity->hasField($name) || $entity->get($name)->isEmpty()) {
        continue;
      }

      $replacements = [];
      foreach ($entity->get($name) as $delta => $item) {
        $vidyard_id = $this->getId($this->fieldItemUrl($item));
        if ($vidyard_id) {
          $replacements[$delta] = $this->v4PlayerElement($vidyard_id);
        }
      }
      if (!$replacements) {
        continue;
      }

      // A field-level lazy builder cannot have children. Only expand it when
      // every item is a Vidyard URL; otherwise YouTube/Vimeo siblings would
      // disappear (2.x left non-Vidyard deltas as core's iframe).
      if (!isset($build[$name]) || !is_array($build[$name])) {
        $build[$name] = [];
      }
      $mixed = count($replacements) < $entity->get($name)->count();
      if ($mixed && isset($build[$name]['#lazy_builder'])) {
        continue;
      }

      $build['#attached']['library'][] = 'vidyard/embed-v4';
      unset(
        $build[$name]['#lazy_builder'],
        $build[$name]['#create_placeholder'],
        $build[$name]['#markup'],
        $build[$name]['#printed'],
      );
      foreach ($replacements as $delta => $element) {
        $build[$name][$delta] = $element;
      }
      break;
    }
  }

  /**
   * Builds the v4 img placeholder Vidyard's embed script replaces with a player.
   *
   * @param string $vidyard_id
   *   The Vidyard player UUID.
   *
   * @return array
   *   An html_tag render array.
   */
  protected function v4PlayerElement(string $vidyard_id): array {
    return [
      '#type' => 'html_tag',
      '#tag' => 'img',
      '#attributes' => [
        // @todo Use the local thumbnail image instead of play.vidyard.com.
        'src' => sprintf('https://play.vidyard.com/%s.jpg', $vidyard_id),
        'class' => ['vidyard-player-embed'],
        'data-uuid' => $vidyard_id,
        'data-v' => '4',
        'data-type' => 'inline',
        // @todo Make the preload attribute a formatter setting.
        'data-preload' => 'none',
      ],
    ];
  }

  /**
   * Whether this field's media source lists Vidyard as a provider.
   *
   * True for the Vidyard source and for Remote Video when Vidyard is on the
   * allow-list. Other oEmbed fields (YouTube-only Remote Video, etc.) skip
   * the v4 checkbox so the iframe formatter is unchanged.
   *
   * @param \Drupal\Core\Field\FieldDefinitionInterface $field_definition
   *   The field being formatted.
   *
   * @return bool
   *   TRUE if Vidyard URLs are valid for this field.
   */
  protected function fieldSourceIncludesVidyard(FieldDefinitionInterface $field_definition): bool {
    if ($field_definition->getTargetEntityTypeId() !== 'media') {
      return FALSE;
    }
    $bundle = $field_definition->getTargetBundle();
    if (!$bundle) {
      return FALSE;
    }
    $media_type = $this->entity_type_manager->getStorage('media_type')->load($bundle);
    if (!$media_type instanceof MediaTypeInterface) {
      return FALSE;
    }
    $source = $media_type->getSource();
    if ($source->getPluginId() === 'vidyard') {
      return TRUE;
    }
    if (method_exists($source, 'getProviders')) {
      return in_array('Vidyard', $source->getProviders(), TRUE);
    }
    return FALSE;
  }

  /**
   * Returns a raw URL from a source-field item.
   *
   * Prefer the stored uri/value properties used by string and link items.
   * The getString() method can be a label or empty after oEmbed processing.
   *
   * @param \Drupal\Core\Field\FieldItemInterface $item
   *   A field item.
   *
   * @return string
   *   A URL string, or empty if none can be read.
   */
  protected function fieldItemUrl(FieldItemInterface $item): string {
    foreach (['uri', 'value'] as $property) {
      $candidate = $item->{$property} ?? NULL;
      if (is_string($candidate) && $candidate !== '') {
        return $candidate;
      }
    }
    return (string) $item->getString();
  }

  /**
   * Get the Vidyard video ID from the video URL.
   *
   * @param string $url
   *   The URL for the Vidyard video.
   *
   * @return string|false
   *   The video id, or FALSE if an ID is not found.
   */
  protected function getId(string $url): string|false {
    return VidyardUuid::fromUrl($url) ?? FALSE;
  }

}
