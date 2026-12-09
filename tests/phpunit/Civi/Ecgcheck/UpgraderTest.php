<?php

namespace Civi\Ecgcheck;

use Civi\Api4\Email;
use Civi\Api4\Managed;
use Civi\Api4\OptionValue;

/**
 * Upgrade steps.
 *
 * @group headless
 */
class UpgraderTest extends EcgcheckTestCase {

  /**
   * Core lists Email as a custom group target itself: the extension's own
   * cg_extend_objects value and its managed record are removed, and the custom
   * fields keep working.
   */
  public function testUpgrade2000RemovesEmailFromCustomGroupTargets(): void {
    $optionValueId = OptionValue::create(FALSE)
      ->addValue('option_group_id:name', 'cg_extend_objects')
      ->addValue('label', 'Email')
      ->addValue('value', 'Email')
      ->addValue('name', 'civicrm_email')
      ->execute()
      ->single()['id'];
    Managed::create(FALSE)
      ->addValue('module', 'ecgcheck')
      ->addValue('name', 'OptionValue_civicrm_email')
      ->addValue('entity_type', 'OptionValue')
      ->addValue('entity_id', $optionValueId)
      ->addValue('cleanup', 'never')
      ->execute();
    $emailId = $this->createEmail('upgrade@example.org');

    $this->assertTrue(\CRM_Extension_System::singleton()->getMapper()->getUpgrader('ecgcheck')->upgrade_2000());

    $this->assertCount(0, OptionValue::get(FALSE)
      ->addWhere('option_group_id:name', '=', 'cg_extend_objects')
      ->addWhere('value', '=', 'Email')
      ->execute());
    $this->assertCount(0, Managed::get(FALSE)
      ->addWhere('module', '=', 'ecgcheck')
      ->addWhere('name', '=', 'OptionValue_civicrm_email')
      ->execute());
    \Civi::cache('metadata')->clear();
    $this->assertSame('pending', Email::get(FALSE)
      ->addSelect('ecg_check.status:name')
      ->addWhere('id', '=', $emailId)
      ->execute()
      ->single()['ecg_check.status:name']);
  }

}
