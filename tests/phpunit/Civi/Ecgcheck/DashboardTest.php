<?php

namespace Civi\Ecgcheck;

/**
 * Access to the pages and the navigation item.
 *
 * @group headless
 */
class DashboardTest extends EcgcheckTestCase {

  private const DASHBOARD = 'civicrm/ecgcheck/dashboard';

  private const SETTINGS = 'civicrm/ecgcheck/settings';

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
