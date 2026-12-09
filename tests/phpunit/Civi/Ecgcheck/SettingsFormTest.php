<?php

namespace Civi\Ecgcheck;

use Civi\Test\FormTrait;
use Civi\Test\FormWrapper;

/**
 * The settings form.
 *
 * @group headless
 */
class SettingsFormTest extends EcgcheckTestCase {

  use FormTrait;

  public function checkLiveTimeProvider(): array {
    return [
      '12 hours' => ['12', 12],
      '0 hours: checked emails are never checked again' => ['0', 0],
    ];
  }

  /**
   * @dataProvider checkLiveTimeProvider
   */
  public function testSave(string $checkLiveTime, int $expected): void {
    \Civi::settings()->set('ecgcheck_check_live_time', 6);

    $wrapper = $this->validateForm($checkLiveTime);
    $this->assertSame([], $this->getForm($wrapper)->_errors);
    $wrapper->postProcess();

    $settings = \Civi::settings();
    $this->assertEquals(50, $settings->get('ecgcheck_api_batch_size'));
    $this->assertEquals(200, $settings->get('ecgcheck_job_batch_size'));
    $this->assertEquals($expected, $settings->get('ecgcheck_check_live_time'));
    $this->assertSame('new-key', $settings->get('ecgcheck_api_key'));
  }

  public function invalidCheckLiveTimeProvider(): array {
    return [
      'negative' => ['-1'],
      'not a number' => ['abc'],
    ];
  }

  /**
   * @dataProvider invalidCheckLiveTimeProvider
   */
  public function testInvalidCheckLiveTime(string $checkLiveTime): void {
    $wrapper = $this->validateForm($checkLiveTime);

    $this->assertNotEmpty($this->getForm($wrapper)->getElementError('check_live_time'));
  }

  private function validateForm(string $checkLiveTime): FormWrapper {
    return $this->getTestForm(\CRM_Ecgcheck_Form_Settings::class, [
      'api_batch_size' => '50',
      'job_batch_size' => '200',
      'check_live_time' => $checkLiveTime,
      'api_key' => 'new-key',
    ])->processForm(FormWrapper::VALIDATED);
  }

  /**
   * The form object, for its validation errors (5.69's FormWrapper has no
   * getter for them).
   */
  private function getForm(FormWrapper $wrapper): \CRM_Ecgcheck_Form_Settings {
    return \Closure::bind(function () {
      return $this->form;
    }, $wrapper, FormWrapper::class)();
  }

}
