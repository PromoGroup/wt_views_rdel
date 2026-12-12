<?php

/**
 * Implements hook_views_data_alter().
 */
function wt_views_rdel_views_data_alter(array &$data) {
  $data['views']['wt_views_rdel_filtered'] = [
    'title' => 'Records Delete Filtered (wt)',
    'help' => 'Provides Records Delete functionality.',
    'area' => [
      'id' => 'wt_views_rdel_filtered',
    ],
  ];
  $data['views']['wt_views_rdel_checkbox'] = [
    'title' => 'Records Delete Checkbox (wt)',
    'help' => 'Provides Records Delete Checkbox functionality.',
    'area' => [ 'id' => 'wt_views_rdel_checkbox', ],
  ];
}