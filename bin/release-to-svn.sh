#!/usr/bin/env bash
#
# Copy a tagged release from this git repo into the WordPress.org SVN trunk
# checkout, and stage the changes. It never commits: it prints the two
# commands to run yourself after checking `svn status`.
#
# Usage: bin/release-to-svn.sh <version>      e.g. bin/release-to-svn.sh 1.2.5
#
# Requires: git tag v<version>, and readme.txt "Stable tag:", the plugin
# "Version:" header and CPAI_AUTOCOMPLETE_ADDRESS_WOO_VERSION all equal to
# <version> in that tag.

SVN_DIR=~/Documents/CodePros/wordpress-svn/codepros-autocomplete-address-for-woocommerce

set -euo pipefail

SVN_URL="https://plugins.svn.wordpress.org/codepros-autocomplete-address-for-woocommerce"
SVN_USER="codeprosai"
MAIN_FILE="codepros-autocomplete-address-for-woocommerce.php"

# Paths in the git tag that are not part of the plugin and must not ship.
# (composer.json stays: WordPress.org reviewers ask for it alongside vendor/.)
DEV_ONLY=".gitignore .gitattributes .github .editorconfig bin tests phpcs.xml phpcs.xml.dist phpunit.xml phpunit.xml.dist package.json package-lock.json node_modules README.md CLAUDE.md"

die() { echo "ERROR: $*" >&2; exit 1; }

# ---------------------------------------------------------------- arguments
[ $# -eq 1 ] || die "usage: $0 <version>   (e.g. $0 1.2.5)"
VERSION="$1"
TAG="v$VERSION"
echo "$VERSION" | grep -Eq '^[0-9]+(\.[0-9]+)*$' || die "'$VERSION' is not a version like 1.2.5"

REPO_DIR="$(cd "$(dirname "$0")/.." && pwd)"
cd "$REPO_DIR"

# ---------------------------------------------------------------- git checks
[ -z "$(git status --porcelain)" ] || die "git working tree is not clean:
$(git status --short)"

git rev-parse -q --verify "refs/tags/$TAG" >/dev/null || die "git tag $TAG does not exist"

# Read versions from the tag itself, since that is what gets exported.
stable_tag="$(git show "$TAG:readme.txt" | sed -n 's/^Stable tag:[[:space:]]*//p' | tr -d '[:space:]')"
header_version="$(git show "$TAG:$MAIN_FILE" | sed -n 's/^[[:space:]]*\*[[:space:]]*Version:[[:space:]]*//p' | tr -d '[:space:]')"
const_version="$(git show "$TAG:$MAIN_FILE" | sed -n "s/.*define('CPAI_AUTOCOMPLETE_ADDRESS_WOO_VERSION',[[:space:]]*'\([^']*\)').*/\1/p")"

[ "$stable_tag" = "$VERSION" ]     || die "readme.txt Stable tag is '$stable_tag' in $TAG, expected '$VERSION'"
[ "$header_version" = "$VERSION" ] || die "$MAIN_FILE Version: header is '$header_version' in $TAG, expected '$VERSION'"
[ "$const_version" = "$VERSION" ]  || die "CPAI_AUTOCOMPLETE_ADDRESS_WOO_VERSION is '$const_version' in $TAG, expected '$VERSION'"

# ---------------------------------------------------------------- svn checks
[ -d "$SVN_DIR/trunk/.svn" ] || [ -d "$SVN_DIR/.svn" ] || die "$SVN_DIR is not an SVN checkout"
[ -d "$SVN_DIR/trunk" ] || die "$SVN_DIR/trunk does not exist"

if svn ls "$SVN_URL/tags/$VERSION" >/dev/null 2>&1; then
    die "tags/$VERSION already exists on WordPress.org SVN"
fi

echo "==> svn up $SVN_DIR"
svn up "$SVN_DIR"

[ -z "$(svn status "$SVN_DIR/trunk")" ] || die "SVN trunk has local changes; resolve them first:
$(svn status "$SVN_DIR/trunk")"

# ---------------------------------------------------------------- export
TMP_DIR="$(mktemp -d "${TMPDIR:-/tmp}/cpai-release.XXXXXX")"
trap 'rm -rf "$TMP_DIR"' EXIT
EXPORT_DIR="$TMP_DIR/export"
mkdir -p "$EXPORT_DIR"

echo "==> git archive $TAG"
git archive --format=tar "$TAG" | tar -x -C "$EXPORT_DIR"

for path in $DEV_ONLY; do
    if [ -e "$EXPORT_DIR/$path" ]; then
        echo "    removing dev-only: $path"
        rm -rf "${EXPORT_DIR:?}/$path"
    fi
done
find "$EXPORT_DIR" -name .DS_Store -delete

# ---------------------------------------------------------------- sync
echo "==> rsync into $SVN_DIR/trunk/"
# --exclude=.svn keeps trunk's SVN metadata (excluded paths are not deleted).
# --checksum compares content, not just size and modification time.
rsync -a --checksum --delete --exclude=.svn "$EXPORT_DIR/" "$SVN_DIR/trunk/"

echo "==> svn add / svn rm"
# --no-ignore: the export is already filtered, so add every file in it even if
# it matches svn's global-ignores.
svn add --force --no-ignore --quiet "$SVN_DIR/trunk"

svn status "$SVN_DIR/trunk" | { grep '^!' || true; } | cut -c9- | while IFS= read -r missing; do
    # A trailing @ stops SVN from reading an @ in the name as a peg revision.
    svn rm --force --quiet "$missing@"
done

# ---------------------------------------------------------------- report
echo
echo "==> svn status (trunk)"
STATUS="$(svn status "$SVN_DIR/trunk")"
if [ -z "$STATUS" ]; then
    echo "(no changes: trunk already matches $TAG)"
else
    echo "$STATUS"
fi

cat <<EOF

Nothing has been committed. Review the status above, then run:

  1) cd "$SVN_DIR/trunk" && svn ci --username $SVN_USER -m "Release $VERSION"
  2) svn cp --username $SVN_USER "$SVN_URL/trunk" "$SVN_URL/tags/$VERSION" -m "Tag $VERSION"
EOF
