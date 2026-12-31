#!/bin/sh
# Exercise the real packager and updater using a throwaway checkout.
set -eu
root=$(CDPATH= cd -- "$(dirname "$0")/.." && pwd)
tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' 0
git clone -q --no-hardlinks -- "$root" "$tmp/source"
cd "$tmp/source"

# These local files must not enter the manifest or release asset.
printf 'synthetic local config\n' > app/release-untracked-fixture.txt
printf 'synthetic local asset\n' > public/release-untracked-fixture.txt
mkdir -p data
printf 'synthetic local data\n' > data/release-untracked-fixture.txt

out="$tmp/update.zip"
sh scripts/build-release-package.sh "$out"
if unzip -Z1 "$out" | grep -F 'release-untracked-fixture.txt'; then
  echo 'Untracked files leaked into release archive' >&2
  exit 1
fi
unzip -p "$out" quizlab/README.md | php -r '
    if (!str_contains(stream_get_contents(STDIN), trim(file_get_contents("LICENSE")))) {
        fwrite(STDERR, "Release archive is missing the full license notice\n");
        exit(1);
    }
'

# Install the asset through the real updater, but only into the test directory.
install="$tmp/install"
mkdir -p "$install/app" "$install/public/assets" "$install/data"
cp app/update.php "$install/app/update.php"
printf '0.0.0\n' > "$install/VERSION"
printf 'synthetic database sentinel\n' > "$install/data/keep.txt"
printf 'old documentation\n' > "$install/app/CHANGELOG.md"
php -r '
    require $argv[1] . "/app/update.php";
    $result = ql_apply_update(file_get_contents($argv[2]));
    if (!$result["ok"]
        || ql_current_version() !== trim(file_get_contents("VERSION"))
        || file_get_contents($argv[1] . "/data/keep.txt") !== "synthetic database sentinel\n"
        || file_exists($argv[1] . "/app/CHANGELOG.md")) {
        fwrite(STDERR, "Release archive did not update as expected\n");
        exit(1);
    }
' "$install" "$out"

# A committed change without a refreshed manifest must fail, preserving any
# previously usable package at the destination.
cp "$out" "$tmp/previous.zip"
printf '\nSynthetic post-manifest change.\n' >> README.md
git -c user.name=QuizLab -c user.email=quizlab@example.invalid \
  commit -q -m 'Test stale release manifest' -- README.md
if sh scripts/build-release-package.sh "$out"; then
  echo 'A stale manifest reached the release package' >&2
  exit 1
fi
cmp "$tmp/previous.zip" "$out"

# Force failure after creating the temporary ZIP: an empty release file has
# a valid manifest hash but is rejected by the updater contract.
touch app/release-empty-fixture.txt
git add app/release-empty-fixture.txt
php scripts/make-manifest.php
git add app/manifest.json
git -c user.name=QuizLab -c user.email=quizlab@example.invalid \
  commit -q -m 'Test unusable release content'
if sh scripts/build-release-package.sh "$out"; then
  echo 'An empty release file reached the release package' >&2
  exit 1
fi
cmp "$tmp/previous.zip" "$out"
echo 'Release package regression passed'
