#!/usr/bin/env bash
# Runs only on a fresh hosted runner. Never reuse an existing installation.
set -euo pipefail
test "${GITHUB_ACTIONS:-}" = true
work=$(mktemp -d)
site="$work/site"
mkdir -m 700 "$site" "$work/private"
password=$(openssl rand -hex 24)
echo "::add-mask::$password"
export MYSQL_ROOT_PASSWORD="$password"
container=$(docker run --detach -e MYSQL_ROOT_PASSWORD -e MYSQL_DATABASE=dusk -p 127.0.0.1::3306 "$1")
trap 'docker rm -fv "$container" >/dev/null' EXIT
port=$(docker port "$container" 3306/tcp | cut -d: -f2)
export MYSQL_PWD="$password"
for try in {1..60}; do
  if mysql -h127.0.0.1 -P"$port" -uroot -e 'SELECT VERSION()' 2>/dev/null; then break; fi
  sleep 2
done
mysql -h127.0.0.1 -P"$port" -uroot -e 'SELECT VERSION()'
python3 tests/native.py "${1%%:*}" "$container"
wp i18n make-pot . languages/dusk-backup.pot --exclude=dist,tests,docs
python3 tests/catalog.py
wp i18n make-mo languages "$work/language-check"
git diff --exit-code -- languages
python3 build.py dist
here=$PWD
cd "$site"
wp core download --version="$2"
wp config create --dbname=dusk --dbuser=root --dbpass="$password" --dbhost="127.0.0.1:$port" --dbprefix=qa7_ --skip-salts
wp config set DISABLE_WP_CRON true --raw
wp core install --url=http://localhost:8877 --title=DUSK --admin_user=operator --admin_email=qa@example.org --admin_password="$password" --skip-email
wp core version
wp plugin install "$here"/dist/*.zip --activate
export DUSK_TEST_SITE=disposable
wp eval-file "$here/tests/setup.php"
wp config set DUSK_BACKUP_DIR "$work/private"
wp config set DUSK_BACKUP_PUBLIC_ROOT "$site"
wp eval-file "$here/tests/wordpress.php"
wp eval-file "$here/tests/schedules.php"
wp option update dusk_offline before
mysql -h127.0.0.1 -P"$port" -uroot dusk -e "CREATE TABLE qa7_rescue(id INT PRIMARY KEY, label VARCHAR(100) NOT NULL, UNIQUE KEY label_key (label)) ENGINE=InnoDB; INSERT INTO qa7_rescue VALUES(1,'offline');"
archive=$(wp dusk-backup create --mode=database | php -r 'echo json_decode(stream_get_contents(STDIN),true)["id"];')
wp option update dusk_offline after
mysql -h127.0.0.1 -P"$port" -uroot dusk -e 'DROP TABLE qa7_rescue'
unzip -q "$here"/dist/recovery/*.zip -d "$work/kit"
mv wp-load.php wp-load.testing
export DUSK_DB_PORT="$port" DUSK_DB_NAME=dusk DUSK_DB_USER=root DUSK_DB_PREFIX=qa7_ DUSK_DB_PASSWORD="$password"
printf '%s\n' "$archive" | php "$work/kit/dusk-recovery/recovery.php" "$site" "$work/private" "$archive" database
test "$(mysql -h127.0.0.1 -P"$port" -uroot -N dusk -e 'SELECT label FROM qa7_rescue WHERE id=1')" = offline
echo "Standalone custom table reconstruction passed"
mv wp-load.testing wp-load.php
test "$(wp option get dusk_offline)" = before
echo "Standalone database recovery passed"
wp option update dusk_offline pending
code=0
DUSK_TEST_ARCHIVE="$archive" wp eval-file "$here/tests/sql-interruption.php" || code=$?
test "$code" = 137
test -s "$work/private/restore.intent"
test "$(wp option get dusk_offline)" = pending
if wp dusk-backup restore --id="$archive" --mode=database --yes; then exit 1; fi
wp dusk-backup restore --id="$archive" --mode=database --resume --yes
test ! -e "$work/private/restore.intent"
test "$(wp option get dusk_offline)" = before
echo "Interrupted SQL restore, transaction rollback, replay guard and recovery passed"
wp option update dusk_offline second
code=0
DUSK_TEST_ARCHIVE="$archive" DUSK_TEST_BOUNDARY=after wp eval-file "$here/tests/sql-interruption.php" || code=$?
test "$code" = 137
test -s "$work/private/restore.intent"
test "$(wp option get dusk_offline)" = before
wp dusk-backup restore --id="$archive" --mode=database --resume --yes
test ! -e "$work/private/restore.intent"
test "$(wp option get dusk_offline)" = before
echo "Post-commit interruption and idempotent replay passed"
wp option update dusk_offline crash
barrier="$work/restore-blocked"
DUSK_TEST_ARCHIVE="$archive" DUSK_TEST_BOUNDARY=daemon DUSK_TEST_BARRIER="$barrier" wp eval-file "$here/tests/sql-interruption.php" &
client=$!
for try in {1..300}; do
  if test -f "$barrier"; then break; fi
  sleep .1
done
test -f "$barrier"
docker kill --signal KILL "$container"
rm "$barrier"
if wait "$client"; then exit 1; fi
test -s "$work/private/restore.intent"
docker start "$container"
port=$(docker port "$container" 3306/tcp | cut -d: -f2)
export DUSK_DB_PORT="$port"
for try in {1..60}; do
  if mysql -h127.0.0.1 -P"$port" -uroot -e 'SELECT VERSION()' 2>/dev/null; then break; fi
  sleep 2
done
wp config set DB_HOST "127.0.0.1:$port"
test "$(wp option get dusk_offline)" = crash
wp dusk-backup restore --id="$archive" --mode=database --resume --yes
test ! -e "$work/private/restore.intent"
test "$(wp option get dusk_offline)" = before
echo "Database server SIGKILL, InnoDB crash recovery and explicit replay passed"
mysql -h127.0.0.1 -P"$port" -uroot dusk -e 'DROP TABLE qa7_rescue'
mkdir "$work/limited"
sudo mount -t tmpfs -o size=8m,mode=0700,uid="$(id -u)" tmpfs "$work/limited"
trap 'sudo umount "$work/limited"; docker rm -fv "$container" >/dev/null' EXIT
DUSK_LIMITED_VAULT="$work/limited" wp eval-file "$here/tests/database.php"
sudo umount "$work/limited"
trap 'docker rm -fv "$container" >/dev/null' EXIT
DUSK_BACKUP_PASSWORD="$password" wp eval-file "$here/tests/site.php"
export DUSK_TEST_TRANSFER="$work/transfer"
mkdir -m 700 "$DUSK_TEST_TRANSFER" "$work/destination" "$work/target-vault"
editorial=$(wp --user=operator post create --post_type=page --post_title='Original page' --post_content='Original text' --post_status=draft --porcelain)
newasset=wp-content/themes/dusktest/added.css
asset=wp-content/themes/dusktest/screen.css
mkdir -p wp-content/themes/dusktest
echo original > "$asset"
echo unchanged > wp-content/themes/dusktest/other.css
wp eval-file "$here/tests/transfer.php" source
mysql -h127.0.0.1 -P"$port" -uroot -e 'CREATE DATABASE fresh'
fresh=(python3 "$work/kit/dusk-recovery/install.py" "$work/transfer/package.zip" "$(cat "$work/transfer/digest")" "$work/fresh-site" "$work/fresh-private" https://fresh.example --confirm-host fresh.example)
if "${fresh[@]}"; then exit 1; fi
test ! -e "$work/fresh-site"
DUSK_DB_NAME=fresh "${fresh[@]}"
test "$(wp --path="$work/fresh-site" option get home)" = https://fresh.example
wp --path="$work/fresh-site" user get 1 --field=roles | grep administrator
cmp transfer.bin "$work/fresh-site/transfer.bin"
test "$(wp --path="$work/fresh-site" eval 'global $wpdb;echo $wpdb->get_var("SELECT label FROM wp_dusk_inventory");')" = custom
python3 "$work/kit/dusk-recovery/install.py" "$work/transfer/package.zip" "$(cat "$work/transfer/digest")" "$work/staged-site" "$work/staged-private" https://stage.example --confirm-host stage.example --stage --provision-local-db
staged=$(wp --path="$work/staged-site" config get DB_NAME)
test "$(wp --path="$work/staged-site" config get DB_USER)" != root
[[ "$staged" =~ ^dusk[a-f0-9]{20}$ ]]
wp --path="$work/staged-site" eval 'global $wpdb;$wpdb->suppress_errors();if ($wpdb->query("SELECT * FROM dusk.qa7_options LIMIT 1")!==false) exit(1);'
echo "Dedicated stage database provisioning and denial of source access passed"
test "$(wp --path="$work/staged-site" option get dusk_backup_stage_source)" = "$(cat "$work/transfer/digest")"
test "$(wp --path="$work/staged-site" option get blog_public)" = 0
stage_tool=(python3 "$work/kit/dusk-recovery/stage.py" "$work/staged-private")
"${stage_tool[@]}" status
bash "$here/tests/stage-https.sh" "$work"
sql_stage=(mysql -h127.0.0.1 -P"$port" -uroot -N "$staged")
owner=$("${sql_stage[@]}" -e 'SELECT owner_id FROM dusk_stage_identity')
"${sql_stage[@]}" -e "UPDATE dusk_stage_identity SET owner_id='different'"
if "${stage_tool[@]}" pause --confirm-origin https://stage.example; then exit 1; fi
"${sql_stage[@]}" -e "UPDATE dusk_stage_identity SET owner_id='$owner'"
if "${stage_tool[@]}" pause --confirm-origin https://different.example; then exit 1; fi
"${stage_tool[@]}" pause --confirm-origin https://stage.example
test ! -e "$work/staged-site"
"${stage_tool[@]}" resume --confirm-origin https://stage.example
test -e "$work/staged-site/wp-config.php"
mkdir -p "$work/staged-site/wp-content/mu-plugins"
cat > "$work/staged-site/wp-content/mu-plugins/test-interruption.php" <<'PHP'
<?php
if (getenv('DUSK_STAGE_KILL')==='disposable') {
    add_filter('query',static function($sql){
        if (str_starts_with($sql,'INSERT INTO `wp_options`') && is_file(DUSK_BACKUP_DIR.'/restore.intent')) posix_kill(getmypid(),9);
        return $sql;
    });
}
PHP
python3 - "$work/transfer" <<'PY'
from pathlib import Path
from zipfile import ZipFile
import shutil,json,sys
folder=Path(sys.argv[1])
shutil.copyfile(folder/'package.zip',folder/'other-source.zip')
with ZipFile(folder/'other-source.zip','a') as z:
    meta=json.loads(z.comment)
    meta['origin']['home']='https://different.example'
    z.comment=json.dumps(meta).encode()
PY
other="$work/transfer/other-source.zip"
if "${stage_tool[@]}" refresh --confirm-origin https://stage.example --archive "$other" --sha256 "$(sha256sum "$other" | cut -d' ' -f1)" >"$work/refusal" 2>&1; then exit 1; fi
grep -F 'stage source installation changed' "$work/refusal"
test ! -e "$work/staged-private/restore.intent"
if DUSK_STAGE_KILL=disposable "${stage_tool[@]}" refresh --confirm-origin https://stage.example --archive "$work/transfer/package.zip" --sha256 "$(cat "$work/transfer/digest")"; then exit 1; fi
test -s "$work/staged-private/restore.intent"
"${stage_tool[@]}" status | grep 'refresh pending'
if "${stage_tool[@]}" pause --confirm-origin https://stage.example; then exit 1; fi
if "${stage_tool[@]}" refresh --confirm-origin https://stage.example --archive "$work/transfer/package.zip" --sha256 wrong; then exit 1; fi
"${stage_tool[@]}" refresh --confirm-origin https://stage.example --archive "$work/transfer/package.zip" --sha256 "$(cat "$work/transfer/digest")"
test ! -e "$work/staged-private/restore.intent"
echo "Interrupted stage refresh, wrong pin denial and replay passed"
if "${stage_tool[@]}" retire --confirm-origin https://stage.example; then exit 1; fi
"${stage_tool[@]}" pause --confirm-origin https://stage.example
if "${stage_tool[@]}" retire --confirm-origin https://stage.example --remove-tables dusk; then exit 1; fi
"${sql_stage[@]}" -e 'CREATE TABLE unexpected (id INT)'
if "${stage_tool[@]}" retire --confirm-origin https://stage.example --remove-tables "$staged"; then exit 1; fi
test -e "$work/staged-private/stage.paused/wp-config.php"
"${sql_stage[@]}" -e 'DROP TABLE unexpected'
# Terminate the real cleanup after the signed retirement intent and initial unlinks.
code=0
python3 - "$work/kit/dusk-recovery" "$work/staged-private" "$staged" <<'PY' || code=$?
import os, signal, sys
from pathlib import Path
assert os.environ.get('GITHUB_ACTIONS')=='true' and os.environ.get('DUSK_TEST_SITE')=='disposable'
sys.path.insert(0,sys.argv[1])
import stage
vault=Path(sys.argv[2])
held=vault/'stage.paused'
assert held.is_dir()
removed=0
def stop(event,args):
    global removed
    if event=='os.remove' and args[1]>=0 and Path(os.readlink('/proc/self/fd/'+str(args[1]))).is_relative_to(held):
        removed+=1
        if removed==6:
            os.kill(os.getpid(),signal.SIGKILL)
sys.addaudithook(stop)
stage.manage(vault,'retire','https://stage.example',remove_tables=sys.argv[3])
PY
test "$code" = 137
"${stage_tool[@]}" status | grep retiring
if "${stage_tool[@]}" retire --confirm-origin https://stage.example --remove-tables dusk; then exit 1; fi
"${stage_tool[@]}" retire --confirm-origin https://stage.example --remove-tables "$staged"
echo "Interrupted retirement and exact confirmation replay passed"
test -z "$("${sql_stage[@]}" -e 'SHOW TABLES')"
test ! -e "$work/staged-private/stage.paused"
test -e "$work/staged-private/auth.key"
echo "Automatic guarded stage deployment, pause, resume, refresh and retirement passed"
echo "Fresh single-site deployment and nonempty database rejection passed"
(
  cd "$work/destination"
  wp core download --version="$2"
  wp config create --dbname=dusk --dbuser=root --dbpass="$password" --dbhost="127.0.0.1:$port" --dbprefix=target_ --skip-salts
  wp config set DUSK_BACKUP_DIR "$work/target-vault"
  wp config set DUSK_BACKUP_PUBLIC_ROOT "$work/destination"
  wp config set DISABLE_WP_CRON true --raw
  wp core install --url=https://target.example --title=Destination --admin_user=operator --admin_email=qa@example.org --admin_password="$password" --skip-email
  wp plugin install "$here"/dist/*.zip --activate
  export DUSK_BACKUP_IMPORT_SHA256=$(cat "$DUSK_TEST_TRANSFER/digest")
  wp eval-file "$here/tests/transfer.php" destination
  test "$(wp option get siteurl)" = https://target.example
  wp user get 1 --field=roles | grep administrator
  wp config set WP_ENVIRONMENT_TYPE staging
  wp config set DUSK_BACKUP_STAGE true --raw
  wp option update dusk_transfer changed
  wp dusk-backup stage --archive="$DUSK_TEST_TRANSFER/package.zip" --yes >/dev/null
  wp eval 'if ("0" !== get_option("blog_public") || !is_wp_error(wp_remote_get("https://target.invalid/")) || !is_array(get_option("dusk_transfer")) || false !== apply_filters("pre_wp_mail",null,[])) { exit(1); }'
  echo "Staging clone, mail and HTTP isolation, and noindex option passed"
  wp option update blogname 'Reviewed title'
  wp option update posts_per_page 17
  wp --user=operator post update "$editorial" --post_title='Reviewed page' --post_content='https://target.example/content'
  echo added > "$newasset"
  wp eval '$point=Dusk\Backup\Plugin::vault()->run("create",["mode"=>"database"]); echo $point["id"]." ".$point["sha256"].PHP_EOL;' > "$work/data-stage"
  echo reviewed > "$asset"
  echo unselected > wp-content/themes/dusktest/other.css
  wp eval '$point=Dusk\Backup\Plugin::vault()->run("create",["mode"=>"files"]); echo $point["id"]." ".$point["sha256"].PHP_EOL;' > "$work/staged"
)
(
  read -r data_id data_digest < "$work/data-stage"
  export DUSK_BACKUP_IMPORT_SHA256="$data_digest"
  id=$(wp dusk-backup import --archive="$work/target-vault/$data_id.zip" | php -r 'echo json_decode(stream_get_contents(STDIN),true)["id"];')
  promote=(wp --user=operator dusk-backup promote-data --id="$id")
  if "${promote[@]}" --options=admin_email --preview; then exit 1; fi
  "${promote[@]}" --options=blogname --preview
  "${promote[@]}" --posts="$editorial" --preview
  wp --user=operator post update "$editorial" --post_title='Concurrent'
  if "${promote[@]}" --options=blogname --posts="$editorial" --yes; then exit 1; fi
  test "$(wp option get blogname)" = DUSK
  test "$(wp post get "$editorial" --field=post_title)" = Concurrent
  wp --user=operator post update "$editorial" --post_title='Original page'
  "${promote[@]}" --posts="$editorial" --yes
  test "$(wp post get "$editorial" --field=post_title)" = 'Reviewed page'
  test "$(wp post get "$editorial" --field=post_content)" = 'http://localhost:8877/content'
  echo "Selective staged post update, URL mapping and conflict rollback passed"
  original=$(wp option get posts_per_page)
  wp option update posts_per_page 18
  if "${promote[@]}" --options=blogname,posts_per_page --yes; then exit 1; fi
  test "$(wp option get blogname)" = DUSK
  wp option update posts_per_page "$original"
  "${promote[@]}" --options=blogname --yes
  test "$(wp option get blogname)" = 'Reviewed title'
  test "$(wp option get posts_per_page)" = "$original"
  echo "Selective settings promotion, forbidden field, conflict and rollback passed"
  read -r stage_id stage_digest < "$work/staged"
  export DUSK_BACKUP_IMPORT_SHA256="$stage_digest"
  id=$(wp dusk-backup import --archive="$work/target-vault/$stage_id.zip" | php -r 'echo json_decode(stream_get_contents(STDIN),true)["id"];')
  test -n "$id"
  if wp dusk-backup promote --id="$id" --paths="$asset" --preview; then exit 1; fi
  if wp --user=operator dusk-backup promote --id="$id" --paths=wp-config.php --preview; then exit 1; fi
  wp --user=operator dusk-backup promote --id="$id" --paths="$asset" --preview
  test "$(cat "$asset")" = original
  echo conflict > "$asset"
  if wp --user=operator dusk-backup promote --id="$id" --paths="$asset" --yes; then exit 1; fi
  test "$(cat "$asset")" = conflict
  echo original > "$asset"
  wp --user=operator dusk-backup promote --id="$id" --paths="$asset" --yes
  test "$(cat "$asset")" = reviewed
  if wp --user=operator dusk-backup promote --id="$id" --paths="$newasset" --preview; then exit 1; fi
  wp --user=operator dusk-backup promote --id="$id" --paths="$newasset" --add --yes
  test "$(cat "$newasset")" = added
  if wp --user=operator dusk-backup promote --id="$id" --paths="$newasset" --add --preview; then exit 1; fi
  echo "New asset opt-in and collision guard passed"
  test "$(cat wp-content/themes/dusktest/other.css)" = unchanged
  echo "Selective staging promotion, preview, permission checks and three-way conflict rejection passed"
)
if [ "$2" = latest ]; then
  wp plugin install plugin-check --version=2.2.0 --activate
  wp plugin check dusk-backup --format=json
  php wp-content/plugins/plugin-check/vendor/bin/phpcs --standard=WordPress wp-content/plugins/dusk-backup --extensions=php
  wp plugin deactivate plugin-check
fi
wp plugin deactivate dusk-backup
wp plugin activate dusk-backup
wp plugin deactivate dusk-backup
wp plugin uninstall dusk-backup
wp eval 'if (get_option("dusk_backup_plan") || wp_next_scheduled("dusk_backup_tick")) { exit(1); }'
test -s "$work/private/auth.key"
mkdir -m 700 "$work/network" "$work/network-vault"
cd "$work/network"
wp core download --version="$2"
wp config create --dbname=dusk --dbuser=root --dbpass="$password" --dbhost="127.0.0.1:$port" --dbprefix=netqa_ --skip-salts
wp config set DUSK_BACKUP_DIR "$work/network-vault"
wp config set DUSK_BACKUP_PUBLIC_ROOT "$work/network"
wp config set DISABLE_WP_CRON true --raw
wp core multisite-install --url=http://network.example --title=Network --admin_user=operator --admin_email=qa@example.org --admin_password="$password" --skip-email
wp site create --slug=child --title=Child --email=qa@example.org
wp plugin install "$here"/dist/*.zip
wp plugin activate dusk-backup --network
wp eval-file "$here/tests/network.php"

wp option update dusk_network_url http://network.example/child/
wp eval '$item=Dusk\Backup\Plugin::vault()->run("create"); echo $item["id"]." ".$item["sha256"].PHP_EOL;' > "$work/net-source"
read -r net_id net_digest < "$work/net-source"
export DUSK_BACKUP_IMPORT_SHA256="$net_digest"
net_archive="$work/network-vault/$net_id.zip"
mkdir -m 700 "$work/newnetwork" "$work/newnetwork-vault"
cd "$work/newnetwork"
wp core download --version="$2"
wp config create --dbname=dusk --dbuser=root --dbpass="$password" --dbhost="127.0.0.1:$port" --dbprefix=destnet_ --skip-salts
wp config set DUSK_BACKUP_DIR "$work/newnetwork-vault"
wp config set DUSK_BACKUP_PUBLIC_ROOT "$work/newnetwork"
wp config set DISABLE_WP_CRON true --raw
wp core multisite-install --subdomains --url=http://newnet.example --title=Destination --admin_user=operator --admin_email=qa@example.org --admin_password="$password" --skip-email
wp plugin install "$here"/dist/*.zip
wp plugin activate dusk-backup --network
if wp --user=operator dusk-backup network-migrate --archive="$net_archive" --yes; then exit 1; fi
wp site create --slug=child --title=Child --email=qa@example.org
if wp dusk-backup network-migrate --archive="$net_archive" --yes; then exit 1; fi
wp --user=operator dusk-backup network-migrate --archive="$net_archive" --yes
test "$(wp option get dusk_network_url)" = http://child.newnet.example/
test "$(wp --url=http://child.newnet.example/ option get dusk_network_test)" = 'subsite data'
wp site list --field=domain | grep -Fx newnet.example
wp --url=http://child.newnet.example/ user get network-member --field=roles | grep administrator
echo "Directory to subdomain network migration, child data, roles, topology and privilege checks passed"
wp eval '$item=Dusk\Backup\Plugin::vault()->run("create"); echo $item["id"]." ".$item["sha256"].PHP_EOL;' > "$work/net-return"
read -r return_id return_digest < "$work/net-return"
cd "$work/network"
DUSK_BACKUP_IMPORT_SHA256="$return_digest" wp --user=operator dusk-backup network-migrate --archive="$work/newnetwork-vault/$return_id.zip" --yes
test "$(wp option get dusk_network_url)" = http://network.example/child/
test "$(wp --url=http://network.example/child/ option get dusk_network_test)" = 'subsite data'
wp --url=http://network.example/child/ user get network-member --field=roles | grep administrator
echo "Subdomain to directory migration and child access passed"

kit="$work/kit/dusk-recovery"
wp site create --slug=stories --title=Stories --email=qa@example.org
stories=$(wp --url=http://network.example/stories/ eval 'echo get_current_blog_id();')
wp --url=http://network.example/stories/ post delete $(wp --url=http://network.example/stories/ post list --post_type=post,page --format=ids) --force
wp --url=http://network.example/stories/ post create --post_type=post --post_title='Dusk story' --post_name=dusk-story --post_status=publish --post_content='http://network.example/stories/link'
if wp eval-file "$kit/sites.php" extract "$stories" "$work/stories.json"; then exit 1; fi
export DUSK_BACKUP_IMPORT_SHA256=$(wp --user=operator eval-file "$kit/sites.php" extract "$stories" "$work/stories.json")
cd "$work/newnetwork"
wp --user=operator eval-file "$kit/sites.php" preview 2 "$work/stories.json"
DUSK_CONFIRM_SITE=http://child.newnet.example wp --user=operator eval-file "$kit/sites.php" merge 2 "$work/stories.json"
if wp --user=operator eval-file "$kit/sites.php" preview 2 "$work/stories.json"; then exit 1; fi
wp --url=http://child.newnet.example post list --name=dusk-story --post_status=draft --field=post_content | grep child.newnet.example/link
cd "$work/fresh-site"
DUSK_CONFIRM_SITE=https://fresh.example wp --user=operator eval-file "$kit/sites.php" merge 1 "$work/stories.json"
wp post list --name=dusk-story --post_status=draft --field=post_content | grep fresh.example/link
echo "Network content extraction, cross-network merge, duplicate guard and single-site import passed"

cd "$work/network"
wp --url=http://network.example/stories/ --user=operator eval '
$id=get_posts(["name"=>"dusk-story"])[0]->ID;
wp_update_post(["ID"=>$id,"post_name"=>"illustrated","post_author"=>1]);
add_post_meta($id,"dusk_color","navy");
$a=wp_insert_comment(["comment_post_ID"=>$id,"comment_approved"=>1,"comment_author"=>"Reader","comment_content"=>"Parent"]);
wp_insert_comment(["comment_post_ID"=>$id,"comment_approved"=>1,"comment_parent"=>$a,"comment_author"=>"Reader","comment_content"=>"Reply"]);
$img=wp_upload_bits("sample.png",null,base64_decode("iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII="));
if ($img["error"]) exit(1);
$aid=wp_insert_attachment(["post_title"=>"Sample","post_mime_type"=>"image/png","post_status"=>"inherit","guid"=>$img["url"]],$img["file"],$id);
update_post_meta($id,"_thumbnail_id",$aid);
wp_update_post(["ID"=>$id,"post_content"=>$img["url"]]);
'
export DUSK_TRANSFER_EXTENDED=1 DUSK_POST_FIELDS=dusk_color DUSK_AUTHOR_MAP='{"1":1}'
export DUSK_BACKUP_IMPORT_SHA256=$(wp --user=operator eval-file "$kit/sites.php" extract "$stories" "$work/rich.json")
cd "$work/newnetwork"
if DUSK_AUTHOR_MAP='{}' wp --user=operator eval-file "$kit/sites.php" preview 2 "$work/rich.json"; then exit 1; fi
image=$(find "$work/rich.json.media" -type f -print -quit)
cp "$image" "$work/clean.png"
echo modified >> "$image"
if wp --user=operator eval-file "$kit/sites.php" preview 2 "$work/rich.json"; then exit 1; fi
cp "$work/clean.png" "$image"
wp --user=operator eval-file "$kit/sites.php" preview 2 "$work/rich.json"
mkdir -p wp-content/mu-plugins
cat > wp-content/mu-plugins/dusk-test-rollback.php <<'PHP'
<?php
if (getenv('DUSK_INJECT_COMMENT_FAILURE')==='disposable') {
    add_action('wp_insert_comment',static function(){ throw new RuntimeException('fixture rollback'); });
}
PHP
if DUSK_INJECT_COMMENT_FAILURE=disposable DUSK_CONFIRM_SITE=http://child.newnet.example wp --user=operator eval-file "$kit/sites.php" merge 2 "$work/rich.json" >"$work/refused" 2>&1; then exit 1; fi
grep -q 'fixture rollback' "$work/refused"
test -z "$(find wp-content/uploads -name 'dusk-*.png' -print -quit)"
wp --url=http://child.newnet.example eval 'if (get_posts(["name"=>"illustrated","post_status"=>"draft"]) || get_posts(["post_type"=>"attachment","post_status"=>"inherit"])) exit(1);'
echo "Injected mid-import failure rolled back draft, attachment and file"
DUSK_CONFIRM_SITE=http://child.newnet.example wp --user=operator eval-file "$kit/sites.php" merge 2 "$work/rich.json"
wp --url=http://child.newnet.example eval '
$post=get_posts(["name"=>"illustrated","post_status"=>"draft"])[0];
$aid=get_post_thumbnail_id($post);
$comments=get_comments(["post_id"=>$post->ID,"status"=>"hold","orderby"=>"comment_ID","order"=>"ASC"]);
if (count($comments)!==2 || (int)$comments[1]->comment_parent!==(int)$comments[0]->comment_ID ||
    get_post_meta($post->ID,"dusk_color",true)!=="navy" || (int)$post->post_author!==1 ||
    !is_file(get_attached_file($aid)) || (int)get_post($aid)->post_parent!==$post->ID ||
    $post->post_content!==wp_get_attachment_url($aid)) exit(1);
'
echo "Extended network import, author binding, comment threads, fields and image integrity passed"

if [ "$2" = latest ]; then
  bash "$here/tests/compatibility.sh" "$work" "$here"
fi
