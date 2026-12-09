<?php
use CRM_Ecgcheck_ExtensionUtil as E;

return [
  [
    'name' => 'SavedSearch_ECG_Check_Status_Counts',
    'entity' => 'SavedSearch',
    'cleanup' => 'unused',
    'update' => 'unmodified',
    'params' => [
      'version' => 4,
      'values' => [
        'name' => 'ECG_Check_Status_Counts',
        'label' => E::ts('ECG check: emails per status'),
        'api_entity' => 'Email',
        'api_params' => [
          'version' => 4,
          'select' => [
            'ecg_check.status',
            'ecg_check.status:label',
            'COUNT(id) AS COUNT_id',
          ],
          'where' => [],
          'groupBy' => [
            'ecg_check.status',
          ],
          'orderBy' => [],
          'join' => [],
          'having' => [],
        ],
      ],
      'match' => ['name'],
    ],
  ],
  [
    'name' => 'SavedSearch_ECG_Check_Status_Counts_SearchDisplay_ECG_Check_Status_Counts_Table',
    'entity' => 'SearchDisplay',
    'cleanup' => 'unused',
    'update' => 'unmodified',
    'params' => [
      'version' => 4,
      'values' => [
        'name' => 'ECG_Check_Status_Counts_Table',
        'label' => E::ts('ECG check: emails per status'),
        'saved_search_id.name' => 'ECG_Check_Status_Counts',
        'type' => 'table',
        'settings' => [
          'sort' => [
            [
              'ecg_check.status',
              'ASC',
            ],
          ],
          'limit' => 0,
          'pager' => FALSE,
          'tally' => [
            'label' => E::ts('Total'),
          ],
          'columns' => [
            [
              'type' => 'field',
              'key' => 'ecg_check.status:label',
              'label' => E::ts('Status'),
              'empty_value' => 'Not checked',
              'sortable' => FALSE,
            ],
            [
              'type' => 'field',
              'key' => 'COUNT_id',
              'label' => E::ts('Emails'),
              'sortable' => FALSE,
              'tally' => [
                'fn' => 'SUM',
              ],
            ],
          ],
          'classes' => ['table', 'table-striped'],
        ],
        'acl_bypass' => TRUE,
      ],
      'match' => [
        'saved_search_id',
        'name',
      ],
    ],
  ],
];
