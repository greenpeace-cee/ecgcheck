<?php

namespace Civi\Ecgcheck\Hooks;

use Civi\Core\Event\PostEvent;
use Civi\Core\Event\PreEvent;
use Civi\Core\Service\AutoSubscriber;
use Civi\Ecgcheck\Utils\EmailEcgCheckCustomFields;

/**
 * New emails and changed addresses are checked again: their status becomes
 * pending.
 */
class ResetEmailStatus extends AutoSubscriber {

  public static function getSubscribedEvents(): array {
    return [
      'hook_civicrm_pre' => ['onPre', -20],
      'hook_civicrm_post' => ['onPost', -20],
    ];
  }

  public static function onPre(PreEvent $event): void {
    if ($event->entity !== 'Email' || $event->action !== 'edit' || empty($event->id) || !$event->hasValue('email')) {
      return;
    }
    $stored = (string) \CRM_Core_DAO::getFieldValue('CRM_Core_DAO_Email', $event->id, 'email');
    if (mb_strtolower($stored) !== mb_strtolower((string) $event->getValue('email'))) {
      \Civi::$statics[__CLASS__]['changed'][$event->id] = TRUE;
    }
  }

  public static function onPost(PostEvent $event): void {
    if ($event->entity !== 'Email') {
      return;
    }
    if ($event->action === 'create' || isset(\Civi::$statics[__CLASS__]['changed'][$event->id])) {
      unset(\Civi::$statics[__CLASS__]['changed'][$event->id]);
      EmailEcgCheckCustomFields::markAsPendingEmails([$event->id]);
    }
  }

}
