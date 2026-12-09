<?php

namespace Civi\Ecgcheck\Utils;

use Civi\Api4\Job;
use Civi\Api4\OptionValue;

class EcgcheckSettings {

  public static function getApiKey(): string {
    return (string) \Civi::settings()->get('ecgcheck_api_key');
  }

  public static function getMainScheduledJobId(): int {
    $job = Job::get(FALSE)
      ->addWhere('name', '=', 'run_ecg_check_api_job')
      ->execute()
      ->first();

    return $job['id'];
  }

  /**
   * Timeout of an API request, in seconds.
   */
  public static function getApiTimeOut(): int {
    return 600;
  }

  public static function getApiBatchSize(): int {
    return (int) \Civi::settings()->get('ecgcheck_api_batch_size');
  }

  public static function getCheckLiveTime(): int {
    return (int) \Civi::settings()->get('ecgcheck_check_live_time');
  }

  public static function getJobBatchSize(): int {
    return (int) \Civi::settings()->get('ecgcheck_job_batch_size');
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
