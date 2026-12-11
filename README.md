# Form Marshal for Statamic

Form Marshal finds personal and health information in the fields of native Statamic forms. Open **Tools > Form Marshal** to review findings and count finalized submissions for a site. The addon uses the same scanner as Form Marshal for WordPress.

## Install

Use Statamic 6.44.2 or later in the 6.x series with PHP 8.3 or 8.4.

```sh
composer require bpmore/statamic-form-marshal
php artisan statamic:install
```

Statamic publishes the built Control Panel assets during installation.

### Configure the addon

```sh
php artisan vendor:publish --tag=form-marshal-config
```

Free is the default. To evaluate Pro locally, add `'bpmore/statamic-form-marshal' => 'pro'` to the `addons` array in `config/statamic/editions.php`. On a licensed site, follow [Statamic’s edition setup](https://statamic.dev/addons/building-an-addon#editions).

Pro uses PDO SQLite for its private operation database by default. An existing Laravel database connection can be selected in `config/form-marshal.php`. Run the application queue worker and scheduler for background cleanup and notices.

## Report and editor

- **View Form Marshal report** opens the read-only report. Statamic's site permissions limit the site filter and its form permissions govern who can see submission totals or open the editor.
- On the form's **Edit** and **Configure** pages, the panel shows findings from the saved fields and suggests what to ask instead. Use **Check saved fields** after changing the form.
- **Manage Form Marshal settings** allows editing the Control Panel notice. Saving a blank notice hides it. Sites can provide an initial notice in `config/form-marshal.php`. Pro can load additional rule packs there. Free uses the bundled rules.
- Native form definitions are shared across sites. Each site's counts cover its own finalized submissions.
- Free blocks health information forms. Pro adds editor acknowledgements, expiring exceptions, and checks for sensitive values before storage or email. Add the status tag to your template to show the closure notice. See the [enforcement guide](docs/phase-3-enforcement.md).

Run a scan in a site's terminal:

```sh
php please form-marshal:scan --site=default --json
```

Omit `--site` to scan all sites or add `--form=intake` to scan one form. A scan exits `1` when a health information form lacks a valid exception and `0` when every health information form has a current exception. Invalid form or site names exit `2`. The results use the existing WordPress rules.

## Approvals in Pro

Open **Review approval** in the Form Marshal report or in the form editor. Grant **Acknowledge Form Marshal warnings** to editors who can edit the form, and **Approve Form Marshal exceptions** to reviewers who may grant exceptions. Editors with the acknowledgement permission can confirm that they reviewed high-risk personal information fields. Approvers can grant a health information exception for a saved form. The exception must cover every field listed for review before the form can reopen.

Exceptions expire at midnight at the start of the date shown in the Control Panel, using the site application’s time zone. Enable the Laravel scheduler for expiry notices. See the [approvals guide](docs/phase-4-approvals.md) for permissions, expiry settings and the process for reviewing a new form.

## Clean up stored submissions in Pro

With **Clean up Form Marshal submissions** and access to the form’s submissions, open **Manage submissions** on the selected site. Preview exactly which stored records match before you confirm redaction or deletion, or download a CSV of detection counts. Automatic retention starts off. Set a period per form and site, then use `php please form-marshal:purge --dry-run` to preview the scheduled job. See the [cleanup guide](docs/phase-5-cleanup.md).

## Run the addon tests

From this checkout:

```sh
composer install
composer test
npm ci --ignore-scripts
npm run build
```

The addon suite covers permission boundaries, field classification, the scan command and site counts with flat-file and Eloquent submission storage. The Eloquent driver is a test dependency. Sites can use Form Marshal without installing it.

## Support

Contact [Had A Farm](https://hada.farm/#contact) for help. Include your Statamic and PHP versions and omit submitted answers.

The Statamic addon is proprietary. The standalone [Form Marshal Core](https://github.com/bpmore/form-marshal-core) library is available under the MIT license.
