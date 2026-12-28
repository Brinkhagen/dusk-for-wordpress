# Localization status

|Locale|Catalog coverage|Review|
|---|---|---|
|en_US|136 source messages|English admin smoke test, editorial review pending|
|de_DE|136 populated of 136, including 8 JavaScript messages|German admin and script smoke tests, native maintainer review pending|
|Other WordPress locales including RTL|0 bundled|English fallback. No language approval claimed.|

Coverage counts include plugin metadata. Readme localization is separate and pending. No plural placeholders in this extraction. Numeric counts are rendered separately. Date and number output uses WordPress and Intl. The chart currently groups days in the browser time zone. Machine identifiers remain stable. Mail uses the site locale.

From the repository root, extract with WP-CLI 3.0.1 using wp i18n make-pot plugins/dusk-doctor plugins/dusk-doctor/languages/dusk-doctor.pot --exclude=tests,tools --skip-audit. Normalize POT-Creation-Date to the existing catalog timestamp for repeatable comparison. Update the de_DE PO against the template and run tools/build.py. The build rejects missing or fuzzy entries and emits MO and Jed JSON. Directory publication requires separate GlotPress review and removal of local review catalogs.
