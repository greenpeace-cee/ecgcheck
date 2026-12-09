<?php

namespace Civi\Ecgcheck;

use Civi\Api4\Email;

/**
 * New emails and changed addresses are marked for the next check.
 *
 * @group headless
 */
class EmailStatusTest extends EcgcheckTestCase {

  public function testNewEmailIsPending(): void {
    $emailId = $this->createEmail('new@example.org');

    $this->assertSame(['status' => self::PENDING, 'last_check' => NULL], $this->getCheckRow($emailId));
  }

  public function updateProvider(): array {
    return [
      'address' => [['email' => 'changed@example.org'], self::PENDING],
      'address in other case (core lowercases it)' => [['email' => 'Checked@Example.org'], self::NOT_LISTED],
      'same address' => [['email' => 'checked@example.org'], self::NOT_LISTED],
      'same address, stored in other case with SQL' => [['email' => 'checked@example.org'], self::NOT_LISTED, 'Checked@Example.org'],
      'other field' => [['on_hold' => 1], self::NOT_LISTED],
      'ECG status through the API' => [['ecg_check.status' => self::LISTED], self::LISTED],
    ];
  }

  /**
   * A changed address sets the status back to pending. The last check is
   * kept.
   *
   * @dataProvider updateProvider
   */
  public function testUpdatedEmail(array $values, int $status, ?string $storedWithSql = NULL): void {
    $emailId = $this->createEmail('checked@example.org');
    if ($storedWithSql) {
      \CRM_Core_DAO::executeQuery('UPDATE civicrm_email SET email = %1 WHERE id = %2', [
        1 => [$storedWithSql, 'String'],
        2 => [$emailId, 'Integer'],
      ]);
    }
    $this->setCheckRow($emailId, self::NOT_LISTED, "'2026-01-02 03:04:05'");

    Email::update(FALSE)
      ->addWhere('id', '=', $emailId)
      ->setValues($values)
      ->execute();

    $this->assertSame(['status' => $status, 'last_check' => '2026-01-02 03:04:05'], $this->getCheckRow($emailId));
  }

}
