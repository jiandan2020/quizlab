#!/bin/sh
# Build the clean in-app update package from a committed Git tree.
set -eu
cd "$(dirname "$0")/.."
revision=$(git rev-parse --verify HEAD)
if ! git diff --quiet "$revision" -- app public VERSION README.md LICENSE scripts/obsolete-files.txt; then
  echo 'Commit the release files and regenerated manifest first.' >&2
  exit 1
fi
php scripts/make-manifest.php --check
version=$(tr -d ' \t\r\n' < VERSION)
out=${1:-"quizlab-v${version}.zip"}
case "$out" in
  /*) ;;
  *) out="$(pwd)/$out" ;;
esac

# Stage next to the destination so promotion is a single same-filesystem rename.
staging=$(mktemp -d "$(dirname "$out")/.quizlab-package.XXXXXX")
trap 'rm -rf "$staging"' 0
git archive --format=zip --prefix=quizlab/ --output="$staging/package.zip" \
  "$revision" -- app public VERSION README.md
php scripts/verify-release-package.php "$staging/package.zip"
php -r 'if (!rename($argv[1], $argv[2])) exit(1);' "$staging/package.zip" "$out"
echo "built $out"
