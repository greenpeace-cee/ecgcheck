<?php

namespace Civi\Ecgcheck\Utils;

use Civi\Api4\Job;
use Civi\Api4\OptionValue;
use Civi\Api4\Setting;
use CRM_Core_Exception;

class EcgcheckSettings {

  private static function getAvailableSettings(): array {
    return ['ecgcheck_api_key', 'ecgcheck_api_batch_size', 'ecgcheck_check_live_time', 'ecgcheck_job_batch_size'];
  }

  public static function getApiKey(): string {
    return EcgcheckSettings::getSettingValue('ecgcheck_api_key');
  }

  public static function getMainScheduledJobId(): int {
    $job = Job::get(FALSE)
      ->addWhere('name', '=', 'run_ecg_check_api_job')
      ->execute()
      ->first();

    return $job['id'];
  }

  public static function getApiTimeOut(): string {
    return 60 * 10;// sec
  }

  public static function getApiBatchSize(): int {
    return EcgcheckSettings::getSettingValue('ecgcheck_api_batch_size');
  }

  public static function getCheckLiveTime(): int {
    return (int) EcgcheckSettings::getSettingValue('ecgcheck_check_live_time');
  }

  public static function getJobBatchSize(): int {
    return (int) EcgcheckSettings::getSettingValue('ecgcheck_job_batch_size');
  }

  /**
   * @param $settingName
   * @return mixed|null
   */
  private static function getSettingValue($settingName) {
    if (!in_array($settingName, EcgcheckSettings::getAvailableSettings())) {
      return NULL;
    }

    try {
      $settings = Setting::get(FALSE)
        ->addSelect($settingName)
        ->execute();
    } catch (CRM_Core_Exception $e) {
      return NULL;
    }
    foreach ($settings as $setting) {
      if ($setting['name'] == $settingName) {
        return $setting['value'];
      }
    }

    return NULL;
  }

  public static function getPendingStatusId(): int {
    return self::getStatusId('pending');
  }
  public static function getListedStatusId(): int {
    return self::getStatusId('listed');
  }

  public static function getNotListedStatusId(): int {
    return self::getStatusId('not_listed');
  }

  public static function getErrorStatusId(): int {
    return self::getStatusId('error');
  }

  public static function getStatusId($statusName): int {
    $optionValue = OptionValue::get(FALSE)
      ->addWhere('option_group_id:name', '=', 'ecg_check_status')
      ->addWhere('name', '=', $statusName)
      ->execute()
      ->first();

    return (int) $optionValue['value'];
  }

}
