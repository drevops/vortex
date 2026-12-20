<?php

/**
 * @file
 * Deploy functions called from drush deploy:hook.
 *
 * @see https://www.drush.org/latest/deploycommand/
 */

declare(strict_types=1);

use Drupal\Core\Config\Entity\ConfigEntityInterface;
use Drupal\drupal_helpers\Helper;
use Drupal\menu_link_content\MenuLinkContentInterface;
use Drupal\testmode\Testmode;

/**
 * Place counter block in the "content" region.
 *
 * @codeCoverageIgnore
 */
function the_force_demo_deploy_place_counter_block(): string {
  $block_storage = \Drupal::entityTypeManager()->getStorage('block');

  // Check if block already exists.
  $existing_block = $block_storage->load('the_force_demo_counter_block');
  if ($existing_block) {
    return 'Counter block already exists';
  }

  // Create block configuration.
  $block_config = [
    'id' => 'the_force_demo_counter_block',
    'theme' => \Drupal::config('system.theme')->get('default'),
    'region' => 'content',
    'weight' => 10,
    'plugin' => 'the_force_demo_counter_block',
    'settings' => [
      'id' => 'the_force_demo_counter_block',
      'label' => 'Counter Block',
      'label_display' => 'visible',
      'provider' => 'the_force_demo',
    ],
  ];

  // Create and save the block.
  $block = $block_storage->create($block_config);
  $block->save();

  return 'Counter block placed in the "content" region';
}

/**
 * Place counter block in the default Canvas page variant.
 *
 * @codeCoverageIgnore
 */
function the_force_demo_deploy_place_counter_block_in_canvas(): string {
  $entity_type_manager = \Drupal::entityTypeManager();

  // A Canvas page variant renders the page instead of the block layout of the
  // active theme, so a block placed only in block configuration never shows.
  if (!$entity_type_manager->hasDefinition('page_variant') || !$entity_type_manager->hasDefinition('component')) {
    return 'Canvas is not installed.';
  }

  $variant_id = \Drupal::config('canvas.settings')->get('default_page_variant');
  $variant = $variant_id ? $entity_type_manager->getStorage('page_variant')->load($variant_id) : NULL;
  $component = $entity_type_manager->getStorage('component')->load('block.the_force_demo_counter_block');

  if (!$variant instanceof ConfigEntityInterface || !$component instanceof ConfigEntityInterface) {
    return 'Canvas has no default page variant or counter block component.';
  }

  $tree = $variant->get('component_tree') ?? [];
  $page_content = NULL;

  foreach ($tree as $item) {
    if ($item['component_id'] === 'block.the_force_demo_counter_block') {
      return 'Counter block already exists in the Canvas page variant.';
    }

    if ($item['component_id'] === 'marker.page_content') {
      $page_content = $item;
    }
  }

  if ($page_content === NULL) {
    return 'Canvas page variant has no page content.';
  }

  $uuid = \Drupal::service('uuid')->generate();
  $tree[$uuid] = [
    'parent_uuid' => $page_content['parent_uuid'],
    'slot' => $page_content['slot'],
    'uuid' => $uuid,
    'component_id' => 'block.the_force_demo_counter_block',
    'component_version' => $component->get('active_version'),
    'inputs' => [
      'label' => 'Counter Block',
      'label_display' => 'visible',
    ],
  ];

  $variant->set('component_tree', $tree)->save();

  return 'Counter block placed in the Canvas page variant.';
}

/**
 * Create "Pages" menu link in the main navigation.
 *
 * Demonstrates using the drupal_helpers module to manage menu links
 * within deploy hooks.
 *
 * @codeCoverageIgnore
 */
function the_force_demo_deploy_create_pages_menu_link(): string {
  $existing = Helper::menu()->findItem('main', ['title' => 'Pages']);
  if ($existing instanceof MenuLinkContentInterface) {
    return 'Pages menu link already exists.';
  }

  Helper::menu()->createTree('main', [
    'Pages' => '/pages',
  ]);

  return 'Created "Pages" menu link in main navigation.';
}

/**
 * Configure testmode to filter the pages view.
 *
 * Registers the 'the_force_demo_pages' view with testmode so that only
 * content matching the [TEST] prefix appears during test runs.
 *
 * @codeCoverageIgnore
 */
function the_force_demo_deploy_configure_testmode(): string {
  $testmode = Testmode::getInstance();

  $views = $testmode->getNodeViews();
  if (!in_array('the_force_demo_pages', $views)) {
    $views[] = 'the_force_demo_pages';
    $testmode->setNodeViews($views);
  }

  return 'Configured testmode to filter the pages view.';
}
