# Acknowledgements and exceptions

## Review a saved form

Open **Review approval** from the report or the form editor. A native Statamic form shares its definition across sites, so its approval applies to all sites using that form.

- **Acknowledge Form Marshal warnings** lets a user who can edit the form record an acknowledgement for high-risk personal information. Form Marshal records the user, time and fields.
- **Approve Form Marshal exceptions** lets a user grant an exception for health information. The approver enters a reason and date, then chooses the whole form or specific fields.
- An exception covering every listed field reopens the form unless another check rejects the submission. An exception that covers a subset keeps the form closed. Choose **Whole form** when the finding has no individual field.
- Keep personal information and sample answers out of exception reasons. The reason is stored in the approval history and can be viewed by approvers.
- Approval records live under `content/form-marshal/acknowledgements` and `content/form-marshal/exceptions`. Keep these records in private version control. Use the Control Panel to add records.

The editor normally rejects a health information blueprint save when the proposed fields need a new exception. A site owner can set `enforcement.block_on_blueprint_save` to `false` in `config/form-marshal.php` to save the fields for review. Leave `enforcement.block_phi` enabled to keep public submissions closed during review. Keep the approval workflow in Pro. Free continues to close health information forms under the default blocking setting.

Form Marshal ties a record to the handles, labels and types of the reviewed fields. Editing a field outside that list preserves the record. Renaming or changing the type of a reviewed field, or adding a new field that requires review, calls for a new approval. Saving the previous field configuration does not reactivate a voided record.

## Expiry

The exception closes the form at midnight at the start of the selected date in the application's time zone. The earliest choice is tomorrow. The default latest date is 365 calendar days after today. Set `exceptions.max_days` to change the limit for new exceptions.

Enable the Laravel scheduler to run the expiry check every minute. Run `php please form-marshal:expire` to check immediately. The next public submission also checks the deadline and can queue a notice when the scheduler is delayed. Run a queue worker if the site uses an asynchronous queue. The form closes at the deadline regardless of scheduler and queue availability.

The approver and addresses in `exceptions.notify` receive a notice. Form Marshal records deliveries under `storage/form-marshal/expiry` to avoid resending from another request or scheduled check. Use shared storage for the approval files and delivery records when multiple servers handle the site. Use the `static_urls` setting to identify cached form pages so the displayed notice refreshes when approval changes or expires.
