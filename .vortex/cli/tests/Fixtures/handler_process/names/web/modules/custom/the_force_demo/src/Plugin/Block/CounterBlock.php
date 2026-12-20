<?php

declare(strict_types=1);

namespace Drupal\the_force_demo\Plugin\Block;

use Drupal\Core\Block\Attribute\Block;
use Drupal\Core\Block\BlockBase;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Provides a counter block with increment/decrement buttons.
 */
#[Block(
  id: 'the_force_demo_counter_block',
  admin_label: new TranslatableMarkup('Counter Block'),
  category: new TranslatableMarkup('YS Demo'),
)]
class CounterBlock extends BlockBase {

  /**
   * {@inheritdoc}
   *
   * @phpstan-ignore-next-line
   */
  public function build(): array {
    return [
      '#theme' => 'the_force_demo_counter_block',
      '#counter_value' => 0,
      '#attached' => [
        'library' => [
          'the_force_demo/counter',
        ],
      ],
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function getCacheMaxAge(): int {
    // This block should not be cached as it's interactive.
    return 0;
  }

}
