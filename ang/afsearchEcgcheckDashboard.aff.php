<?php
use CRM_Ecgcheck_ExtensionUtil as E;

return [
  'type' => 'search',
  'title' => E::ts('ECG email check dashboard'),
  'icon' => 'fa-envelope',
  'server_route' => 'civicrm/ecgcheck/dashboard',
  'permission' => [
    'administer CiviCRM',
  ],
];
