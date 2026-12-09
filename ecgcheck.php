<?php

require_once 'ecgcheck.civix.php';

/**
 * All hook documentation:
 * @link https://docs.civicrm.org/dev/en/latest/hooks/
 */

function ecgcheck_civicrm_config(&$config): void {
  _ecgcheck_civix_civicrm_config($config);
}

function ecgcheck_civicrm_install(): void {
  _ecgcheck_civix_civicrm_install();
}

function ecgcheck_civicrm_enable(): void {
  _ecgcheck_civix_civicrm_enable();
}
