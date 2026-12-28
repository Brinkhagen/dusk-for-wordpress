#!/usr/bin/env bash
# Synthetic CI database and disposable WordPress only. No production credentials.
set -euo pipefail
[[ "$DOCTOR_DISPOSABLE" == yes && "$GITHUB_ACTIONS" == true && "$PWD" == "$RUNNER_TEMP/site" ]]
[[ "$(wp config get DB_NAME)" == doctor && "$(wp config get WP_ENVIRONMENT_TYPE)" == local ]]
umask 077
vault=$(mktemp -d "$RUNNER_TEMP/offline.XXXXXX")
printf '[client]\nhost=127.0.0.1\nport=%s\nuser=root\npassword=ephemeral\n' "$DB_PORT" > "$vault/client.cnf"
tool=(python "$1/tools/recover.py" --private "$vault")
reject() { if "$@"; then echo 'Unexpected success'; exit 1; fi; }
wp option update doctor_marker 'Grüße 🔒'
sha=$("${tool[@]}" capture --core "$PWD" --database doctor)
[[ "$sha" =~ ^[0-9a-f]{64}$ ]]
"${tool[@]}" verify --sha256 "$sha"
reject "${tool[@]}" restore --sha256 wrong --database wrong --confirm wrong
reject "${tool[@]}" restore --sha256 "$sha" --database doctor --confirm doctor
reject "${tool[@]}" restore --sha256 "$sha" --database missing
flock "$vault" bash -c 'if "$@"; then exit 1; fi' _ "${tool[@]}" verify --sha256 "$sha"
for part in site.sql core/wp-settings.php; do
  cp "$vault/snapshot/$part" "$vault/clean"
  echo damaged >> "$vault/snapshot/$part"
  reject "${tool[@]}" restore --sha256 "$sha" --database damaged --confirm damaged
  test ! -e "$vault/recovered-damaged"
  mv "$vault/clean" "$vault/snapshot/$part"
done
ln -s "$PWD" "$vault/snapshot/link"
reject "${tool[@]}" verify --sha256 "$sha"
unlink "$vault/snapshot/link"
wp option update doctor_marker changed
mkdir "$vault/broken"
mv wp-settings.php "$vault/broken/"
reject wp option get doctor_marker
mysql --defaults-file="$vault/client.cnf" -e 'CREATE DATABASE occupied'
reject "${tool[@]}" restore --sha256 "$sha" --database occupied --confirm occupied
if ! "${tool[@]}" restore --sha256 "$sha" --database restored --confirm restored; then
  # Only synthetic CI data. Report operation and offset without exposing values.
  python - "$vault" "$1/tools" <<'PY'
import sys,pathlib,subprocess,re,itertools
v=pathlib.Path(sys.argv[1])
a=(v/'snapshot/site.sql').read_bytes().splitlines()
b=subprocess.check_output(['mysqldump','--defaults-file='+str(v/'client.cnf'),'--single-transaction','--skip-lock-tables','--skip-add-locks','--skip-comments','--skip-dump-date','--hex-blob','--no-tablespaces','--order-by-primary','--skip-add-drop-table','--skip-triggers','--default-character-set=utf8mb4','--set-gtid-purged=OFF','--column-statistics=0','restored']).splitlines()
for n,(x,y) in enumerate(itertools.zip_longest(a,b,fillvalue=b'')):
 if x!=y:
  print('difference',n,len(x),len(y),next((i for i,(l,r) in enumerate(zip(x,y)) if l!=r),-1))
  if x.startswith(b') ENGINE=') and y.startswith(b') ENGINE='): print(x,y)
PY
  exit 1
fi
test "$(cat "$vault/recovered-restored/VERIFIED")" = "$sha"
site="$vault/recovered-restored/site"
test ! -e "$site/wp-config.php" && test ! -e "$site/wp-content"
cmp "$vault/broken/wp-settings.php" "$site/wp-settings.php"
mv "$vault/broken/wp-settings.php" .
cp -R wp-content wp-config.php "$site/"
wp --path="$site" config set DB_NAME restored
test "$(wp --path="$site" option get doctor_marker)" = 'Grüße 🔒'
wp --path="$site" plugin is-active dusk-doctor
wp --path="$site" eval 'if (count(Dusk\Doctor\checks()) !== 13) exit(1);'
test "$(wp option get doctor_marker)" = changed
echo 'PASS Offline database and Core recovery'
for i in {1..8}; do
  wp eval 'for ($n=0;$n<10000;$n++) Dusk\Doctor\record("notice","parallel");' > "$vault/worker-$i" &
  workers[$i]=$!
done
for pid in "${workers[@]}"; do wait "$pid"; done
count=$(mysql --defaults-file="$vault/client.cnf" -N doctor -e "SELECT COUNT(*) FROM wp_dusk_doctor WHERE origin='parallel'")
test "$count" = 320
echo 'PASS Eight concurrent writers, 80000 attempts, 320 records'
