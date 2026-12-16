#!/bin/bash
# Compatibility run on the permanent test site hag-compat: Guard (all cards on) + ONE other plugin.
# Usage: bash run.sh <plugin-slug|none> [results.csv]
# Before each run the site goes back to the pristine state: files from ~/Sites/_hag-compat-pristine, database from the
# DDEV snapshot base-wp72-top100. Guard = the release zip installed in the base (update both for a new version).
set -u
SLUG="$1"
OUT="${2:-$(cd "$(dirname "$0")" && pwd)/results.csv}" # absolute: the script cd-s into the site, which is reset before each run
SITE=~/Sites/hag-compat
URL=https://hag-compat.ddev.site
DOOR=compat-door
UA="Mozilla/5.0 (Macintosh) compat-test"
cd "$SITE" || exit 1
PW=$(cat .admin-password)
# E-mail, not the login: Guard 0.11 "Log in with the e-mail address only" is one of the cards turned on.

rsync -a --delete --exclude=.ddev --exclude=.admin-password ~/Sites/_hag-compat-pristine/ "$SITE/"
ddev snapshot restore base-wp72-top100 >/dev/null 2>&1
ddev exec "rm -f wp-content/debug.log" >/dev/null 2>&1

# Status as JSON; 0.10.0 prints a summary line next to the JSON (after it, or before it when a plugin buffers output, as WP Hide does), so only the JSON part is decoded.
gstat() { ddev wp helloadmin-guard status --format=json 2>/dev/null | python3 -I -c "import sys,json; t=sys.stdin.read(); d=json.JSONDecoder().raw_decode(t[t.find('[{'):])[0]; $1"; }
code() { curl -sk -o /dev/null -w '%{http_code}' -A "$UA" "$@"; }
wp() { ddev wp "$@" 2>/dev/null; }

act="ok"
alone="-"
if [ "$SLUG" != "none" ]; then
	wp plugin activate "$SLUG" >/dev/null || act="activate-failed"
	alone=$(curl -sk -o /dev/null -w '%{http_code}' -A "$UA" "$URL/") # the plugin alone, before Guard: does it change the site by itself?
fi
wp plugin activate helloadmin-guard >/dev/null || act="$act guard-activate-failed"
IDS=$(gstat "print(' '.join(r['id'] for r in d))")
EN=$(ddev wp helloadmin-guard enable $IDS --slug=$DOOR --server=apache 2>&1 | grep -E "^(Success|Error)" | head -1 | cut -c1-60)
wp helloadmin-guard unlock --all >/dev/null

home=$(code "$URL/")
sample=$(code "$URL/sample-page/")
wplogin=$(code "$URL/wp-login.php")
door=$(code "$URL/$DOOR/")
# Real login through the custom address: 302 to wp-admin, then the dashboard answers 200 with the cookies.
JAR=$(mktemp)
loginpost=$(curl -sk -o /dev/null -w '%{http_code} %{redirect_url}' -A "$UA" -c "$JAR" -b "wordpress_test_cookie=WP%20Cookie%20check" \
	--data-urlencode "log=admin@example.com" --data-urlencode "pwd=$PW" -d "wp-submit=Log+In&testcookie=1" "$URL/$DOOR/")
dashraw=$(curl -sk -o /dev/null -w '%{http_code} %{redirect_url}' -A "$UA" -b "$JAR" "$URL/wp-admin/")
# 200, or a redirect to another wp-admin page (first-run wizards of AIOS, CleanTalk, MalCare, WP Activity Log) = logged in.
case "$dashraw" in
	"200 "*) dash=200 ;;
	"302 $URL/wp-admin/"*) dash="200(wizard:$(echo "$dashraw" | sed -E 's/.*page=([a-z0-9_-]+).*/\1/'))" ;;
	*) dash="$dashraw" ;;
esac
rm -f "$JAR"
login="$(echo "$loginpost" | cut -d' ' -f1)/$dash"
users=$(code "$URL/?rest_route=/wp/v2/users")
xmlrpc=$(code -X POST "$URL/xmlrpc.php")
readme=$(code "$URL/readme.html")
H=$(curl -sk -D - -o /dev/null -A "$UA" "$URL/")
hsts=$(echo "$H" | grep -ci '^strict-transport-security')
xfo=$(echo "$H" | grep -ci '^x-frame-options')
nosniff=$(echo "$H" | grep -ci '^x-content-type-options')
guardblock=$(grep -c "# BEGIN HelloAdmin Guard" .htaccess)
others=$(grep "^# BEGIN" .htaccess | grep -v -e "HelloAdmin Guard" -e "WordPress" | sed 's/# BEGIN //' | tr '\n' '+' | sed 's/+$//')
wp helloadmin-guard check >/dev/null
broken=$(gstat "print(' '.join(r['id'] for r in d if r['status']=='broken'))")
covered=$(gstat "print(' '.join(r['id'] for r in d if r['status']=='covered'))")

# Pause and Resume give back the same .htaccess.
cp .htaccess /tmp/compat-ht-before
wp helloadmin-guard pause --yes >/dev/null
paused_block=$(grep -c "# BEGIN HelloAdmin Guard" .htaccess)
wp helloadmin-guard resume >/dev/null
if [ "$paused_block" = "0" ] && diff -q /tmp/compat-ht-before .htaccess >/dev/null; then pause="ok"; elif [ "$paused_block" = "0" ] && diff -q <(grep -v '^$' /tmp/compat-ht-before) <(grep -v '^$' .htaccess) >/dev/null; then pause="ok(blank-lines)"; else pause="FAIL(block=$paused_block)"; diff /tmp/compat-ht-before .htaccess > "$(dirname "$OUT")/pause-diff-$SLUG.txt"; fi

# Deactivating either side leaves the other's .htaccess block in place.
if [ "$SLUG" != "none" ]; then
	before_other=$(grep -c "^# BEGIN" .htaccess)
	wp plugin deactivate helloadmin-guard >/dev/null
	after_guard_off=$(grep "^# BEGIN" .htaccess | grep -vc "HelloAdmin Guard")
	other_kept=$([ "$after_guard_off" -ge $((before_other - 1)) ] && echo ok || echo "LOST")
	wp plugin activate helloadmin-guard >/dev/null
	wp plugin deactivate "$SLUG" >/dev/null
	guard_kept=$([ "$(grep -c '# BEGIN HelloAdmin Guard' .htaccess)" = "1" ] && echo ok || echo "LOST")
else
	other_kept="-"; guard_kept="-"
fi

errors=$(ddev exec "grep -cE 'PHP (Fatal|Warning|Parse)' wp-content/debug.log 2>/dev/null || true" 2>/dev/null | tr -d '\r')
guard_notices=$(ddev exec "grep -c 'helloadmin-guard' wp-content/debug.log 2>/dev/null || true" 2>/dev/null | tr -d '\r')

[ -f "$OUT" ] || echo "plugin,activate,home-plugin-alone,enable,home,sample,wp-login,door,login(post/dash),rest-users,xmlrpc,readme,hsts,xfo,nosniff,guard-block,other-blocks,broken,covered,pause,other-kept,guard-kept,php-fatal-warn,guard-lines-in-log" > "$OUT"
echo "$SLUG,$act,$alone,\"$EN\",$home,$sample,$wplogin,$door,$login,$users,$xmlrpc,$readme,$hsts,$xfo,$nosniff,$guardblock,\"$others\","$broken",\"$covered\",$pause,$other_kept,$guard_kept,${errors:-0},${guard_notices:-0}" >> "$OUT"
tail -1 "$OUT"
