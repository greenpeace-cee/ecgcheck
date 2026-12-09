<?php
use CRM_Ecgcheck_ExtensionUtil as E;

return [
  [
    'name' => 'SavedSearch_ECG_Check_Job',
    'entity' => 'SavedSearch',
    'cleanup' => 'unused',
    'update' => 'unmodified',
    'params' => [
      'version' => 4,
      'values' => [
        'name' => 'ECG_Check_Job',
        'label' => E::ts('ECG check: scheduled job'),
        'api_entity' => 'Job',
        'api_params' => [
          'version' => 4,
          'select' => [
            'name',
            'is_active',
            'run_frequency:label',
            'last_run',
          ],
          'where' => [
            [
              'name',
              '=',
              'run_ecg_check_api_job',
            ],
          ],
          'groupBy' => [],
          'orderBy' => [],
          'join' => [],
          'having' => [],
        ],
      ],
      'match' => ['name'],
    ],
  ],
  [
    'name' => 'SavedSearch_ECG_Check_Job_SearchDisplay_ECG_Check_Job_Table',
    'entity' => 'SearchDisplay',
    'cleanup' => 'unused',
    'update' => 'unmodified',
    'params' => [
      'version' => 4,
      'values' => [
        'name' => 'ECG_Check_Job_Table',
        'label' => E::ts('ECG check: scheduled job'),
        'saved_search_id.name' => 'ECG_Check_Job',
        'type' => 'table',
        'settings' => [
          'sort' => [],
          'limit' => 0,
          'pager' => FALSE,
          'columns' => [
            [
              'type' => 'field',
              'key' => 'is_active',
              'label' => E::ts('Enabled'),
              'sortable' => FALSE,
            ],
            [
              'type' => 'field',
              'key' => 'run_frequency:label',
              'label' => E::ts('Frequency'),
              'sortable' => FALSE,
            ],
            [
              'type' => 'field',
              'key' => 'last_run',
              'label' => E::ts('Last run'),
              'sortable' => FALSE,
            ],
            [
              'type' => 'links',
              'label' => '',
              'links' => [
                [
                  'path' => 'civicrm/admin/job/edit?action=update&id=[id]&reset=1',
                  'text' => E::ts('Edit'),
                  'icon' => 'fa-pencil',
                  'style' => 'default',
                  'target' => '',
                ],
                [
                  'path' => 'civicrm/admin/joblog?jid=[id]&reset=1#?job_id=[id]',
                  'text' => E::ts('Log'),
                  'icon' => 'fa-list-alt',
                  'style' => 'default',
                  'target' => '',
                ],
              ],
            ],
          ],
          'classes' => ['table'],
        ],
      ],
      'match' => [
        'saved_search_id',
        'name',
      ],
    ],
  ],
];
