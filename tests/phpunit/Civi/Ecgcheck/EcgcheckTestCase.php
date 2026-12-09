<?php

namespace Civi\Ecgcheck;

use Civi\Api4\Action\Email\RunEcgCheckApi;
use Civi\Api4\Contact;
use Civi\Api4\Email;
use Civi\Test\HeadlessInterface;
use Civi\Test\TransactionalInterface;
use CRM_Core_DAO;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use PHPUnit\Framework\TestCase;

/**
 * Base class: installs the extension and has helpers for emails and their
 * ECG check rows.
 *
 * @group headless
 */
abstract class EcgcheckTestCase extends TestCase implements HeadlessInterface, TransactionalInterface {

  protected const TABLE = 'civicrm_value_ecg_check';

  protected const PENDING = 1;

  protected const ERROR = 2;

  protected const LISTED = 3;

  protected const NOT_LISTED = 4;

  public function setUpHeadless() {
    return \Civi\Test::headless()
      ->installMe(__DIR__)
      ->apply();
  }

  public function setUp(): void {
    parent::setUp();
    // No request reaches the real ECG API: without queued responses, a request
    // fails with "Mock queue is empty".
    RunEcgCheckApi::setHttpClient(new Client(['handler' => new MockHandler()]));
    // Emails of the test DB count as checked now, so only the test's own
    // emails are due.
    CRM_Core_DAO::executeQuery('
      INSERT INTO ' . self::TABLE . ' (entity_id, status, last_check)
      SELECT id, ' . self::NOT_LISTED . ', NOW() FROM civicrm_email
      ON DUPLICATE KEY UPDATE status = VALUES(status), last_check = VALUES(last_check)
    ');
  }

  public function tearDown(): void {
    \CRM_Core_Config::singleton()->userPermissionClass->permissions = NULL;
    \CRM_Core_Session::singleton()->set('userID', NULL);
    $_GET = $_REQUEST = $_POST = [];
    unset($_SERVER['REQUEST_URI']);
    parent::tearDown();
  }

  /**
   * Creates a contact with the given address as its primary email.
   *
   * @return int
   *   The email ID.
   */
  protected function createEmail(string $email): int {
    $contactId = Contact::create(FALSE)
      ->addValue('contact_type', 'Individual')
      ->addValue('first_name', 'Test')
      ->execute()
      ->single()['id'];
    return Email::create(FALSE)
      ->addValue('contact_id', $contactId)
      ->addValue('email', $email)
      ->addValue('location_type_id:name', 'Home')
      ->execute()
      ->single()['id'];
  }

  /**
   * Writes an email's check row the way production data looks.
   *
   * @param int $emailId
   * @param int|null $status
   * @param string|null $lastCheck
   *   A MySQL date expression, e.g. 'NOW() - INTERVAL 7 HOUR'.
   */
  protected function setCheckRow(int $emailId, ?int $status, ?string $lastCheck): void {
    CRM_Core_DAO::executeQuery('
      INSERT INTO ' . self::TABLE . ' (entity_id, status, last_check)
      VALUES (%1, ' . ($status === NULL ? 'NULL' : (int) $status) . ', ' . ($lastCheck ?? 'NULL') . ')
      ON DUPLICATE KEY UPDATE status = VALUES(status), last_check = VALUES(last_check)
    ', [
      1 => [$emailId, 'Integer'],
    ]);
  }

  /**
   * Deletes an email's check row, like for emails that were never checked.
   */
  protected function deleteCheckRow(int $emailId): void {
    CRM_Core_DAO::executeQuery('DELETE FROM ' . self::TABLE . ' WHERE entity_id = %1', [
      1 => [$emailId, 'Integer'],
    ]);
  }

  /**
   * @return array|null
   *   Keys status (int|null) and last_check (string|null), NULL without row.
   */
  protected function getCheckRow(int $emailId): ?array {
    $dao = CRM_Core_DAO::executeQuery('SELECT status, last_check FROM ' . self::TABLE . ' WHERE entity_id = %1', [
      1 => [$emailId, 'Integer'],
    ]);
    if (!$dao->fetch()) {
      return NULL;
    }
    return [
      'status' => $dao->status === NULL ? NULL : (int) $dao->status,
      'last_check' => $dao->last_check,
    ];
  }

  /**
   * Opens a page as the logged-in user and returns its HTML.
   */
  protected function renderPage(string $path): string {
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
   * Logs in a new contact with the given permissions.
   */
  protected function loginWithPermissions(array $permissions): void {
    $contactId = Contact::create(FALSE)
      ->addValue('contact_type', 'Individual')
      ->addValue('first_name', 'User')
      ->addValue('last_name', implode(', ', $permissions))
      ->execute()
      ->single()['id'];
    \CRM_Core_Session::singleton()->set('userID', $contactId);
    \CRM_Core_Config::singleton()->userPermissionClass->permissions = $permissions;
  }

}
