<?php

namespace Civi\Ecgcheck;

use Civi\Test\FormTrait;

/**
 * The settings page (core's generic settings form).
 *
 * @group headless
 */
class SettingsPageTest extends EcgcheckTestCase {

  use FormTrait;

  private const PAGE = 'civicrm/admin/setting/ecgcheck';

  private const VALUES = [
    'ecgcheck_api_key' => 'new-key',
    'ecgcheck_api_batch_size' => '50',
    'ecgcheck_job_batch_size' => '200',
    'ecgcheck_check_live_time' => '12',
  ];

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
    $form = $this->getTestForm(\CRM_Admin_Form_Generic::class, ['ecgcheck_check_live_time' => $checkLiveTime] + self::VALUES, ['q' => self::PAGE])
      ->processForm();

    $this->assertSame([], $form->getValidationOutput());
    $settings = \Civi::settings();
    $this->assertSame('new-key', $settings->get('ecgcheck_api_key'));
    $this->assertSame(50, $settings->get('ecgcheck_api_batch_size'));
    $this->assertSame(200, $settings->get('ecgcheck_job_batch_size'));
    $this->assertSame($expected, $settings->get('ecgcheck_check_live_time'));
  }

  public function invalidProvider(): array {
    return [
      'negative hours' => ['ecgcheck_check_live_time', '-1'],
      'hours not a number' => ['ecgcheck_check_live_time', 'abc'],
      'API batch size 0' => ['ecgcheck_api_batch_size', '0'],
      'job batch size 0' => ['ecgcheck_job_batch_size', '0'],
    ];
  }

  /**
   * @dataProvider invalidProvider
   */
  public function testInvalid(string $setting, string $value): void {
    $form = $this->getTestForm(\CRM_Admin_Form_Generic::class, [$setting => $value] + self::VALUES, ['q' => self::PAGE])
      ->processForm(\Civi\Test\FormWrapper::VALIDATED);

    $this->assertSame([$setting], array_keys($form->getValidationOutput()));
  }

  /**
   * The page needs "administer ecgcheck" (or "administer CiviCRM"); the API
   * key is a password field.
   */
  public function testPage(): void {
    \Civi::settings()->set('ecgcheck_job_batch_size', 1234);
    $this->loginWithPermissions(['access CiviCRM', 'administer ecgcheck']);

    $html = $this->renderPage(self::PAGE);

    $this->assertMatchesRegularExpression('/<input[^>]+name="ecgcheck_job_batch_size"[^>]+value="1234"/', $html);
    $this->assertMatchesRegularExpression('/<input[^>]+type="password"[^>]+name="ecgcheck_api_key"|<input[^>]+name="ecgcheck_api_key"[^>]+type="password"/', $html);

    $this->loginWithPermissions(['access CiviCRM']);
    $items = \CRM_Core_Menu::items(TRUE);
    \CRM_Core_Menu::build($items);
    $this->assertFalse(\CRM_Core_Permission::checkMenuItem($items[self::PAGE]));
  }

}
