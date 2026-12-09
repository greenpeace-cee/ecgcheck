<?php

namespace Civi\Ecgcheck;

use Civi\Test\FormTrait;

/**
 * The settings form.
 *
 * @group headless
 */
class SettingsFormTest extends EcgcheckTestCase {

  use FormTrait;

  public function testSave(): void {
    $this->getTestForm(\CRM_Ecgcheck_Form_Settings::class, [
      'api_batch_size' => '50',
      'job_batch_size' => '200',
      'check_live_time' => '12',
      'api_key' => 'new-key',
    ])->processForm();

    $settings = \Civi::settings();
    $this->assertEquals(50, $settings->get('ecgcheck_api_batch_size'));
    $this->assertEquals(200, $settings->get('ecgcheck_job_batch_size'));
    $this->assertEquals(12, $settings->get('ecgcheck_check_live_time'));
    $this->assertSame('new-key', $settings->get('ecgcheck_api_key'));
  }

}
