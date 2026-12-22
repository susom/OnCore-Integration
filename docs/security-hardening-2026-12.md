# Scheduled jobs and access (2026-12)

- The scheduled jobs call `ajax/cron.php` once per project. That page now accepts a call only with the shared secret (or from a
  super user with REDCap's token). The secret is the system setting `cron-shared-secret`. The first job that needs it creates it,
  so an existing installation needs no setup. To replace it, clear the field; the next job creates a new one.
- One project that fails is written to that project's OnCore log, and the job goes on with the next project.
- The daily protocol scan runs inside the job. Its log lines carry the project they are about, although a system cron has no
  `PROJECT_ID` (`Entities::setCronProject()`).
- `pages/test.php` (super users) shows a button and runs the auto-pull only when it is clicked.

Tested in a local REDCap with a fake HTTP client, so nothing was sent to OnCore: three projects of which the first fails. Before, the
job stopped at the first one and sent no secret. Now all three are called with the secret, the failure is in the first project's log,
and the endpoint refuses a missing or wrong secret.
