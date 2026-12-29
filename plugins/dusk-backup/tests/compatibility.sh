#!/usr/bin/env bash
# Called only after the standalone site and the clean-prefix migration target are disposable.
set -euo pipefail
test "$GITHUB_ACTIONS" = true
test "$DUSK_TEST_SITE" = disposable
base=$1
here=$2
cd "$base/site"
test "$(wp option get home)" = http://localhost:8877
test "$(wp --path="$base/fresh-site" option get home)" = https://fresh.example
wp plugin install "$here"/dist/*.zip --activate
plugins=(woocommerce contact-form-7 wordpress-seo classic-editor)
for spec in woocommerce:11.4.2 contact-form-7:6.2.7 wordpress-seo:29.1 classic-editor:1.7.0; do
  slug=${spec%:*}
  wp plugin install "$slug" --version="${spec#*:}"
  wp plugin verify-checksums "$slug" --strict
  cp -R "wp-content/plugins/$slug" "$base/fresh-site/wp-content/plugins/"
done
for dir in "$base/site" "$base/fresh-site"; do
  mkdir -p "$dir/wp-content/mu-plugins"
  cat > "$dir/wp-content/mu-plugins/compat-offline.php" <<'PHP'
<?php
add_filter('pre_wp_mail','__return_false');
add_filter('pre_http_request',static fn()=>new WP_Error('disposable'));
PHP
  wp --path="$dir" plugin activate "${plugins[@]}"
  wp --path="$dir" plugin list --status=active --fields=name,version
done
export DUSK_BACKUP_PASSWORD=$(openssl rand -hex 32)
export DUSK_FIXTURE="$base/compat"
mkdir -m 700 "$DUSK_FIXTURE"
wp --user=operator eval-file "$here/tests/compatibility.php" seed
wp --user=operator eval-file "$here/tests/compatibility.php" backup
wp --user=operator eval-file "$here/tests/compatibility.php" mutate
wp --user=operator eval-file "$here/tests/compatibility.php" restore
wp --user=operator eval-file "$here/tests/compatibility.php" verify
export DUSK_BACKUP_IMPORT_SHA256=$(cat "$DUSK_FIXTURE/sha256")
cd "$base/fresh-site"
before=$(sha256sum wp-config.php)
wp --user=operator eval-file "$here/tests/compatibility.php" migrate
test "$before" = "$(sha256sum wp-config.php)"
wp --user=operator eval-file "$here/tests/compatibility.php" verify
