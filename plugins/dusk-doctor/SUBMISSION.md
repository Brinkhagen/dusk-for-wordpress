# DUSK Doctor 1.0.0 submission checklist

Keep PR #20 open until explicit maintainer approval. No upload, tag or publication is automated by this checklist.

1. Review the exact PR commit, QA.md, PLUGIN-CHECK.md, SECURITY.md, NOTICE and RECOVERY.md. Check the directory slug, contributor ownership and pending trademark or directory requests with the submitting WordPress.org account. The proposed slug is dusk-doctor. The contributor is brinkhagen, the author is BRINKHAGEN and the product website is https://duskcms.org/.
2. Run tools/build.py twice from the repository root with and without --directory, then tools/distribution.py. Match SHA-256 values to the review bundle. The ordinary package contains the German runtime. The directory variant omits local translations. Neither plugin archive includes Python or the private vault.
3. Before public distribution, review assistive technology output, translated labels and the German readme. Recheck the latest supported WordPress version and Plugin Check at submission time. Use the private staging checklists before recommending recovery.
4. Only after approval, submit dusk-doctor-1.0.0-wporg.zip at https://wordpress.org/plugins/developers/add/. Explain the custom journal, argument-free diagnostic trace, local CLI tools, optional staging MU helper, license attribution and separate host utility. Respond to directory feedback before publishing.
5. The assets ZIP contains the directory assets folder, separate from plugin code. After acceptance, check assigned SVN paths, stable tag and the four screenshot captions. Submit readme-de_DE.txt material and the reviewed German catalog through the corresponding translation projects. The host ZIP contains the standalone Linux recovery tool for private use. Do not copy it to the web root.
