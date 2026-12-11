# Control Panel accessibility checks

## Phase 2

On the disposable Statamic 6.44.2 site, axe reported zero WCAG 2 A, WCAG 2 AA, or WCAG 2.1 AA violations in the Form Marshal report and editor panel. The editor panel was checked at desktop width and at 390 pixels. The scan covered the addon's controls and output inside Statamic.

A keyboard walkthrough focused the risk filter, selected a risk, tabbed to **Apply filters**, and submitted with Enter. The filtered report contained only the matching form. The table exposed its caption and column headers. The editor showed the same findings on **Edit** and **Configure**. The saved notice appeared on the form screen.

Repeat these checks for the visitor errors and the new screens in later phases. The current pass used synthetic text fields.

## Phase 3

A local Chrome check of the public closure notice returned zero WCAG 2 A, WCAG 2 AA, and WCAG 2.1 AA violations in the test content. A regular HTML form rendered its closure heading and notice after the POST. The blocked input was empty after the redirect.

## Phase 4

In Chrome on the disposable Statamic site, axe reported zero WCAG 2 A, WCAG 2 AA, or WCAG 2.1 AA violations in the checked report, approval screens, and form editor panel. The approval screens were checked at desktop and 390-pixel widths. The browser checks covered opening a review from the report, selecting specific fields by keyboard, submitting an exception and an acknowledgement, and reading the resulting approval status and history.

## Phase 5

Chrome and axe reported zero WCAG 2 A, WCAG 2 AA, or WCAG 2.1 AA violations in the checked report, cleanup screen, and confirmation dialog. The cleanup screen was checked at desktop and 390-pixel widths. The keyboard check opened the dialog, kept focus inside it with Tab and Shift+Tab, returned focus to the trigger after Escape, and confirmed changes with Enter. The browser run verified redaction, exact counts for deletion, a metadata-only CSV download, and saved retention settings using synthetic submissions.

## Phase 6

In Chrome on the disposable Greenhouse copy, axe reported zero WCAG 2 A, WCAG 2 AA, or WCAG 2.1 AA violations in the checked Free and Pro reports, editor panel, exception and acknowledgement screens, cleanup screen and dialog, and public inline validation. The editor and cleanup screen were also checked at 390 pixels. Keyboard checks covered applying a site filter, reviewing an exception, recording an acknowledgement, and opening and dismissing a cleanup dialog. The dialog kept focus inside and restored it to the trigger. With JavaScript disabled, the closed form showed its heading and notice. The rejected-answer fixture showed a summary and linked the visible field error to the input.
