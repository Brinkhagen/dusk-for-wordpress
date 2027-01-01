# Translation work files

The [inventory](wordpress-locales.csv) combines the WP-CLI [installable core list](locales.csv), [WordPress Polyglots teams](https://make.wordpress.org/polyglots/teams/) and [core translation sets](https://translate.wordpress.org/api/projects/wp/dev/). The flags identify team and project membership. Only distinct WordPress locale identifiers are counted. The Latin set had no WP locale in the project response. No identifier was invented.

Plural counts and expressions follow the [GlotPress locale definitions](https://plugins.svn.wordpress.org/glotpress/trunk/locales/locales.php) published by the GlotPress contributors under the GPL. Formal, informal and Serbian Latin variants inherit their base locale's rule. Refresh this snapshot before submission and confirm with the language teams.

Run `python3 review.py /path/to/wp-cli.phar --kit` on a clean commit. Of 210 locales, en_US is the POT source and de_DE is a development PO with 183 extracted entries, MO, JavaScript JSON and draft readme. The other 208 PO files under catalogs/ contain the same sources and empty locale-specific translation slots. They are editing aids only. Do not install them or count them as translations. No language packs are published. English readme.txt is in the plugin ZIP.

Check each completed translation for placeholders, plural forms, layout, terminology and accessibility. Review directory strings separately with the local team. Regenerate after source changes using tests/catalog.py following WP-CLI string extraction.
