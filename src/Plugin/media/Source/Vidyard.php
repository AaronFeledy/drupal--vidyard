<?php

namespace Drupal\vidyard\Plugin\media\Source;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\media\Attribute\OEmbedMediaSource;
use Drupal\media\Plugin\media\Source\OEmbed;

/**
 * Media source for Vidyard videos.
 */
#[OEmbedMediaSource(
  id: 'vidyard',
  label: new TranslatableMarkup('Vidyard video'),
  description: new TranslatableMarkup('Use a video from Vidyard video platform.'),
  allowed_field_types: ['string'],
  default_thumbnail_filename: 'video.png',
  providers: ['Vidyard'],
)]
class Vidyard extends OEmbed {
}
