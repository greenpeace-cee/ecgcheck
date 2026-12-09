<?php

use Civi\Api4\Managed;
use Civi\Api4\OptionValue;

class CRM_Ecgcheck_Upgrader extends CRM_Extension_Upgrader_Base {

  /**
   * Remove Email from the extension's custom group targets: core lists it
   * itself since CiviCRM 6.3. The managed record goes too, as its cleanup
   * policy "never" would keep it.
   */
  public function upgrade_2000(): bool {
    OptionValue::delete(FALSE)
      ->addWhere('option_group_id:name', '=', 'cg_extend_objects')
      ->addWhere('name', '=', 'civicrm_email')
      ->addWhere('value', '=', 'Email')
      ->execute();
    Managed::delete(FALSE)
      ->addWhere('module', '=', 'ecgcheck')
      ->addWhere('name', '=', 'OptionValue_civicrm_email')
      ->execute();
    return TRUE;
  }

}
