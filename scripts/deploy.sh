#!/usr/bin/env bash
#
# deploy-deckflows.sh - update the "deckflows" Nextcloud app on a Nextcloud AIO server.
#
# Usage:
#   bash deploy-deckflows.sh                 # install/update from branch "develop"
#   bash deploy-deckflows.sh -b main         # install/update from branch "main"
#   bash deploy-deckflows.sh -n              # do NOT restart the container after deploying
#   CONTAINER=my-nc bash deploy-deckflows.sh # target a different container
#
# The container is restarted at the end by default so that PHP opcache cannot
# serve stale code after an update (pass -n to skip).
#
# Requirements on the server: docker, wget, unzip. Run as a user allowed to run docker.

set -euo pipefail

CONTAINER="${CONTAINER:-nextcloud-aio-nextcloud}"
BRANCH="${BRANCH:-develop}"
APP="deckflows"
REPO="${REPO:-https://github.com/headersalreadysent/nextcloud-deck-flows}"
NC_UID="${NC_UID:-33}"   # www-data uid inside the AIO image

RESTART=1
while getopts "b:c:nh" opt; do
  case "$opt" in
    b) BRANCH="$OPTARG" ;;
    c) CONTAINER="$OPTARG" ;;
    n) RESTART=0 ;;
    h) grep '^#' "$0" | sed 's/^# \{0,1\}//'; exit 0 ;;
    *) exit 2 ;;
  esac
done

echo ">> Repo:    $REPO"
echo ">> Branch:  $BRANCH"
echo ">> Target:  $CONTAINER:/var/www/html/custom_apps/$APP"

# sanity: the container must exist
if ! docker ps --format '{{.Names}}' | grep -qx "$CONTAINER"; then
  echo "!! Container '$CONTAINER' is not running."
  echo "   Run: docker ps --format '{{.Names}}'"
  echo "   Or:  CONTAINER=<name> bash $0"
  exit 1
fi

WORK="$(mktemp -d)"
trap 'rm -rf "$WORK"' EXIT
SRC="$WORK/$APP"

echo ">> Downloading archive..."
wget -q "$REPO/archive/refs/heads/$BRANCH.zip" -O "$WORK/$APP.zip"
unzip -q -o "$WORK/$APP.zip" -d "$WORK"

# The zip contains a "<repo>-<branch>" folder; rename it to $APP
EXTRACTED="$(find "$WORK" -maxdepth 1 -type d -name "${REPO##*/}-$BRANCH" | head -n1)"
[ -n "$EXTRACTED" ] || EXTRACTED="$(find "$WORK" -maxdepth 1 -type d -name "*-$BRANCH" | head -n1)"
mv -f "$EXTRACTED" "$SRC"

VERSION="$(sed -n 's:.*<version>\(.*\)</version>.*:\1:p' "$SRC/appinfo/info.xml" | head -n1)"
[ -n "$VERSION" ] || VERSION="0"
echo ">> App version: $VERSION"

echo ">> Copying into the container..."
docker exec "$CONTAINER" rm -rf "/var/www/html/custom_apps/$APP"
docker cp "$SRC" "$CONTAINER:/var/www/html/custom_apps/$APP"
docker exec "$CONTAINER" chown -R "$NC_UID:0" "/var/www/html/custom_apps/$APP"

echo ">> Re-registering app (forces Nextcloud to re-read info.xml -> refreshes nav icon & version)..."
docker exec --user www-data "$CONTAINER" php occ app:disable "$APP" >/dev/null 2>&1 || true
docker exec --user www-data "$CONTAINER" php occ app:enable  "$APP" >/dev/null 2>&1 \
  || echo "   (enable failed - run 'occ app:enable $APP' manually and check logs)"

echo ">> Verifying files landed in the container..."
IN_VERSION="$(docker exec "$CONTAINER" sed -n 's:.*<version>\(.*\)</version>.*:\1:p' "/var/www/html/custom_apps/$APP/appinfo/info.xml" 2>/dev/null | head -n1)"
if [ "$IN_VERSION" = "$VERSION" ]; then
  echo "   OK: container has v$IN_VERSION"
else
  echo "   !! container reports '${IN_VERSION:-none}', expected v$VERSION - copy failed?"
fi

if [ "$RESTART" -eq 1 ]; then
  echo ">> Restarting $CONTAINER (clears PHP opcache)..."
  docker restart "$CONTAINER" >/dev/null
fi

echo
echo "DONE -> $APP v$VERSION from '$BRANCH'."
echo "Now hard-refresh the browser: Ctrl+Shift+R"
