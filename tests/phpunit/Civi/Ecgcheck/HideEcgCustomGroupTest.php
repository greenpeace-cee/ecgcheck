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

  /**
   * The selector matches core's markup of the email block: the custom group
   * renders as <details id="email_custom_<group id>_<block>"> inside
   * #crm-email-content.
   */
  public function testSelectorMatchesEmailBlock(): void {
    $emailId = $this->createEmail('block@example.org');
    $contactId = \Civi\Api4\Email::get(FALSE)->addWhere('id', '=', $emailId)->execute()->single()['contact_id'];
    $this->loginWithPermissions(['access CiviCRM', 'view all contacts', 'edit all contacts', 'access all custom data']);
    $_GET = $_REQUEST = ['cid' => $contactId];

    $page = new \CRM_Contact_Page_Inline_Email();
    ob_start();
    try {
      $page->run();
    }
    finally {
      $html = ob_get_clean();
    }

    $selector = $this->getSettings()['vars']['ecgcheck']['ecgCustomGroupSelector'];
    $this->assertSame(1, preg_match('/^#crm-email-content details\[id\^="([^"]+)"\]$/', $selector, $match));
    $this->assertMatchesRegularExpression('/<div id="crm-email-content".*<details id="' . preg_quote($match[1], '/') . '\d+"/s', $html);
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
