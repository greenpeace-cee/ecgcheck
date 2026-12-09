<?php

namespace Civi\Ecgcheck;

use Civi\Api4\CustomGroup;

/**
 * The contact summary's email block hides the ECG custom group.
 *
 * @group headless
 */
class HideEcgCustomGroupTest extends EcgcheckTestCase {

  public function pageProvider(): array {
    return [
      'contact summary' => [\CRM_Contact_Page_View_Summary::class],
      'email block' => [\CRM_Contact_Page_Inline_Email::class],
    ];
  }

  /**
   * @dataProvider pageProvider
   */
  public function testContactPagesHideCustomGroup(string $pageClass): void {
    $groupId = CustomGroup::get(FALSE)
      ->addWhere('name', '=', 'ecg_check')
      ->execute()
      ->single()['id'];

    $page = new $pageClass();
    \CRM_Utils_Hook::pageRun($page);

    $this->assertSame(
      '#crm-email-content details[id^="email_custom_' . $groupId . '_"]',
      $this->getSettings()['vars']['ecgcheck']['ecgCustomGroupSelector'] ?? NULL
    );
    $this->assertContains(\CRM_Ecgcheck_ExtensionUtil::url('js/hide_ecg_custom_group.js'), $this->getHeaderScripts());
  }

  public function testOtherPagesAreIgnored(): void {
    $page = new \CRM_Contact_Page_View_Relationship();
    \CRM_Utils_Hook::pageRun($page);

    $this->assertArrayNotHasKey('ecgcheck', $this->getSettings()['vars'] ?? []);
    $this->assertNotContains(\CRM_Ecgcheck_ExtensionUtil::url('js/hide_ecg_custom_group.js'), $this->getHeaderScripts());
  }

  private function getSettings(): array {
    return \CRM_Core_Resources::singleton()->getSettings();
  }

  private function getHeaderScripts(): array {
    return array_column(\CRM_Core_Region::instance('page-header')->getAll(), 'scriptUrl');
  }

}
