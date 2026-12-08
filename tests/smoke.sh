#!/usr/bin/env bash
#
# Smoke tests for neotrendy-wp-smtp against a local WordPress installation and Mailpit in Docker.
#
# Usage: tests/smoke.sh
# Environment: SITE_URL (default http://wordpress.localhost), WP_PATH (default /srv/wordpress.localhost),
#              MP_SMTP_PORT (default 1025), MP_HTTP_PORT (default 8025), MP_IMAGE (default axllent/mailpit),
#              CONFIG_DELAY seconds to wait after editing wp-config.php so OPcache picks it up (default 3).
#
# The plugin must already be loaded (mu-plugin or active plugin) and the Mailpit image must be present
# locally (it is never pulled). Mailpit listens on 127.0.0.1 only and requires SMTP AUTH. Temporary
# constants are written with "wp config set"; NEOTRENDY_SMTP_* constants already in wp-config.php are
# removed for the run; wp-config.php is restored on exit and verified with SHA-256. A *.localhost
# SITE_URL is resolved to 127.0.0.1 by the script (curl --resolve), so no hosts entry is needed.
# A temporary user (@example.com) is created and deleted. No email leaves Mailpit.

set -uo pipefail

SITE_URL="${SITE_URL:-http://wordpress.localhost}"
SITE_URL="${SITE_URL%/}"

# *.localhost is always loopback (RFC 6761), but older curl versions without a hosts
# entry (for example in WSL) do not resolve it, so it is resolved here for requests to SITE_URL.
SITE_CURL=()
if [[ "$SITE_URL" =~ ^(https?)://([^/:]+\.localhost)(:([0-9]+))?(/|$) ]]; then
	SITE_PORT="${BASH_REMATCH[4]}"
	[[ -z "$SITE_PORT" ]] && { [[ "${BASH_REMATCH[1]}" == https ]] && SITE_PORT=443 || SITE_PORT=80; }
	SITE_CURL=(--resolve "${BASH_REMATCH[2]}:$SITE_PORT:127.0.0.1")
fi

WP_PATH="${WP_PATH:-/srv/wordpress.localhost}"
MP_SMTP_PORT="${MP_SMTP_PORT:-1025}"
MP_HTTP_PORT="${MP_HTTP_PORT:-8025}"
MP_IMAGE="${MP_IMAGE:-axllent/mailpit}"
CONFIG_DELAY="${CONFIG_DELAY:-3}"

MP_API="http://127.0.0.1:$MP_HTTP_PORT/api/v1"
MP_NAME="neotrendy-smtp-smoke-mailpit-$$"
SMTP_USER="neotrendy-smtp-smoke@example.com"
SMTP_PASS="Smtp-Smoke-$RANDOM$RANDOM-Pass"
FROM_EMAIL="noreply@example.com"
FROM_NAME="Neotrendy SMTP Smoke"

PASSES=0
FAILS=0

wpc() { wp --path="$WP_PATH" "$@"; }

pass() { echo "PASS  $*"; PASSES=$((PASSES + 1)); }
fail() { echo "FAIL  $*"; FAILS=$((FAILS + 1)); }

check() { # description expected actual
	if [[ "$3" == "$2" ]]; then pass "$1"; else fail "$1 (expected '$2', got '$3')"; fi
}

check_contains() { # description needle haystack
	if [[ "$3" == *"$2"* ]]; then pass "$1"; else fail "$1 ('$2' not found)"; fi
}

check_absent() { # description needle haystack
	if [[ "$3" != *"$2"* ]]; then pass "$1"; else fail "$1 ('$2' found)"; fi
}

# Runs PHP code with WP-CLI and prints the value after the RESULT: marker, ignoring notices.
# Usage: wp_eval <php-code> [arg ...]; args are read in PHP with neotrendy_smtp_smoke_arg( N ).
wp_eval() {
	local code="$1" i=0 env_vars=()
	shift
	for arg in "$@"; do env_vars+=("NEOTRENDY_SMTP_SMOKE_ARG$i=$arg"); i=$((i + 1)); done
	env "${env_vars[@]}" wp --path="$WP_PATH" eval \
		'function neotrendy_smtp_smoke_arg( $n ) { return (string) getenv( "NEOTRENDY_SMTP_SMOKE_ARG$n" ); } '"$code" 2>/dev/null \
		| sed -n 's/^RESULT://p' | tail -n 1
}

set_const() { wpc config set "$1" "$2" --raw --type=constant --quiet; }
set_const_str() { wpc config set "$1" "$2" --type=constant --quiet; }
del_const() { wpc config has "$1" --type=constant 2>/dev/null && wpc config delete "$1" --type=constant --quiet; return 0; }

# Prints a PHP expression evaluated on the decoded JSON ($d) of a Mailpit API response.
mp_get() { # api-path php-expression
	curl -s "$MP_API$1" | php -r '$d = json_decode( stream_get_contents( STDIN ), true ); echo eval( "return " . $argv[1] . ";" );' -- "$2"
}

mp_clear() { curl -s -X DELETE "$MP_API/messages" > /dev/null; }

mp_count() { mp_get /messages '(int) ( $d["messages_count"] ?? 0 )'; }

# Waits up to 5 seconds for the first message and prints its ID ('' when none arrived).
mp_wait() {
	local n
	for n in $(seq 1 25); do
		[[ "$(mp_count)" -gt 0 ]] && break
		sleep 0.2
	done
	mp_get /messages '$d["messages"][0]["ID"] ?? ""'
}

mp_to() { mp_get "/message/$1" 'implode( ",", array_column( (array) ( $d["To"] ?? array() ), "Address" ) )'; }

# Prints the status of a Site Health test (config or redirect): good, recommended or critical.
sh_status() { wp_eval 'echo "RESULT:" . neotrendy_smtp_test_'"$1"'()["status"];'; }

# Prints the Site Health > Info section as JSON.
sh_info() { wp_eval 'echo "RESULT:" . wp_json_encode( neotrendy_smtp_debug_information( array() )["neotrendy-wp-smtp"] );'; }

# Sends with wp_mail(); prints true/false. Recipients are separated by ",", headers by "|".
send_mail() { # to subject [headers]
	wp_eval '
		$h = neotrendy_smtp_smoke_arg( 2 );
		echo "RESULT:" . var_export( wp_mail( explode( ",", neotrendy_smtp_smoke_arg( 0 ) ), neotrendy_smtp_smoke_arg( 1 ), "Secret body", $h ? explode( "|", $h ) : array() ), true );' "$@"
}

# Sends with wp_mail() and the PHP error log redirected to $PHP_LOG; prints true/false.
send_mail_logged() { # to subject
	wp_eval 'ini_set( "error_log", neotrendy_smtp_smoke_arg( 2 ) ); echo "RESULT:" . var_export( wp_mail( neotrendy_smtp_smoke_arg( 0 ), neotrendy_smtp_smoke_arg( 1 ), "Secret body" ), true );' "$1" "$2" "$PHP_LOG"
}

# --- Setup -------------------------------------------------------------------

CONFIG_FILE="$(wpc config path)" || { echo "FAIL  wp-config.php not found in $WP_PATH"; exit 1; }
CONFIG_SHA="$(sha256sum "$CONFIG_FILE" | cut -d' ' -f1)"
TMP_DIR="$(mktemp -d)"
chmod 700 "$TMP_DIR"
cp -p "$CONFIG_FILE" "$TMP_DIR/wp-config.php.bak"
PHP_LOG="$TMP_DIR/php-error.log"
TEST_USER_ID=""

finish() {
	[[ -n "$TEST_USER_ID" ]] && wpc user delete "$TEST_USER_ID" --yes --quiet
	cat "$TMP_DIR/wp-config.php.bak" > "$CONFIG_FILE"
	check "wp-config.php restored (SHA-256)" "$CONFIG_SHA" "$(sha256sum "$CONFIG_FILE" | cut -d' ' -f1)"
	docker stop "$MP_NAME" > /dev/null 2>&1
	rm -rf "$TMP_DIR"
	echo
	echo "Passed: $PASSES  Failed: $FAILS"
	[[ "$FAILS" -eq 0 ]] && exit 0 || exit 1
}
trap finish EXIT

if [[ "$(wp_eval 'echo "RESULT:" . ( defined( "NEOTRENDY_SMTP_VERSION" ) ? "yes" : "no" );')" != "yes" ]]; then
	fail "neotrendy-wp-smtp is not loaded in $WP_PATH (symlink it to wp-content/mu-plugins/ or activate it)"
	exit 1
fi

# A second copy of the loaded plugin file (installed both as a must-use plugin and as a regular plugin)
# must be skipped without "Cannot redeclare" and without registering its hooks again.
cp "$(wp_eval 'echo "RESULT:" . ( new ReflectionFunction( "neotrendy_smtp" ) )->getFileName();')" "$TMP_DIR/neotrendy-wp-smtp-copy.php"
check "Second copy of the plugin file: no fatal error, hooks not added again" ok "$(wp_eval '
	$count = fn() => count( $GLOBALS["wp_filter"]["site_status_tests"]->callbacks ?? array(), COUNT_RECURSIVE );
	$before = $count();
	include neotrendy_smtp_smoke_arg( 0 );
	echo "RESULT:" . ( $count() === $before ? "ok" : "hooks added" );' "$TMP_DIR/neotrendy-wp-smtp-copy.php")"

# The site must answer over HTTP (lost password test); fail once with the curl error instead of later.
if ! SITE_ERR="$(curl -sS -o /dev/null "${SITE_CURL[@]}" "$SITE_URL/wp-login.php" 2>&1)"; then
	fail "Site $SITE_URL not reachable: $SITE_ERR"
	exit 1
fi

# Tests start from no NEOTRENDY_SMTP_* constants and no WP_ENVIRONMENT_TYPE (production); wp-config.php
# is restored on exit. Commented-out defines are removed too: "wp config delete" of a constant that is also in a comment damages the
# neighbouring line. The file is rewritten in place to keep its owner and permissions.
sed -E "/^[[:space:]]*(\/\/|#)?[[:space:]]*define\([[:space:]]*['\"](NEOTRENDY_SMTP_|WP_ENVIRONMENT_TYPE['\"])/d" "$CONFIG_FILE" > "$TMP_DIR/wp-config.php.clean"
cat "$TMP_DIR/wp-config.php.clean" > "$CONFIG_FILE"

if ! docker image inspect "$MP_IMAGE" > /dev/null 2>&1; then
	fail "Docker image $MP_IMAGE not found locally (it is not pulled automatically)"
	exit 1
fi

docker run -d --rm --pull=never --name "$MP_NAME" \
	-p "127.0.0.1:$MP_SMTP_PORT:1025" -p "127.0.0.1:$MP_HTTP_PORT:8025" \
	-e MP_SMTP_AUTH="$SMTP_USER:$SMTP_PASS" -e MP_SMTP_AUTH_ALLOW_INSECURE=true \
	"$MP_IMAGE" > /dev/null || { fail "Mailpit did not start"; exit 1; }

for n in $(seq 1 50); do curl -sf "$MP_API/info" > /dev/null && break; sleep 0.2; done
curl -sf "$MP_API/info" > /dev/null || { fail "Mailpit API not reachable at $MP_API"; exit 1; }
echo "Site: $SITE_URL  Mailpit: SMTP 127.0.0.1:$MP_SMTP_PORT, API $MP_API"

# --- Without NEOTRENDY_SMTP_HOST --------------------------------------------------

echo "== Without NEOTRENDY_SMTP_HOST"
set_const_str NEOTRENDY_SMTP_FROM_EMAIL "$FROM_EMAIL"
check "No phpmailer_init hook" false "$(wp_eval 'echo "RESULT:" . var_export( has_action( "phpmailer_init", "neotrendy_smtp_phpmailer_init" ), true );')"
check "No wp_mail_failed hook" false "$(wp_eval 'echo "RESULT:" . var_export( has_action( "wp_mail_failed", "neotrendy_smtp_log_failure" ), true );')"
check "Site Health: config recommended" recommended "$(sh_status config)"
check "Site Health: production without redirect good" good "$(sh_status redirect)"
check_contains "Site Health Info: not sending through SMTP" '"debug":"no"' "$(sh_info)"

# --- Configured --------------------------------------------------------------

echo "== Configured"
set_const_str NEOTRENDY_SMTP_HOST 127.0.0.1
set_const NEOTRENDY_SMTP_PORT "$MP_SMTP_PORT"
set_const_str NEOTRENDY_SMTP_SECURE ''
set_const_str NEOTRENDY_SMTP_USER "$SMTP_USER"
set_const_str NEOTRENDY_SMTP_PASS "$SMTP_PASS"
set_const_str NEOTRENDY_SMTP_FROM_NAME "$FROM_NAME"

mp_clear
check "wp_mail returns true" true "$(send_mail to@example.com "SMTP smoke basic $$")"
ID="$(mp_wait)"
check "Delivered: From address" "$FROM_EMAIL" "$(mp_get "/message/$ID" '$d["From"]["Address"]')"
check "Delivered: From name" "$FROM_NAME" "$(mp_get "/message/$ID" '$d["From"]["Name"]')"
check "Delivered: To" to@example.com "$(mp_to "$ID")"
check "Delivered: Subject" "SMTP smoke basic $$" "$(mp_get "/message/$ID" '$d["Subject"]')"
check "Envelope sender = From" "$FROM_EMAIL" "$(mp_get "/message/$ID" '$d["ReturnPath"]')"

mp_clear
send_mail to@example.com "SMTP smoke force $$" "From: Other Sender <other@example.com>" > /dev/null
ID="$(mp_wait)"
check "From set by a plugin is replaced: address" "$FROM_EMAIL" "$(mp_get "/message/$ID" '$d["From"]["Address"]')"
check "From set by a plugin is replaced: name" "$FROM_NAME" "$(mp_get "/message/$ID" '$d["From"]["Name"]')"

check "Site Health: config good (local server unencrypted)" good "$(sh_status config)"
set_const_str NEOTRENDY_SMTP_HOST smtp.example.com
check "Site Health: unencrypted remote server recommended" recommended "$(sh_status config)"
set_const_str NEOTRENDY_SMTP_HOST 127.0.0.1
INFO="$(sh_info)"
check_contains "Site Health Info: version" "\"value\":\"$(wp_eval 'echo "RESULT:" . NEOTRENDY_SMTP_VERSION;')\"" "$INFO"
check_contains "Site Health Info: host is private" '"value":"127.0.0.1","private":true' "$INFO"
check_contains "Site Health Info: user is private" "\"value\":\"$SMTP_USER\",\"private\":true" "$INFO"
check_absent "Site Health Info: no password" "$SMTP_PASS" "$INFO"

# --- Redirection -------------------------------------------------------------

echo "== Redirection"
set_const_str NEOTRENDY_SMTP_REDIRECT_TO redirect@example.com
set_const_str WP_ENVIRONMENT_TYPE staging
mp_clear
check "wp_mail with redirect returns true" true \
	"$(send_mail "a@example.com,b@example.com" "SMTP smoke redirect $$" "Cc: c@example.com|Bcc: d@example.com")"
ID="$(mp_wait)"
check "Only one message delivered" 1 "$(mp_count)"
check "Redirect: To" redirect@example.com "$(mp_to "$ID")"
check "Redirect: no Cc" "" "$(mp_get "/message/$ID" 'implode( ",", array_column( (array) $d["Cc"], "Address" ) )')"
check "Redirect: no Bcc (envelope)" "" "$(mp_get "/message/$ID" 'implode( ",", array_column( (array) $d["Bcc"], "Address" ) )')"
check "Redirect: X-Original-To" "a@example.com, b@example.com, c@example.com, d@example.com" \
	"$(mp_get "/message/$ID/headers" 'implode( ",", $d["X-Original-To"] ?? array() )')"
check "Redirect: subject prefix" "[staging] SMTP smoke redirect $$" "$(mp_get "/message/$ID" '$d["Subject"]')"
check "Site Health: staging with redirect good" good "$(sh_status redirect)"
check_contains "Site Health Info: redirect address" '"value":"redirect@example.com"' "$(sh_info)"

set_const_str NEOTRENDY_SMTP_REDIRECT_TO not-an-address
mp_clear
check "Invalid NEOTRENDY_SMTP_REDIRECT_TO: wp_mail false" false "$(send_mail a@example.com "SMTP smoke bad redirect $$")"
sleep 1
check "Invalid NEOTRENDY_SMTP_REDIRECT_TO: nothing delivered" 0 "$(mp_count)"
check "Site Health: invalid redirect critical" critical "$(sh_status redirect)"
del_const NEOTRENDY_SMTP_REDIRECT_TO
check "Site Health: staging without redirect critical" critical "$(sh_status redirect)"
set_const_str WP_ENVIRONMENT_TYPE development
check "Site Health: development without redirect recommended" recommended "$(sh_status redirect)"
del_const WP_ENVIRONMENT_TYPE
set_const_str NEOTRENDY_SMTP_REDIRECT_TO redirect@example.com
check "Site Health: production with redirect critical" critical "$(sh_status redirect)"
del_const NEOTRENDY_SMTP_REDIRECT_TO

# --- Failures and log --------------------------------------------------------

echo "== Failures"
set_const NEOTRENDY_SMTP_PORT 1
: > "$PHP_LOG"
check "Wrong port: wp_mail false" false "$(send_mail_logged fail@example.com "SMTP smoke fail $$")"
LOG="$(cat "$PHP_LOG")"
check_contains "Log: recipient" fail@example.com "$LOG"
check_contains "Log: subject" "SMTP smoke fail $$" "$LOG"
check_contains "Log: error" "Error:" "$LOG"
check_absent "Log: no body" "Secret body" "$LOG"
check_absent "Log: no password" "$SMTP_PASS" "$LOG"

set_const NEOTRENDY_SMTP_PORT "$MP_SMTP_PORT"
set_const_str NEOTRENDY_SMTP_PASS "wrong-$SMTP_PASS"
: > "$PHP_LOG"
check "Wrong password: wp_mail false" false "$(send_mail_logged fail@example.com "SMTP smoke auth $$")"
LOG="$(cat "$PHP_LOG")"
check_contains "Log: authentication failure logged" "SMTP smoke auth $$" "$LOG"
check_absent "Log: no password" "$SMTP_PASS" "$LOG"
set_const_str NEOTRENDY_SMTP_PASS "$SMTP_PASS"

# --- Real WordPress flow: lost password over HTTP -----------------------------

echo "== Lost password (HTTP)"
TEST_LOGIN="neotrendy-smtp-smoke-$$"
TEST_USER_ID="$(wpc user create "$TEST_LOGIN" "$TEST_LOGIN@example.com" --role=subscriber --porcelain)"
sleep "$CONFIG_DELAY"
mp_clear
RESP="$(curl -s -o /dev/null "${SITE_CURL[@]}" -w '%{http_code} %{redirect_url}' \
	--data-urlencode "user_login=$TEST_LOGIN" --data-urlencode 'redirect_to=' --data-urlencode 'wp-submit=Get New Password' \
	"$SITE_URL/wp-login.php?action=lostpassword")"
check_contains "Lost password form redirects to checkemail=confirm" "checkemail=confirm" "$RESP"
ID="$(mp_wait)"
check "Lost password email: To" "$TEST_LOGIN@example.com" "$(mp_to "$ID")"
check "Lost password email: From" "$FROM_EMAIL" "$(mp_get "/message/$ID" '$d["From"]["Address"] ?? ""')"
check_contains "Lost password email: reset link" "action=rp" "$(mp_get "/message/$ID" '$d["Text"] ?? ""')"
