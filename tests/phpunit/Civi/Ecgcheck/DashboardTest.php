<?php

namespace Civi\Ecgcheck;

use Civi\Api4\Job;
use CRM_Core_DAO;

/**
 * The dashboard page, the settings route and the navigation item.
 *
 * @group headless
 */
class DashboardTest extends EcgcheckTestCase {

  private const DASHBOARD = 'civicrm/ecgcheck/dashboard';

  private const SETTINGS = 'civicrm/ecgcheck/settings';

  public function testDashboard(): void {
    $this->setCheckRow($this->createEmail('listed@example.org'), self::LISTED, 'NOW()');
    $this->createEmail('pending@example.org');
    $this->deleteCheckRow($this->createEmail('unchecked@example.org'));
    $total = (int) CRM_Core_DAO::singleValueQuery('SELECT COUNT(*) FROM civicrm_email');
    \Civi::settings()->set('ecgcheck_api_key', 'secret-key');
    $this->loginWithPermissions(['access CiviCRM', 'administer CiviCRM']);

    $html = $this->renderPage(self::DASHBOARD);

    foreach (['listed' => 1, 'pending' => 1, 'error' => 0, 'not_listed' => $total - 3, 'is_null' => 1] as $status => $count) {
      $percent = round($count * 100 / $total, 3);
      $this->assertMatchesRegularExpression(
        "#<td>$status</td>\\s*<td><b>$count</b> of $total</td>\\s*<td>$percent%</td>#",
        $html
      );
    }
    $jobId = Job::get(FALSE)->addWhere('name', '=', 'run_ecg_check_api_job')->execute()->single()['id'];
    $this->assertMatchesRegularExpression("#civicrm/admin/joblog[?&](amp;)?id=$jobId&#", $html);
    $this->assertStringContainsString('secret-key', $html);
  }

  public function testDashboardWithoutEmails(): void {
    CRM_Core_DAO::executeQuery('DELETE FROM civicrm_email');
    $this->loginWithPermissions(['access CiviCRM', 'administer CiviCRM']);

    $html = $this->renderPage(self::DASHBOARD);

    foreach (['listed', 'pending', 'error', 'not_listed', 'is_null'] as $status) {
      $this->assertMatchesRegularExpression("#<td>$status</td>\\s*<td><b>0</b> of 0</td>\\s*<td>0%</td>#", $html);
    }
  }

  /**
   * Pages and menu item need "administer CiviCRM".
   */
  public function testAdminAccess(): void {
    $items = \CRM_Core_Menu::items(TRUE);
    \CRM_Core_Menu::build($items);

    $this->loginWithPermissions(['access CiviCRM']);
    $this->assertFalse(\CRM_Core_Permission::checkMenuItem($items[self::DASHBOARD]));
    $this->assertFalse(\CRM_Core_Permission::checkMenuItem($items[self::SETTINGS]));
    $this->assertFalse(\CRM_Core_BAO_Navigation::checkPermission($this->findNavigationItem()));

    $this->loginWithPermissions(['access CiviCRM', 'administer CiviCRM']);
    $this->assertTrue(\CRM_Core_Permission::checkMenuItem($items[self::DASHBOARD]));
    $this->assertTrue(\CRM_Core_Permission::checkMenuItem($items[self::SETTINGS]));
    $this->assertTrue(\CRM_Core_BAO_Navigation::checkPermission($this->findNavigationItem()));
  }

  private function renderPage(string $path): string {
    $_GET = $_REQUEST = ['q' => $path, 'reset' => 1];
    $_SERVER['REQUEST_URI'] = '/' . $path . '?reset=1';
    ob_start();
    try {
      \CRM_Core_Invoke::invoke(explode('/', $path));
    }
    finally {
      $html = ob_get_clean();
    }
    return $html;
  }

  /**
   * The attributes of the dashboard's navigation item, as the menu bar
   * builds it.
   */
  private function findNavigationItem(): array {
    $menu = \CRM_Core_BAO_Navigation::buildNavigationTree();
    \CRM_Utils_Hook::navigationMenu($menu);
    \CRM_Core_BAO_Navigation::fixNavigationMenu($menu);
    $item = $this->searchNavigation($menu);
    $this->assertNotNull($item, 'navigation item');
    return $item;
  }

  private function searchNavigation(array $nodes): ?array {
    foreach ($nodes as $node) {
      if (strpos($node['attributes']['url'] ?? '', self::DASHBOARD) === 0) {
        return $node['attributes'];
      }
      $found = $this->searchNavigation($node['child'] ?? []);
      if ($found) {
        return $found;
      }
    }
    return NULL;
  }

}
