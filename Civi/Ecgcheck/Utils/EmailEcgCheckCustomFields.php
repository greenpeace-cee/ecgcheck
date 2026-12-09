<?php

namespace Civi\Ecgcheck\Utils;

use Civi\Api4\Email;
use CRM_Core_DAO;

class EmailEcgCheckCustomFields {

  const CUSTOM_GROUP = 'ecg_check';
  const CUSTOM_FIELD_LAST_CHECK = 'last_check';
  const CUSTOM_FIELD_STATUS = 'status';
  const TABLE_NAME = 'civicrm_value_ecg_check';

  public static function getAvailableStatuses(): array {
    return ['pending', 'listed', 'not_listed', 'error'];
  }

  public static function getStatistic(): array {
    $emails = Email::get(FALSE)
      ->addSelect('COUNT(id) AS count', 'ecg_check.status:name AS status')
      ->addGroupBy('ecg_check.status')
      ->execute();

    $emptyPseudoStatusName = 'is_null';
    $allEmailsCount = 0;
    $statisticData = [];
    $existenceStatuses = [];

    foreach ($emails as $email) {
      $allEmailsCount += $email['count'];
      $statusName = ($email['status'] === null) ? $emptyPseudoStatusName : $email['status'];
      $statisticData[] = ['status' => $statusName, 'count' => $email['count']];
      $existenceStatuses[] = $statusName;
    }

    foreach (array_merge(self::getAvailableStatuses(), [$emptyPseudoStatusName]) as $statusName) {
      if (!in_array($statusName, $existenceStatuses)) {
        $statisticData[] = [
          'status' => $statusName,
          'count' => 0,
        ];
      }
    }

    foreach ($statisticData as $key => $statisticItem) {
      $statisticData[$key]['percent'] = $allEmailsCount ? round($statisticItem['count'] * 100 / $allEmailsCount, 3) : 0;
      $statisticData[$key]['allEmailsCount'] = $allEmailsCount;
    }

    return $statisticData;
  }

  public static function updateLastCheckDateToEmails($emailIds) {
    self::writeColumn($emailIds, 'last_check', 'NOW()');
  }

  public static function markAsListedEmails($emailIds) {
    self::setEmailStatusToEmails($emailIds, EcgcheckSettings::getListedStatusId());
  }

  public static function markAsNotListedEmails($emailIds) {
    self::setEmailStatusToEmails($emailIds, EcgcheckSettings::getNotListedStatusId());
  }

  public static function markAsPendingEmails($emailIds) {
    self::setEmailStatusToEmails($emailIds, EcgcheckSettings::getPendingStatusId());
  }

  public static function markAsErrorEmails($emailIds) {
    self::setEmailStatusToEmails($emailIds, EcgcheckSettings::getErrorStatusId());
  }

  public static function setEmailStatusToEmails($emailIds, $statusId) {
    if (empty($statusId)) {
      return;
    }
    self::writeColumn($emailIds, 'status', (string) (int) $statusId);
  }

  /**
   * Sets a column of the check rows of existing emails, creating missing rows.
   *
   * INSERT ... SELECT, unlike a multi-row INSERT ... VALUES, doesn't use up an
   * auto-increment ID for every row that already exists.
   */
  private static function writeColumn(array $emailIds, string $column, string $valueSql): void {
    if (empty($emailIds)) {
      return;
    }
    $ids = implode(',', array_map('intval', $emailIds));
    CRM_Core_DAO::executeQuery('
      INSERT INTO ' . self::TABLE_NAME . " (entity_id, $column)
      SELECT id, $valueSql FROM civicrm_email WHERE id IN ($ids)
      ON DUPLICATE KEY UPDATE $column = VALUES($column)
    ");
  }

}
