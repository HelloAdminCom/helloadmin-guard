#!/usr/bin/env bash
# Release steps after review and translations are done:
#   checks -> main fast-forward -> signed tag -> zip + .sha256 -> Plugin Check on that zip -> SVN trunk + tag staged.
# Usage: bash tools/release.sh 0.14.0 [--push]
#   --push   also pushes main, the version branch and the tag to bitbucket (the backup). GitHub and SVN are production: only by hand.
#   --check  only the checks, changes nothing.
# Not done here on purpose: svn ci, GitHub Release, translations import (they need the maintainer's accounts).
# Paths can be changed with the environment variables below.
set -euo pipefail
# In a pipe grep runs without -q: it would stop reading at the first match and pipefail would take that for an error.

VER="${1:?version, for example 0.14.0}"
PUSH="${2:-}"
BRANCH="${VER%.*}"                                  # 0.14.0 -> 0.14
OUT="${HAG_RELEASE_DIR:-$HOME/Sites/helloadmin/_audit/plugin/hag-release}"
CHECK_SITE="${HAG_CHECK_SITE:-$HOME/Sites/hag-clean}" # DDEV site with Plugin Check installed
SVN="${HAG_SVN:-$HOME/Sites/hag-svn}"
SLUG=helloadmin-guard
ZIP="$OUT/$SLUG-$VER.zip"

say()  { printf '\n== %s\n' "$*"; }
fail() { printf 'STOP: %s\n' "$*" >&2; exit 1; }

cd "$(git rev-parse --show-toplevel)"

say "Checks"
[ -z "$(git status --porcelain)" ] || fail "working tree not clean"
git rev-parse -q --verify "refs/heads/$BRANCH" >/dev/null || fail "no branch $BRANCH"
git rev-parse -q --verify "refs/tags/v$VER" >/dev/null && fail "tag v$VER already exists"
[ -e "$ZIP" ] && fail "$ZIP already exists"
grep -q "^ \* Version: *$VER$" <(git show "$BRANCH:$SLUG.php") || fail "plugin header is not $VER"
grep -q "'HELLOADMIN_GUARD_VERSION', '$VER'" <(git show "$BRANCH:$SLUG.php") || fail "HELLOADMIN_GUARD_VERSION is not $VER"
grep -q "^Stable tag: $VER$" <(git show "$BRANCH:readme.txt") || fail "readme Stable tag is not $VER"
grep -q "^= $VER =$" <(git show "$BRANCH:readme.txt") || fail "no $VER in the readme changelog"
grep -q "^## \[$VER\]" <(git show "$BRANCH:CHANGELOG.md") || fail "no $VER in CHANGELOG.md"
git merge-base --is-ancestor main "$BRANCH" || fail "main is not an ancestor of $BRANCH (no fast-forward)"
python3 tools/check-points.py "$BRANCH" || fail "points of the score"
echo "ok"
[ "$PUSH" = "--check" ] && exit 0

# Stopped before the tag for any reason: no zip stays behind (the next run would refuse it as "already exists").
PASSED=""
cleanup() {
  [ -n "$PASSED" ] && return 0
  rm -f "$ZIP" "$ZIP.sha256" "$CHECK_SITE/.release-check.zip"
  git switch -q "$BRANCH" 2>/dev/null || true
}
trap cleanup EXIT

say "Zip"
mkdir -p "$OUT"
git archive --format=zip --prefix="$SLUG/" -o "$ZIP" "$BRANCH"
( cd "$OUT" && shasum -a 256 "$(basename "$ZIP")" > "$(basename "$ZIP").sha256" )
unzip -p "$ZIP" "$SLUG/$SLUG.php" | grep "Version: *$VER" >/dev/null || fail "zip has another version"
echo "$(unzip -l "$ZIP" | tail -1 | awk '{print $2}') files, sha256 $(cut -d' ' -f1 "$ZIP.sha256")"

say "Plugin Check on the zip ($CHECK_SITE)"
# The zip is copied into the DDEV project: the container does not see paths outside it.
cp "$ZIP" "$CHECK_SITE/.release-check.zip"
( cd "$CHECK_SITE" && ddev wp plugin install .release-check.zip --force >/dev/null && rm -f .release-check.zip \
  && [ "$(ddev wp plugin get "$SLUG" --field=version)" = "$VER" ] || { rm -f .release-check.zip; exit 1; } ) \
  || fail "zip not installed in $CHECK_SITE"
CHECK="$(cd "$CHECK_SITE" && ddev wp plugin check "$SLUG" 2>&1)" || true
echo "$CHECK" | tail -3
echo "$CHECK" | grep "No errors found" >/dev/null || fail "Plugin Check found problems (zip removed, no tag made)"

say "Signed tag v$VER, main -> $BRANCH"
# The tag first: if signing fails, main has not moved.
git tag -s "v$VER" -m "HelloAdmin Guard $VER" "$BRANCH" || fail "tag not signed"
git tag -v "v$VER" 2>&1 | grep "Good" >/dev/null || { git tag -d "v$VER" >/dev/null; fail "tag signature not good (tag removed)"; }
git switch -q main
git merge --ff-only -q "$BRANCH"
git switch -q "$BRANCH"
PASSED=1
echo "main = $(git rev-parse --short main), tag signed"

say "SVN: trunk + tags/$VER"
[ -d "$SVN/.svn" ] || fail "no SVN working copy in $SVN"
svn up -q "$SVN"
[ -e "$SVN/tags/$VER" ] && fail "tags/$VER already in SVN"
TMP="$(mktemp -d)"
unzip -q "$ZIP" -d "$TMP"
rsync -a --delete "$TMP/$SLUG/" "$SVN/trunk/"
rm -rf "$TMP"
( cd "$SVN"
  svn status trunk | awk '$1=="?"{print $2}' | xargs -r svn add -q
  svn status trunk | awk '$1=="!"{print $2}' | xargs -r svn rm -q
  svn cp -q trunk "tags/$VER"
  svn status | cut -c1 | sort | uniq -c )

if [ "$PUSH" = "--push" ]; then
  say "Push"
  git push -q bitbucket main "$BRANCH" "v$VER"; echo "bitbucket ok"
fi

say "Done. Left by hand:"
[ "$PUSH" = "--push" ] || echo "- git push bitbucket main $BRANCH v$VER"
echo "- git push origin main $BRANCH v$VER (GitHub)"
echo "- cd $SVN && svn ci -m \"Version $VER\""
echo "- GitHub Release v$VER: text $OUT/github-release-$VER.md, attach the zip and .sha256"
echo "- translate.wordpress.org: import uk and ru from the $VER .po files"
