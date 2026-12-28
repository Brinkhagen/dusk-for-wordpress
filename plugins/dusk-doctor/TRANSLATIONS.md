# Localization status

|Locale|Catalog coverage|Review|
|---|---|---|
|en_US|178 source messages|English admin smoke test, editorial review pending|
|de_DE|178 populated of 178, including 10 JavaScript messages|German admin and script smoke tests, native maintainer review pending|
|Other WordPress locales including RTL|0 bundled|English fallback. Tested with the Arabic core pack for direction only. No language approval claimed.|

Coverage counts include plugin metadata. The German directory copy is in readme-de_DE.txt. The stable readme and plugin still require separate GlotPress approval. No plural placeholders in this extraction. Numeric counts are rendered separately. Date and number output uses WordPress and Intl. The chart groups by site time zone via Intl, with browser fallback for unsupported identifiers. Machine identifiers remain stable. Mail uses the site locale.

From the repository root, extract with WP-CLI 3.0.1 using wp i18n make-pot plugins/dusk-doctor plugins/dusk-doctor/languages/dusk-doctor.pot --exclude=tests,tools --skip-audit. Normalize POT-Creation-Date to the existing catalog timestamp for repeatable comparison. Update the de_DE PO against the template and run tools/build.py. The build rejects missing or fuzzy entries, text domain mismatch and changed placeholders and emits MO and Jed JSON. Directory publication requires separate GlotPress review and removal of local review catalogs.
