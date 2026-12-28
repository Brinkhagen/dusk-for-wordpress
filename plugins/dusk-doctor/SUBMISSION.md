# DUSK Doctor 1.0.0 submission checklist

Keep PR #20 open until explicit maintainer approval. No upload, tag or publication is automated by this checklist.

1. Review the exact PR commit, QA.md, PLUGIN-CHECK.md, SECURITY.md, NOTICE and RECOVERY.md. Check the directory slug, contributor ownership and pending trademark or directory requests with the submitting WordPress.org account. The proposed slug is dusk-doctor. The contributor is brinkhagen, the author is BRINKHAGEN and the product website is https://duskcms.org/.
2. Run tools/build.py twice from the repository root with and without --directory, then tools/distribution.py. Match SHA-256 values to the review bundle. The ordinary package contains the German runtime. The directory variant omits local translations. Neither plugin archive includes Python or the private vault.
3. Before public distribution, review assistive technology output, translated labels and the German readme. Recheck the latest supported WordPress version and Plugin Check at submission time. Use the private staging checklists before recommending recovery.
4. Only after approval, submit dusk-doctor-1.0.0-wporg.zip at https://wordpress.org/plugins/developers/add/. Explain the custom journal, argument-free diagnostic trace, local CLI tools, optional staging MU helper, license attribution and separate host utility. Respond to directory feedback before publishing.
5. The assets ZIP contains the directory assets folder, separate from plugin code. After acceptance, check assigned SVN paths, stable tag and the four screenshot captions. Submit readme-de_DE.txt material and the reviewed German catalog through the corresponding translation projects. The host ZIP contains the standalone Linux recovery tool for private use. Do not copy it to the web root.

## Submission review for PR #20

The directory candidate is dusk-doctor-1.0.0-wporg.zip. SHA-256 is 7dad17c69456af77d93d1dabc5496a0ed9f954972e6ac63b30f991f93e8197ae. A new build that changes this value needs a new package review. Use the reviewed commit listed in PR #20.

|Check|Evidence and decision|
|---|---|
|Package|23 entries under dusk-doctor, valid ZIP integrity, stable tag and header 1.0.0, PHP 8.2+, WordPress 6.6 through tested 7.2. No host scripts, test fixtures or bundled language packs in the directory ZIP.|
|Identity|The DUSK site, BRINKHAGEN site and brinkhagen contributor profile resolved. Only the submitting account can confirm its authority, proposed slug and any existing submission.|
|Rights|The two source files named in NOTICE were checked against the supplied 1.2.3 archive. Header and upstream readme declare GPLv2 or later. Modified routines are credited. LICENSE and NOTICE ship in both builds. The logo matches branding/logo.svg.|
|Security|Reviewed privileged routes, capability and nonce checks, one-use staging grants, storage, output escaping, host boundaries and cleanup. Anonymous and subscriber denials, event privacy, confirmation checks and recovery refusals have regression tests. No unresolved submission-blocking finding in this review. No guarantee for arbitrary hosts or third-party code.|
|Features|See QA.md and the PR checks. The public descriptions scope browser monitoring to administrators and recovery to a previous snapshot. Backup uses a development adapter. Bridge 0.9.5 has no inference API. No provider delivery, full companion restore or production cutover is promised.|
|Languages and accessibility|180 German entries including 12 JS messages, no fuzzy entries. English directory source, separate German copy. Developer tests include virtual speech and keyboard access. Native desktop screen-reader review and directory translation approval remain separate.|
|WordPress.org|Reviewed the [detailed guidelines](https://developer.wordpress.org/plugins/wordpress-org/detailed-plugin-guidelines/) and [submission screen](https://wordpress.org/plugins/developers/add/). The 27 plugin advisories remain visible for directory review. No approval, reservation, upload or publication is implied.|

The recommendation covers submission for review only. Obtain explicit owner authorization before merging or uploading. The owner should check the authenticated submission screen and any prior submissions before uploading. Keep directory approval and release as separate decisions.
