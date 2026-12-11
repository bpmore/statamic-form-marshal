# Statamic submission enforcement

## Free blocking

Form Marshal closes native forms classified as health information. A visitor gets a validation message before Statamic saves an answer, creates a temporary upload, or sends mail. The public route checks the form before processing the request. The first-page and final submission events recheck it as Statamic processes the answers. The same policy applies to Forms Pro Automagic submissions.

If a form closes during a multi-page submission, Form Marshal deletes the active visitor's draft when it rejects the next request. It verifies the session, form and draft status first. Other visitors' drafts stay available. If a configured policy cannot load, the public form shows the closure message.

On the Statamic 6.44.2 builder route, the optional guard checks proposed fields before the editor writes them. It uses Statamic's existing editing permission. Turn off `enforcement.block_on_blueprint_save` to allow a risky draft to be saved while keeping the public form closed. Unrecognized editor payloads use Statamic's normal save process, followed by the existing verdict refresh and public submission checks.

## Pro value checks

Select the `pro` edition in the site's [Statamic editions settings](https://statamic.dev/addons/overview#editions). Pro checks submitted fields with the shared detectors. It looks for Social Security numbers, payment cards, medical record numbers, dates of birth in context and health terms near identifiers in the same text value.

The default `reject` mode shows the field's label and keeps rejected values out of the session. Set `enforcement.value_scan` to `redact` to replace flagged text or array items with `[redacted]` before saving or sending mail. Other values stay intact. An unknown mode, including the proposed `log` mode, rejects detected values so there is no mode that saves a known sensitive value unchanged.

The incident log keeps only the form, site, field, detector, severity, action and time. It defaults to private SQLite under `storage/form-marshal/incidents.sqlite`. Set `incidents.connection` to use a named Laravel connection. The daily scheduler removes records older than `incidents.keep_days`, which defaults to 365. Rejections continue if the incident store is unavailable. Redaction falls back to rejection when it cannot save its audit record.

## Show the closure notice

Wrap the current form in the status tag. Leave the existing fields and required-error markup in the form. The closure notice uses a heading and plain text.

```antlers
{{ form_marshal:status form="intake" }}
    {{ if blocked }}
        <section aria-labelledby="intake-closed">
            <h2 id="intake-closed">Form unavailable</h2>
            <p>{{ notice | sanitize }}</p>
        </section>
    {{ else }}
        {{ form:create in="intake" }}
            {{# Keep the existing fields, submit button and error messages here. #}}
        {{ /form:create }}
    {{ /if }}
{{ /form_marshal:status }}
```

The default notice and field messages come from the addon language file. A policy pack or `config/form-marshal.php` can supply a different message. Use plain text. Tell visitors where to go next. Settings managers see a reminder in the report when a custom visitor message has fewer than 40 characters.

## Show inline errors

Use Statamic’s `form:errors` tag for a summary after a failed submission. Render each field’s `error` beside its input in the `form:fields` loop. Use the error element’s ID in the input’s `aria-describedby`, and set `aria-invalid="true"` when there is an error. The example below is for text fields in a single form. Use the appropriate input for each type in your theme. [Statamic’s form error tag](https://statamic.dev/tags/form-errors) and [field tag](https://statamic.dev/tags/form-fields).

```antlers
{{ form:set is="feedback" }}
    {{ if {form:errors} }}
        <section aria-labelledby="feedback-error-summary">
            <h2 id="feedback-error-summary">Check your answers</h2>
            <ul>
                {{ form:errors }}<li>{{ value | sanitize }}</li>{{ /form:errors }}
            </ul>
        </section>
    {{ /if }}
    {{ form:create }}
        {{ form:fields }}
            <label for="feedback-{{ handle }}">{{ display }}</label>
            <input id="feedback-{{ handle }}" name="{{ handle }}" type="text"
                {{ if error }}aria-invalid="true" aria-describedby="feedback-{{ handle }}-error"{{ /if }}>
            {{ if error }}<p id="feedback-{{ handle }}-error">{{ error | sanitize }}</p>{{ /if }}
        {{ /form:fields }}
        <button type="submit">Send feedback</button>
    {{ /form:create }}
{{ /form:set }}
```

## Static caching

With full static caching, wrap the status and form block in Statamic's [nocache tag](https://statamic.dev/tags/nocache) or exclude that page. Add known URLs to `static_urls`, keyed by form handle, to invalidate those pages when the form is saved. A public POST still reaches the submission guard even while older HTML remains visible. Rebuild cached pages after changing a policy file or enforcement settings.

## Verification

- The addon passed 20 tests and 187 assertions on PHP 8.3 and 8.4. Checks covered normal HTML and JSON requests, file-backed session cleanup, Free and Pro features, the native editor save, and flat-file and Eloquent submission storage.
- The official Forms Pro 1.0.1 addon ran 6 tests and 84 assertions on both PHP versions. Those tests covered native and Automagic routes, draft deletion when a form closes, isolation from other drafts, rejected uploads, temporary attachment cleanup and first-page redaction.
- A browser showed the notice with no axe violations in the test content. A normal HTML submission from older form markup showed the error and cleared the answer. The temporary site stored no submission.
- The baseline checker still matched all 41 WordPress snapshots. The previously approved shared rules remain in use.

The value scanner reviews form field values. It does not inspect attachment contents or scan past submissions. The tests did not exercise concurrent submissions or a production web server's cache rewrite rules. Acknowledgements and exceptions are Phase 4.

## Re-run the Forms Pro tests

Install this addon and Forms Pro 1.0.1 in a disposable Statamic site. For this check use Statamic 6.44.2 and enable the official Forms Pro feature locally. From that site's checkout:

```sh
cp /path/to/form-marshal-statamic/tests/phase-3/FormsProEnforcementTest.php tests/Feature/
php vendor/bin/phpunit tests/Feature/FormsProEnforcementTest.php
```

The tests create synthetic forms and capture all mail. They remove their submission and upload fixtures afterward.
