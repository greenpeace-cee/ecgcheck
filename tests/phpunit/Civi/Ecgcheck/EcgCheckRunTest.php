<?php

namespace Civi\Ecgcheck;

use Civi\Api4\Action\Email\RunEcgCheckApi;
use Civi\Api4\Email;
use Civi\Api4\Job;
use Civi\Test\GuzzleTestTrait;
use CRM_Core_DAO;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;

/**
 * Email.runEcgCheckApi: selects due emails, checks them with the ECG API and
 * stores the results.
 *
 * @group headless
 */
class EcgCheckRunTest extends EcgcheckTestCase {

  use GuzzleTestTrait;

  private const API_URL = 'https://ecg.rtr.at/dev/api/v1/emails/check/batch';

  public function setUp(): void {
    parent::setUp();
    $settings = \Civi::settings();
    $settings->set('ecgcheck_api_key', 'test-key');
    $settings->set('ecgcheck_api_batch_size', 100);
    $settings->set('ecgcheck_job_batch_size', 500);
    $settings->set('ecgcheck_check_live_time', 6);
  }

  /**
   * Due emails and their domains are sent as SHA-512 hashes, with the key in a
   * header. The API returns the hashes on the list.
   */
  public function testRequest(): void {
    $this->createEmail('first@example.org');
    $this->createEmail('second@example.org');
    $this->mockApi([$this->listedResponse([])]);

    $this->runCheck();

    $this->assertSame([self::API_URL], $this->getRequestUrls());
    $request = $this->getContainer()[0]['request'];
    $this->assertSame('POST', $request->getMethod());
    $this->assertSame(['test-key'], $request->getHeader('X-API-KEY'));
    $this->assertSame(['application/json'], $request->getHeader('Content-Type'));
    $this->assertSame([
      'emails' => [
        hash('sha512', 'first@example.org'),
        hash('sha512', 'second@example.org'),
        hash('sha512', 'example.org'),
      ],
      'contained' => TRUE,
      'hashed' => TRUE,
    ], json_decode($this->getRequestBodies()[0], TRUE));
    $this->assertSame(600, $this->getContainer()[0]['options']['timeout']);
  }

  /**
   * The response lists the listed hashes: those emails become listed, the
   * others not listed. Every checked email gets a new last check date.
   */
  public function testResult(): void {
    $listed = $this->createEmail('listed@example.org');
    $notListed = $this->createEmail('not-listed@example.org');
    $unchanged = $this->createEmail('unchanged@example.org');
    $this->setCheckRow($unchanged, self::NOT_LISTED, 'NOW() - INTERVAL 7 HOUR');
    $this->mockApi([$this->listedResponse(['listed@example.org'])]);
    $start = CRM_Core_DAO::singleValueQuery('SELECT NOW()');

    $result = $this->runCheck();

    $this->assertSame(self::LISTED, $this->getCheckRow($listed)['status']);
    $this->assertSame(self::NOT_LISTED, $this->getCheckRow($notListed)['status']);
    $this->assertSame(self::NOT_LISTED, $this->getCheckRow($unchanged)['status']);
    foreach ([$listed, $notListed, $unchanged] as $emailId) {
      $this->assertGreaterThanOrEqual($start, $this->getCheckRow($emailId)['last_check']);
    }
    $this->assertSame([
      'apiBatchSize' => 100,
      'jobBatchSize' => 500,
      'checkLiveTime' => 6,
      'logs' => [
        "Mark as listed email ids:$listed",
        "Mark as not listed email ids:$notListed",
        "Update last check date for email ids:$listed,$notListed,$unchanged",
      ],
    ], $result['values']);
  }

  /**
   * Addresses are lowercased before hashing, as the API requires. Core
   * lowercases them on save, SQL doesn't.
   */
  public function testMixedCase(): void {
    $emailId = $this->createEmail('mixed.case@example.org');
    CRM_Core_DAO::executeQuery("UPDATE civicrm_email SET email = 'Mixed.Case@Example.ORG' WHERE id = %1", [
      1 => [$emailId, 'Integer'],
    ]);
    $this->mockApi([$this->listedResponse(['mixed.case@example.org'])]);

    $this->runCheck();

    $this->assertSame([[$emailId]], $this->getRequestedEmailIds());
    $this->assertSame(self::LISTED, $this->getCheckRow($emailId)['status']);
  }

  /**
   * An address changed while the API answers keeps its pending status: the
   * result belongs to the old address.
   */
  public function testAddressChangedDuringCheck(): void {
    $changed = $this->createEmail('old@example.org');
    $other = $this->createEmail('other@example.org');
    $this->mockApi([
      function () use ($changed) {
        Email::update(FALSE)
          ->addWhere('id', '=', $changed)
          ->addValue('email', 'new@example.org')
          ->execute();
        return $this->listedResponse(['old@example.org', 'other@example.org']);
      },
    ]);

    $result = $this->runCheck();

    $this->assertSame(['status' => self::PENDING, 'last_check' => NULL], $this->getCheckRow($changed));
    $this->assertSame(self::LISTED, $this->getCheckRow($other)['status']);
    $this->assertContains("Skip changed email ids:$changed", $result['values']['logs']);
  }

  /**
   * The same when the request fails: the changed email isn't marked as an
   * error.
   */
  public function testAddressChangedDuringFailedCheck(): void {
    $changed = $this->createEmail('old@example.org');
    $other = $this->createEmail('other@example.org');
    $this->mockApi([
      function () use ($changed) {
        Email::update(FALSE)
          ->addWhere('id', '=', $changed)
          ->addValue('email', 'new@example.org')
          ->execute();
        return new Response(500, [], '');
      },
    ]);

    try {
      $this->runCheck();
    }
    catch (\CRM_Core_Exception $e) {
    }

    $this->assertSame(self::PENDING, $this->getCheckRow($changed)['status']);
    $this->assertSame(self::ERROR, $this->getCheckRow($other)['status']);
  }

  /**
   * Emails without an address aren't sent.
   */
  public function testEmptyAddress(): void {
    $empty = $this->createEmail('empty@example.org');
    CRM_Core_DAO::executeQuery("UPDATE civicrm_email SET email = '' WHERE id = %1", [1 => [$empty, 'Integer']]);
    $this->createEmail('first@example.org');
    $this->mockApi([$this->listedResponse([])]);

    $this->runCheck();

    $this->assertSame([hash('sha512', 'first@example.org'), hash('sha512', 'example.org')], json_decode($this->getRequestBodies()[0], TRUE)['emails']);
    $this->assertSame(self::PENDING, $this->getCheckRow($empty)['status']);
  }

  /**
   * Whole domains can be on the list.
   */
  public function testListedDomain(): void {
    $first = $this->createEmail('first@listed.example');
    $second = $this->createEmail('second@listed.example');
    $other = $this->createEmail('first@other.example');
    $this->mockApi([$this->listedResponse(['listed.example'])]);

    $this->runCheck();

    $this->assertSame([
      hash('sha512', 'first@listed.example'),
      hash('sha512', 'second@listed.example'),
      hash('sha512', 'first@other.example'),
      hash('sha512', 'listed.example'),
      hash('sha512', 'other.example'),
    ], json_decode($this->getRequestBodies()[0], TRUE)['emails']);
    $this->assertSame(self::LISTED, $this->getCheckRow($first)['status']);
    $this->assertSame(self::LISTED, $this->getCheckRow($second)['status']);
    $this->assertSame(self::NOT_LISTED, $this->getCheckRow($other)['status']);
  }

  public function liveTimeProvider(): array {
    return [
      '6 hours' => [6, ['unchecked', 'pending', 'error', 'not listed, 8 hours ago', 'listed, 7 hours ago']],
      '0 hours: never again' => [0, ['unchecked', 'pending', 'error']],
    ];
  }

  /**
   * Unchecked, pending and failed emails come first, then those whose last
   * check is older than the recheck interval, oldest first.
   *
   * @dataProvider liveTimeProvider
   */
  public function testSelection(int $hours, array $expected): void {
    \Civi::settings()->set('ecgcheck_check_live_time', $hours);
    $emails = [
      'listed, 7 hours ago' => [self::LISTED, 'NOW() - INTERVAL 7 HOUR'],
      'not listed, 8 hours ago' => [self::NOT_LISTED, 'NOW() - INTERVAL 8 HOUR'],
      'listed, 5 hours ago' => [self::LISTED, 'NOW() - INTERVAL 5 HOUR'],
      'not listed, 5 hours ago' => [self::NOT_LISTED, 'NOW() - INTERVAL 5 HOUR'],
      'error' => [self::ERROR, 'NOW() - INTERVAL 1 HOUR'],
      'pending' => [self::PENDING, 'NOW() - INTERVAL 1 HOUR'],
      'unchecked' => [NULL, NULL],
    ];
    $ids = [];
    foreach ($emails as $name => [$status, $lastCheck]) {
      $ids[$name] = $this->createEmail(str_replace([',', ' '], ['', '-'], $name) . '@example.org');
      if ($status === NULL) {
        $this->deleteCheckRow($ids[$name]);
      }
      else {
        $this->setCheckRow($ids[$name], $status, $lastCheck);
      }
    }
    $this->mockApi([$this->listedResponse([])]);

    $this->runCheck();

    $this->assertSame([
      array_map(function ($name) use ($ids) {
        return $ids[$name];
      }, $expected),
    ], $this->getRequestedEmailIds());
  }

  /**
   * Updating rows of the check table doesn't use up its auto-increment IDs
   * (an int column, and every email is written about once a day).
   */
  public function testUpdatesKeepAutoIncrement(): void {
    $emails = [];
    for ($i = 0; $i < 20; $i++) {
      $emailId = $this->createEmail("email$i@example.org");
      $this->setCheckRow($emailId, self::NOT_LISTED, 'NOW() - INTERVAL 7 HOUR');
      $emails[] = "email$i@example.org";
    }
    $this->mockApi([$this->listedResponse(array_slice($emails, 0, 10))]);
    $before = $this->getAutoIncrement();

    $this->runCheck();

    $this->assertLessThan(20, $this->getAutoIncrement() - $before);
  }

  public function batchSizeProvider(): array {
    return [
      'API batch size setting' => [NULL, [2, 1]],
      'API batch size parameter' => [1, [1, 1, 1]],
    ];
  }

  /**
   * A run checks up to the job batch size, in requests of the API batch size.
   *
   * @dataProvider batchSizeProvider
   */
  public function testBatchSizes(?int $apiBatchSize, array $requestSizes): void {
    \Civi::settings()->set('ecgcheck_api_batch_size', 2);
    \Civi::settings()->set('ecgcheck_job_batch_size', 3);
    $ids = [];
    foreach (['a', 'b', 'c', 'd'] as $name) {
      $ids[] = $this->createEmail("$name@example.org");
    }
    $this->mockApi(array_fill(0, count($requestSizes), $this->listedResponse([])));

    $this->runCheck($apiBatchSize);

    $this->assertSame($requestSizes, array_map('count', $this->getRequestedEmailIds()));
    $this->assertSame(self::PENDING, $this->getCheckRow($ids[3])['status']);
  }

  public function errorProvider(): array {
    $json = ['Content-Type' => 'application/json'];
    return [
      'no JSON' => [
        new Response(200, [], 'Service Unavailable'),
        'Failed to fetch emails from API. Wrong JSON structure. Response:Service Unavailable',
      ],
      'wrong key' => [
        new Response(401, $json, '{"message":"wrong-authentication-key"}'),
        'The API answered with HTTP status 401. Response:{"message":"wrong-authentication-key"}',
      ],
      'bad request' => [
        new Response(400, [], ''),
        'The API answered with HTTP status 400. Response:',
      ],
      'long error page' => [
        new Response(503, [], str_repeat('x', 2000)),
        'The API answered with HTTP status 503. Response:' . str_repeat('x', 500) . '…',
      ],
      'server error with a result' => [
        new Response(500, $json, '{"emails":[]}'),
        'The API answered with HTTP status 500. Response:{"emails":[]}',
      ],
      'no emails in the response' => [
        new Response(200, $json, '{"error":"bad input"}'),
        'Failed to fetch emails from API. No "emails" list in the response. Response:{"error":"bad input"}',
      ],
      'emails not a list' => [
        new Response(200, $json, '{"emails":"none"}'),
        'Failed to fetch emails from API. No "emails" list in the response. Response:{"emails":"none"}',
      ],
      'connection failed' => [
        new ConnectException('Connection refused', new Request('POST', self::API_URL)),
        'Failed to call the API: Connection refused',
      ],
    ];
  }

  /**
   * A failed request marks its emails as errors and keeps their last check
   * date. Later batches are still checked; then the run fails.
   *
   * @dataProvider errorProvider
   */
  public function testError($response, string $message): void {
    \Civi::settings()->set('ecgcheck_api_batch_size', 1);
    $failed = $this->createEmail('failed@example.org');
    $this->setCheckRow($failed, self::PENDING, "'2026-01-02 03:04:05'");
    $checked = $this->createEmail('checked@example.org');
    $this->setCheckRow($checked, self::PENDING, "'2026-01-03 03:04:05'");
    $this->mockApi([$response, $this->listedResponse([])]);

    $error = NULL;
    try {
      $this->runCheck();
    }
    catch (\CRM_Core_Exception $e) {
      $error = $e->getMessage();
    }

    $this->assertSame("1 of 2 API requests failed (emails marked as error: 1). $message", $error);
    $this->assertSame(['status' => self::ERROR, 'last_check' => '2026-01-02 03:04:05'], $this->getCheckRow($failed));
    $this->assertSame(self::NOT_LISTED, $this->getCheckRow($checked)['status']);
  }

  /**
   * The managed scheduled job runs the check; its log shows the summary.
   */
  public function testScheduledJob(): void {
    $emailId = $this->createEmail('job@example.org');
    $this->mockApi([$this->listedResponse(['job@example.org'])]);

    $log = $this->runJob();

    $this->assertSame(self::LISTED, $this->getCheckRow($emailId)['status']);
    $this->assertStringStartsWith('Finished execution of run_ecg_check_api_job with result: Success', $log);
    $this->assertStringContainsString("Mark as listed email ids:$emailId", $log);
  }

  /**
   * A run with failed requests is a failed job, with the errors in its log.
   */
  public function testScheduledJobFailure(): void {
    $emailId = $this->createEmail('job@example.org');
    $this->mockApi([new Response(401, [], '')]);

    $log = $this->runJob();

    $this->assertSame(self::ERROR, $this->getCheckRow($emailId)['status']);
    $this->assertStringStartsWith('Finished execution of run_ecg_check_api_job with result: Failure, Error message: 1 of 1 API requests failed (emails marked as error: 1). The API answered with HTTP status 401.', $log);
  }

  /**
   * Runs the managed scheduled job and returns its last log message.
   */
  private function runJob(): string {
    $jobId = Job::get(FALSE)
      ->addWhere('name', '=', 'run_ecg_check_api_job')
      ->execute()
      ->single()['id'];
    (new \CRM_Core_JobManager())->executeJobById($jobId);
    return (string) CRM_Core_DAO::singleValueQuery('SELECT description FROM civicrm_job_log WHERE job_id = %1 ORDER BY id DESC LIMIT 1', [
      1 => [$jobId, 'Integer'],
    ]);
  }

  private function getAutoIncrement(): int {
    return (int) CRM_Core_DAO::singleValueQuery('SELECT AUTO_INCREMENT FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %1', [
      1 => [self::TABLE, 'String'],
    ]);
  }

  private function runCheck(?int $apiBatchSize = NULL): \Civi\Api4\Generic\Result {
    $action = Email::runEcgCheckApi(FALSE);
    if ($apiBatchSize !== NULL) {
      $action->setApiBatchSize($apiBatchSize);
    }
    return $action->execute();
  }

  /**
   * Queues the API's responses (or exceptions) and records the requests.
   */
  private function mockApi(array $responses): void {
    $this->setMockHandler(new MockHandler($responses));
    $this->setUpClientWithHistoryContainer();
    RunEcgCheckApi::setHttpClient($this->getGuzzleClient());
  }

  /**
   * A successful response that lists the given addresses.
   */
  private function listedResponse(array $emails): Response {
    return new Response(200, ['Content-Type' => 'application/json'], json_encode([
      'emails' => array_map(function ($email) {
        return hash('sha512', $email);
      }, $emails),
    ]));
  }

  /**
   * The email IDs of each request, from the address hashes sent.
   *
   * @return int[][]
   */
  private function getRequestedEmailIds(): array {
    $idsByHash = [];
    $dao = CRM_Core_DAO::executeQuery('SELECT id, email FROM civicrm_email');
    while ($dao->fetch()) {
      $idsByHash[hash('sha512', mb_strtolower($dao->email))] = (int) $dao->id;
    }
    return array_map(function ($body) use ($idsByHash) {
      $hashes = array_intersect(json_decode($body, TRUE)['emails'], array_keys($idsByHash));
      return array_map(function ($hash) use ($idsByHash) {
        return $idsByHash[$hash];
      }, array_values($hashes));
    }, $this->getRequestBodies());
  }

}
