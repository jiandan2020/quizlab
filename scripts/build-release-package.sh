#!/bin/sh
# Build the clean in-app update package: quizlab-v<version>.zip
# Contains only quizlab/{app,public,VERSION,README.md} — no docs/, scripts/,
# .gitignore, LICENSE, data/ or database, so the in-app updater accepts it.
set -eu
cd "$(dirname "$0")/.."
version=$(tr -d ' \t\r\n' < VERSION)
out=${1:-"quizlab-v${version}.zip"}
case "$out" in
  /*) ;;
  *) out="$(pwd)/$out" ;;
esac
staging=$(mktemp -d)
trap 'rm -rf "$staging"' EXIT
mkdir "$staging/quizlab"
cp -R app public "$staging/quizlab/"
cp VERSION README.md "$staging/quizlab/"
rm -f "$out"
(cd "$staging" && zip -qr "$out" quizlab)
echo "built $out"
