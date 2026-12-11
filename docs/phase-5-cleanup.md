# Submission cleanup and retention

On the Form Marshal report, select your site and open **Manage submissions** beside a form. Pro users need **Clean up Form Marshal submissions** and Statamic's permission to view that form's submissions on the selected site.

## Review and confirm manual cleanup

- **Redact flagged answers** replaces values in fields that Form Marshal marks for review. It also checks for sensitive values in finalized submissions, including fields retired from the form. It preserves the submission date and keeps unrelated answers. The public form workflow and email connections do not run again.
- **Delete old submissions** includes finalized submissions, spam and drafts older than the chosen number of days. Form Marshal compares against the time of the preview. One day means 24 hours. A submission at exactly the cutoff is kept.
- **Export detection counts** creates a CSV of form and site handles, field handles, risk, detector, source and count. Form counts reflect findings from the saved field definitions. Submission counts reflect detector hits in finalized stored submissions. The file contains no answers or submission IDs.

The preview identifies an exact set of submissions for redaction or deletion. The confirmation button shows the number. Submissions that arrive after the preview remain outside that job. If a confirmed submission moves sites, disappears, or no longer matches, the job skips it and shows how many records changed. A redaction preview stops if the form or its detection rules change. Reopen **Manage submissions** to see the most recent job for that form and site. An unused preview expires after 30 minutes.

Use a Laravel queue worker to process jobs in the background. For larger archives, set the worker timeout and the queue's retry interval to allow the scan to finish. The retry interval should exceed the worker timeout. A failed run can leave completed changes in place. Start a fresh preview to continue. The job logs counts, and finished CSV files and job records are removed from private storage after seven days.

The report counts value hits in the most recent finalized submissions, up to `enforcement.value_scan_window` (200 by default). The CSV checks all finalized submissions in the selected form and site.

## Set retention

Retention starts off. Choose **Set a retention period** for each form and site that needs automatic deletion. The scheduled command removes stored submissions older than the chosen period, including spam and drafts. Set the form and site to **Off** to override a policy default.

An administrator can use `retention.enabled` and `retention.default_days` to set a default for flagged forms. Unset values inherit the trusted policy pack. If a pack enables a default, a form with **Use the default** follows it. A saved period or explicit **Off** applies to that form and site.

Run the count before enabling schedules on an existing site:

```sh
php please form-marshal:purge --dry-run
```

With the scheduler running, Form Marshal checks retention daily. Operators can run `php please form-marshal:purge` to apply enabled schedules immediately. The command reports counts per form and site and logs actual deletions. Form Marshal changes submission records. Review the retention of copies, such as sent mail, backups and stored asset files, in the systems that keep them.

For an installation with separate web and queue servers, make the queue, Form Marshal's operation database and its private `storage/form-marshal` directory available to both. See the [Laravel queue documentation](https://laravel.com/docs/13.x/queues).
