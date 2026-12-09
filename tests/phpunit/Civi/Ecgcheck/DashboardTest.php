<?php

namespace Civi\Ecgcheck;

use Civi\API\Exception\UnauthorizedException;
use Civi\Api4\Job;
use Civi\Api4\SearchDisplay;
use CRM_Core_DAO;

/**
 * The dashboard (a FormBuilder page with SearchKit displays) and its menu
 * item.
 *
 * @group headless
 */
class DashboardTest extends EcgcheckTestCase {

  private const DASHBOARD = 'civicrm/ecgcheck/dashboard';

  private const ADMIN = ['access CiviCRM', 'administer CiviCRM'];

  public function testStatusCounts(): void {
    $this->setCheckRow($this->createEmail('listed@example.org'), self::LISTED, 'NOW()');
    $this->createEmail('pending@example.org');
    $this->deleteCheckRow($this->createEmail('unchecked@example.org'));
    $expected = [];
    $dao = CRM_Core_DAO::executeQuery('SELECT c.status, COUNT(*) AS count FROM civicrm_email e LEFT JOIN ' . self::TABLE . ' c ON c.entity_id = e.id GROUP BY c.status');
    while ($dao->fetch()) {
      $expected[(int) $dao->status] = (int) $dao->count;
    }
    $this->loginWithPermissions(self::ADMIN);

    $rows = $this->runDisplay('ECG_Check_Status_Counts', 'ECG_Check_Status_Counts_Table');
    $tally = $this->runDisplay('ECG_Check_Status_Counts', 'ECG_Check_Status_Counts_Table', 'tally');

    $counts = [];
    foreach ($rows as $row) {
      $counts[(int) $row['data']['ecg_check.status']] = (int) $row['data']['COUNT_id'];
    }
    ksort($counts);
    ksort($expected);
    $this->assertSame($expected, $counts);
    $this->assertSame([1, 1, 1], [$counts[0], $counts[self::PENDING], $counts[self::LISTED]]);
    $this->assertEquals(array_sum($expected), $tally[0]['COUNT_id']);
  }

  public function testEmailsToCheck(): void {
    $pending = $this->createEmail('pending@example.org');
    $error = $this->createEmail('error@example.org');
    $this->setCheckRow($error, self::ERROR, 'NOW()');
    $this->setCheckRow($this->createEmail('listed@example.org'), self::LISTED, 'NOW()');
    $this->loginWithPermissions(self::ADMIN);

    $rows = $this->runDisplay('ECG_Check_Emails_To_Check', 'ECG_Check_Emails_To_Check_Table');

    $ids = array_map(function ($row) {
      return $row['key'];
    }, $rows);
    sort($ids);
    $this->assertSame([$pending, $error], $ids);
  }

  public function testJob(): void {
    $jobId = Job::get(FALSE)->addWhere('name', '=', 'run_ecg_check_api_job')->execute()->single()['id'];
    $this->loginWithPermissions(self::ADMIN);

    $rows = $this->runDisplay('ECG_Check_Job', 'ECG_Check_Job_Table');

    $this->assertCount(1, $rows);
    $urls = array_column(end($rows[0]['columns'])['links'], 'url');
    $this->assertMatchesRegularExpression("#civicrm/admin/job/edit.*[?&]id=$jobId&#", $urls[0]);
    $this->assertMatchesRegularExpression("#civicrm/admin/joblog.*[?&]jid=$jobId&.*\\#\\?job_id=$jobId$#", $urls[1]);
  }

  /**
   * The page, its displays and its menu item need "administer CiviCRM". The
   * email displays bypass ACLs, so only the page's permission protects them.
   */
  public function testAdminAccess(): void {
    $items = \CRM_Core_Menu::items(TRUE);
    \CRM_Core_Menu::build($items);

    $this->loginWithPermissions(['access CiviCRM']);
    $this->assertFalse(\CRM_Core_Permission::checkMenuItem($items[self::DASHBOARD]));
    $this->assertFalse(\CRM_Core_BAO_Navigation::checkPermission($this->findNavigationItem()));
    foreach (['ECG_Check_Status_Counts', 'ECG_Check_Emails_To_Check', 'ECG_Check_Job'] as $search) {
      try {
        $this->runDisplay($search, $search . '_Table');
        $this->fail("$search ran without permission");
      }
      catch (UnauthorizedException $e) {
      }
    }

    $this->loginWithPermissions(self::ADMIN);
    $this->assertTrue(\CRM_Core_Permission::checkMenuItem($items[self::DASHBOARD]));
    $this->assertTrue(\CRM_Core_BAO_Navigation::checkPermission($this->findNavigationItem()));
  }

  /**
   * Runs a display as the dashboard does, with permission checks.
   */
  private function runDisplay(string $search, string $display, string $return = 'page:1'): array {
    return (array) SearchDisplay::run()
      ->setSavedSearch($search)
      ->setDisplay($display)
      ->setAfform('afsearchEcgcheckDashboard')
      ->setReturn($return)
      ->execute();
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
