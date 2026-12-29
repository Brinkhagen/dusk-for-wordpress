# Submission checklist

Review only. Version 1.0.0-dev is unchanged. No deployment, publication, SVN import, tag or merge is authorized.

- [ ] Match COMMIT.txt to the reviewed branch head. Verify the outer digest from an independent channel, extract into a private directory and run `sha256sum -c SHA256SUMS.txt`. A digest alone does not establish authorship.
- [ ] Repeat builds from a clean checkout with `python3 review.py /path/to/wp-cli.phar --kit`. Compare the two plugin ZIPs and recovery hashes. The wporg ZIP is deliberately byte-identical to the installable ZIP. Only that plugin tree is a directory candidate. Never upload the outer bundle, private recovery tools, source archive or operator records.
- [ ] Inspect LICENSE, NOTICE, third-party notices, readme, external service disclosures, support links and slug. Reconcile WordPress.org rules and tested versions immediately before submission.
- [ ] Confirm fresh installation, upgrade with the previous generation retained, rollback and uninstall on supported hosts. Repeat the checks in QA.md for the exact proposed stable package.
- [ ] Review the four directory screenshots against the proposed build. Keep banners, icons and screenshots in the separate directory assets tree. Review de_DE and request language pack review for other targets.
- [ ] Resolve or explicitly disposition all gaps in coverage.md. Obtain independent security, accessibility, provider and operational acceptance. Record sign-off against immutable hashes.
- [ ] Obtain explicit owner authorization before changing versions, merging, publishing or submitting. Rebuild and revalidate after any change.
