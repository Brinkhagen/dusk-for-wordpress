#!/usr/bin/env bash
# Isolated HTTPS acceptance on a disposable runner. Use the actual installed stage and TLS trust chain.
set -euo pipefail
test "${GITHUB_ACTIONS:-}" = true
work=$1
site="$work/staged-site"
vault="$work/staged-private"
host="$work/host"
mkdir -m 700 "$host"
umask 077
openssl req -x509 -newkey rsa:2048 -nodes -days 1 -subj '/CN=stage.example' \
  -addext 'subjectAltName=DNS:stage.example' -keyout "$host/tls.key" -out "$host/tls.pem" 2>/dev/null
secret=$(openssl rand -hex 24)
printf 'operator:%s\n' "$(printf '%s\n' "$secret" | php -r 'echo password_hash(trim(stream_get_contents(STDIN)),PASSWORD_BCRYPT);')" > "$host/users"
render=(python3 "$work/kit/dusk-recovery/stage.py" "$vault" nginx --confirm-origin https://stage.example
  --tls-cert "$host/tls.pem" --tls-key "$host/tls.key" --password-file "$host/users" --fpm-socket /run/php/stage.sock)
if "${render[@]}" --password-file "$site/wp-config.php" >/dev/null 2>&1; then exit 1; fi
"${render[@]}" > "$host/stage.conf"
cat > "$host/nginx.conf" <<EOF
pid /tmp/nginx.pid;
error_log stderr warn;
events {}
http {
    client_body_temp_path /tmp/client;
    proxy_temp_path /tmp/proxy;
    fastcgi_temp_path /tmp/fcgi;
    uwsgi_temp_path /tmp/uwsgi;
    scgi_temp_path /tmp/scgi;
    include /etc/nginx/mime.types;
    include $host/stage.conf;
}
EOF
asset=wp-content/themes/dusktest/screen.css
test -s "$site/$asset"
ln -s "$site/wp-config.php" "$site/linked.css"
server=$(docker run --rm -d --user "$(id -u):$(id -g)" --cap-drop ALL --security-opt=no-new-privileges \
  --sysctl net.ipv4.ip_unprivileged_port_start=0 --read-only --tmpfs /tmp:rw,noexec,nosuid,size=12m,mode=1777 \
  -v "$site:$site:ro" -v "$host:$host:ro" -p 127.0.0.1::443 --entrypoint nginx nginx:stable \
  -c "$host/nginx.conf" -g 'daemon off;')
trap 'docker rm -f "$server" >/dev/null; rm -f "$site/linked.css"' EXIT
port=$(docker port "$server" 443/tcp | cut -d: -f2)
request() {
  local name=$1
  shift
  curl --noproxy '*' --silent --show-error --max-time 10 --retry 4 --retry-connrefused \
    --resolve "stage.example:$port:127.0.0.1" --cacert "$host/tls.pem" --output "$work/response" \
    --dump-header "$work/headers" --write-out '%{http_code}' "$@" "https://stage.example:$port/$name"
}
test "$(request "$asset")" = 401
grep -qi '^www-authenticate: Basic' "$work/headers"
test "$(request "$asset" -u operator:invalid)" = 401
test "$(request "$asset" -H 'Remote-User: operator' -H 'Range: bytes=0-5')" = 401
test "$(request "$asset" -u "operator:$secret")" = 200
cmp "$work/response" "$site/$asset"
grep -qi '^cache-control: private, no-store' "$work/headers"
grep -qi '^x-robots-tag: noindex, nofollow' "$work/headers"
test "$(request wp-config.php -u "operator:$secret")" = 404
test "$(request "$asset" -u "operator:$secret" -H 'Host: other.example')" = 404
case "$(request linked.css -u "operator:$secret")" in 403|404) ;; *) exit 1 ;; esac
echo "Authenticated HTTPS static staging checks, wrong host, symlink and secret denial passed"
