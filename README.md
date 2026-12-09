# ecgcheck

[![Run unit tests](https://github.com/greenpeace-cee/ecgcheck/actions/workflows/unit-tests.yml/badge.svg)](https://github.com/greenpeace-cee/ecgcheck/actions/workflows/unit-tests.yml)

Check email addresses against the [ECG list](https://www.rtr.at/TKP/service/ecg-liste/ECG-Liste.de.html)
(§ 7 E-Commerce-Gesetz) of the Austrian regulator RTR.

The extension is licensed under [AGPL-3.0](LICENSE.txt).

## Requirements

* PHP 8.5+
* CiviCRM 6.21+

## Installation (CLI, Git)

Sysadmins and developers may clone the [Git](https://en.wikipedia.org/wiki/Git) repo for this extension and
install it with the command-line tool [cv](https://github.com/civicrm/cv).

```bash
git clone https://github.com/greenpeace-cee/ecgcheck.git
cv en ecgcheck
```

## Configuration

1. [Register for a developer API key](https://ecg.rtr.at/developer/register) at RTR.
2. Enter it under Administer > System Settings > ECG Check Settings
   (`civicrm/admin/setting/ecgcheck`). The page also sets how many emails a job run checks, how many go into one
   API request, and after how many hours checked emails are checked again (0: never). The settings can also be set in
   `civicrm.settings.php`.
3. Enable the scheduled job "run_ecg_check_api_job" (hourly, disabled after installation).

The dashboard under Administer > System Settings > ECG email check dashboard (`civicrm/ecgcheck/dashboard`) shows
the number of emails per status, the pending and failed emails, and the scheduled job.

## How it works

New emails and emails whose address changes become "pending". The scheduled job checks unchecked, pending and failed
emails first, then those whose last check is older than the configured number of hours. It sends SHA-512 hashes of
each address and of its domain, since whole domains can be on the list. If a request fails (for example with a wrong
API key), its emails get the status "error" and are checked again in the next run, and the job run is logged as failed.

## Entities and APIs

* Custom group "ECG Check" (`ecg_check`) on emails, table `civicrm_value_ecg_check`: `status` (option group
  `ecg_check_status`: `pending`, `error`, `listed`, `not_listed`) and `last_check`. In API4: `ecg_check.status`,
  `ecg_check.last_check` on `Email`.
* API4 action `Email.runEcgCheckApi` runs one check (used by the scheduled job). Optional parameter: `apiBatchSize`.
  After a run with failed requests it throws an error.

## Development

Run the tests in a buildkit/civibuild environment:

```bash
CIVICRM_UF=UnitTests phpunit9
```
