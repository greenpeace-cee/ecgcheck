<?php

namespace Civi\Api4\Action\Email;

use Civi\Api4\Generic\AbstractScheduledJob;
use Civi\Api4\Generic\Result;
use Civi\Ecgcheck\Utils\EcgcheckSettings;
use Civi\Ecgcheck\Utils\EmailEcgCheckCustomFields;
use CRM_Core_DAO;
use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;

/**
 * Checks due emails against the ECG list and stores the results.
 *
 * @method $this setApiBatchSize(int $apiBatchSize)
 * @method int|null getApiBatchSize()
 */
class RunEcgCheckApi extends AbstractScheduledJob {

  private const API_URL = 'https://ecg.rtr.at/dev/api/v1/emails/check/batch';

  /**
   * Emails per API request (default: the ecgcheck_api_batch_size setting).
   *
   * @var int|null
   */
  protected ?int $apiBatchSize = NULL;
  private $logs = [];

  /**
   * Sets the Guzzle client used to call the ECG API (for tests).
   */
  public static function setHttpClient(?ClientInterface $client): void {
    \Civi::$statics[__CLASS__]['httpClient'] = $client;
  }

  public function _run(Result $result) {
    $this->apiBatchSize = (!empty($this->apiBatchSize) ? $this->apiBatchSize : EcgcheckSettings::getApiBatchSize());
    $emails = $this->findEmails();
    $emailsBatches = $this->prepareBatches($emails);

    foreach ($emailsBatches as $emailsBatch) {
      $this->callApi($emailsBatch);
    }

    if (empty($emails)) {
      $this->logs[] = 'No emails found in todo.';
    }

    // The scheduled job log shows only the result's "values".
    $result['values'] = [
      'apiBatchSize' => $this->apiBatchSize,
      'jobBatchSize' => EcgcheckSettings::getJobBatchSize(),
      'checkLiveTime' => EcgcheckSettings::getCheckLiveTime(),
      'logs' => $this->logs,
    ];
  }

  private function findEmails(): array {
    $checkLiveTime = EcgcheckSettings::getCheckLiveTime();
    $preparedEmails = [];

    $query = '
      SELECT email.id AS id, email.email AS email, ecg.status AS status_id
      FROM civicrm_email AS email
      LEFT JOIN ' . EmailEcgCheckCustomFields::TABLE_NAME . ' AS ecg ON email.id = ecg.entity_id
      WHERE email.email <> \'\'
        AND (
          ecg.status IN (%1, %2)
          OR ecg.status IS NULL
    ';

    if ($checkLiveTime !== 0) {
      $query .= ' OR ecg.last_check + INTERVAL %3 HOUR <= NOW() ';
    }
    $query .= ')';

    // Expired emails oldest first: otherwise, when a run can't recheck all
    // of them, the same ones would come up again every time.
    $query .= ' ORDER BY CASE WHEN ecg.status IS NULL THEN 0 WHEN ecg.status = %1 THEN 1 WHEN ecg.status = %2 THEN 2 ELSE 3 END, ecg.last_check, email.id ';
    $query .= ' LIMIT %4 ';

    $dao = CRM_Core_DAO::executeQuery($query, [
      1 => [EcgcheckSettings::getPendingStatusId(), 'String'],
      2 => [EcgcheckSettings::getErrorStatusId(), 'String'],
      3 => [$checkLiveTime, 'Integer'],
      4 => [EcgcheckSettings::getJobBatchSize(), 'Integer'],
    ]);

    while ($dao->fetch()) {
      $email = mb_strtolower((string) $dao->email);
      $at = strrpos($email, '@');
      $domain = $at === FALSE ? '' : (string) substr($email, $at + 1);
      $preparedEmails[] = [
        'id' => $dao->id,
        'email' => $dao->email,
        'statusId' => $dao->status_id,
        'hashedEmail' => hash('sha512', $email),
        // whole domains can be on the list
        'hashedDomain' => $domain === '' ? NULL : hash('sha512', $domain),
      ];
    }

    return $preparedEmails;
  }

  private function prepareBatches(array $emails): array {
    return array_chunk($emails, $this->apiBatchSize);
  }

  private function callApi($emails) {
    $apiCallBody = $this->prepareApiCallBody($emails);
    $allEmailIds = array_column($emails, 'id');
    $client = \Civi::$statics[__CLASS__]['httpClient'] ?? new Client();

    try {
      $response = $client->request('POST', self::API_URL, [
        'body' => $apiCallBody,
        'headers' => [
          'X-API-KEY' => EcgcheckSettings::getApiKey(),
          'Content-Type' => 'application/json',
        ],
        'timeout' => EcgcheckSettings::getApiTimeOut(),
        'http_errors' => FALSE,
      ]);
    }
    catch (GuzzleException $e) {
      EmailEcgCheckCustomFields::markAsErrorEmails($allEmailIds);
      $this->logs[] = 'Failed to call the API: ' . $e->getMessage();
      $this->logs[] = 'Mark as "error" email ids:' . implode(',', $allEmailIds);

      return;
    }

    $status = $response->getStatusCode();
    $body = (string) $response->getBody();

    if ($status !== 200) {
      EmailEcgCheckCustomFields::markAsErrorEmails($allEmailIds);
      $this->logs[] = 'The API answered with HTTP status ' . $status . '. Response:' . $body;
      $this->logs[] = 'Mark as "error" email ids:' . implode(',', $allEmailIds);

      return;
    }

    $apiResult = json_decode($body, TRUE);

    if (json_last_error() !== JSON_ERROR_NONE) {
      EmailEcgCheckCustomFields::markAsErrorEmails($allEmailIds);
      $this->logs[] = 'Failed to fetch emails from API. Wrong JSON structure. Response:' . $body;
      $this->logs[] = 'Mark as "error" email ids:' . implode(',', $allEmailIds);

      return;
    }

    if (!isset($apiResult['emails']) || !is_array($apiResult['emails'])) {
      EmailEcgCheckCustomFields::markAsErrorEmails($allEmailIds);
      $this->logs[] = 'Failed to fetch emails from API. No "emails" list in the response. Response:' . $body;
      $this->logs[] = 'Mark as "error" email ids:' . implode(',', $allEmailIds);

      return;
    }

    $this->handleApiResult($apiResult, $emails);
  }

  private function prepareApiCallBody($emails) {
    $hashedEmails = array_merge(
      array_column($emails, 'hashedEmail'),
      array_filter(array_column($emails, 'hashedDomain'))
    );

    return json_encode([
      'emails' => array_values(array_unique($hashedEmails)),
      'contained' => TRUE,
      'hashed' => TRUE,
    ]);
  }

  private function handleApiResult($apiResult, $emails) {
    $emails = $this->skipChangedEmails($emails);
    $listedEmails = $apiResult['emails'];
    $listedEmailIds = [];
    $notListedEmailIds = [];
    $allEmailIds = array_column($emails, 'id');
    $listedStatusId = EcgcheckSettings::getListedStatusId();
    $notListedStatusId = EcgcheckSettings::getNotListedStatusId();

    foreach ($emails as $email) {
      $isListed = in_array($email['hashedEmail'], $listedEmails, TRUE)
        || ($email['hashedDomain'] !== NULL && in_array($email['hashedDomain'], $listedEmails, TRUE));
      if ($isListed) {
        if ((int) $email['statusId'] !== $listedStatusId) {
          $listedEmailIds[] = $email['id'];
        }
      }
      else {
        if ((int) $email['statusId'] !== $notListedStatusId) {
          $notListedEmailIds[] = $email['id'];
        }
      }
    }

    if (!empty($listedEmailIds)) {
      EmailEcgCheckCustomFields::markAsListedEmails($listedEmailIds);
      $this->logs[] = 'Mark as listed email ids:' . implode(',', $listedEmailIds);
    }

    if (!empty($notListedEmailIds)) {
      EmailEcgCheckCustomFields::markAsNotListedEmails($notListedEmailIds);
      $this->logs[] = 'Mark as not listed email ids:' . implode(',', $notListedEmailIds);
    }

    EmailEcgCheckCustomFields::updateLastCheckDateToEmails($allEmailIds);
    $this->logs[] = 'Update last check date for email ids:' . implode(',', $allEmailIds);
  }

  /**
   * Leaves out emails whose address changed (or that were deleted) since they
   * were selected: the result belongs to the old address. Changed ones are
   * pending again.
   */
  private function skipChangedEmails(array $emails): array {
    $ids = implode(',', array_map('intval', array_column($emails, 'id')));
    $current = CRM_Core_DAO::executeQuery("SELECT id, email FROM civicrm_email WHERE id IN ($ids)")
      ->fetchMap('id', 'email');
    $unchanged = [];
    $skipped = [];
    foreach ($emails as $email) {
      if (isset($current[$email['id']]) && mb_strtolower((string) $current[$email['id']]) === mb_strtolower((string) $email['email'])) {
        $unchanged[] = $email;
      }
      else {
        $skipped[] = $email['id'];
      }
    }
    if ($skipped) {
      $this->logs[] = 'Skip changed email ids:' . implode(',', $skipped);
    }
    return $unchanged;
  }

}
