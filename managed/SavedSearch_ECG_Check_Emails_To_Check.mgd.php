<?php
use CRM_Ecgcheck_ExtensionUtil as E;

return [
  [
    'name' => 'SavedSearch_ECG_Check_Emails_To_Check',
    'entity' => 'SavedSearch',
    'cleanup' => 'unused',
    'update' => 'unmodified',
    'params' => [
      'version' => 4,
      'values' => [
        'name' => 'ECG_Check_Emails_To_Check',
        'label' => E::ts('ECG check: pending and failed emails'),
        'api_entity' => 'Email',
        'api_params' => [
          'version' => 4,
          'select' => [
            'email',
            'contact_id.display_name',
            'ecg_check.status',
            'ecg_check.status:label',
            'ecg_check.last_check',
          ],
          'where' => [
            [
              'ecg_check.status:name',
              'IN',
              ['pending', 'error'],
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
    'name' => 'SavedSearch_ECG_Check_Emails_To_Check_SearchDisplay_ECG_Check_Emails_To_Check_Table',
    'entity' => 'SearchDisplay',
    'cleanup' => 'unused',
    'update' => 'unmodified',
    'params' => [
      'version' => 4,
      'values' => [
        'name' => 'ECG_Check_Emails_To_Check_Table',
        'label' => E::ts('ECG check: pending and failed emails'),
        'saved_search_id.name' => 'ECG_Check_Emails_To_Check',
        'type' => 'table',
        'settings' => [
          'sort' => [
            [
              'ecg_check.status',
              'DESC',
            ],
            ['id', 'ASC'],
          ],
          'limit' => 50,
          'pager' => [
            'show_count' => TRUE,
          ],
          'placeholder' => 5,
          'noResultsText' => 'No pending or failed emails.',
          'columns' => [
            [
              'type' => 'field',
              'key' => 'email',
              'label' => E::ts('Email'),
              'sortable' => TRUE,
            ],
            [
              'type' => 'field',
              'key' => 'contact_id.display_name',
              'label' => E::ts('Contact'),
              'sortable' => TRUE,
              'link' => [
                'path' => '',
                'entity' => 'Contact',
                'action' => 'view',
                'join' => 'contact_id',
                'target' => '',
              ],
            ],
            [
              'type' => 'field',
              'key' => 'ecg_check.status:label',
              'label' => E::ts('Status'),
              'sortable' => TRUE,
            ],
            [
              'type' => 'field',
              'key' => 'ecg_check.last_check',
              'label' => E::ts('Last check'),
              'sortable' => TRUE,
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
