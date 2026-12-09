<?php

namespace Civi\Ecgcheck;

use Civi\Api4\Email;

/**
 * Saving an email marks it for the next check.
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
      'address' => [['email' => 'changed@example.org']],
      'other field' => [['on_hold' => 1]],
      'ECG status through the API' => [['ecg_check.status' => self::LISTED]],
    ];
  }

  /**
   * Any update sets the status back to pending and keeps the last check.
   *
   * @dataProvider updateProvider
   */
  public function testUpdatedEmailIsPending(array $values): void {
    $emailId = $this->createEmail('checked@example.org');
    $this->setCheckRow($emailId, self::NOT_LISTED, "'2026-01-02 03:04:05'");

    Email::update(FALSE)
      ->addWhere('id', '=', $emailId)
      ->setValues($values)
      ->execute();

    $this->assertSame(['status' => self::PENDING, 'last_check' => '2026-01-02 03:04:05'], $this->getCheckRow($emailId));
  }

}
