<?php
use CRM_Ecgcheck_ExtensionUtil as E;

return [
  [
    'name' => 'Navigation_civicrm_ecgcheck_dashboard',
    'entity' => 'Navigation',
    'cleanup' => 'always',
    'update' => 'unmodified',
    'params' => [
      'version' => 4,
      'values' => [
        'label' => E::ts('ECG email check dashboard'),
        'name' => 'civicrm_ecgcheck_dashboard',
        'url' => 'civicrm/ecgcheck/dashboard',
        'icon' => 'crm-i fa-envelope',
        'permission' => 'administer CiviCRM',
        'permission_operator' => '',
        'parent_id.name' => 'System Settings',
        'is_active' => TRUE,
        'domain_id' => 'current_domain',
      ],
      'match' => ['domain_id', 'name'],
    ],
  ],
];
