#!/usr/bin/env bash
#
# Builds the installable plugin ZIP: the tracked runtime files of this
# checkout, the production Composer vendor tree and the built React entry
# (dist/), under one top folder named after the plugin, as Moodle's plugin
# installer expects.
#
# Usage: bin/build-zip.sh [output-dir]
#
# The release workflow runs this script on the release tag and attaches the
# ZIP to the GitHub release; the render gate runs it on every change. Run it
# the same way to build the ZIP yourself.
#
# Steps:
#   1. builds ui/ (npm ci + npm run build) into dist/;
#   2. copies the tracked files of this checkout, minus the development-only
#      paths listed in dev_paths below, and dist/ into a staging folder;
#   3. runs `composer install --no-dev --optimize-autoloader` in the staging
#      folder, so the vendor tree of this checkout is never shipped or changed;
#   4. zips the staging folder as <output-dir>/<component>-<release>.zip and
#      prints its path, the only line written to stdout (build logs go to
#      stderr).
#
# The component and the release come from version.php. Needs php, git,
# composer, zip and unzip on the PATH, and node and npm for step 1. Set
# SKIP_UI_BUILD=1 to reuse an existing dist/ build.
#
# Only tracked files are shipped, so the script stops when a shipped path has
# uncommitted changes or untracked files: a new class left out of `git add`
# would be missing from the ZIP. Commit them first, or set ALLOW_DIRTY=1 to
# build anyway (the working tree version of each tracked file is shipped).

set -euo pipefail

die() {
    echo "build-zip: $*" >&2
    exit 1
}

for tool in php composer zip unzip git; do
    command -v "$tool" >/dev/null || die "$tool is required"
done

root="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
out_dir="${1:-$root/.tmp/zip}"

read -r component release < <(php -r '
    $plugin = new stdClass();
    define("MOODLE_INTERNAL", true);
    define("MATURITY_ALPHA", 50);
    define("MATURITY_BETA", 100);
    define("MATURITY_RC", 150);
    define("MATURITY_STABLE", 200);
    include $argv[1];
    echo ($plugin->component ?? ""), " ", ($plugin->release ?? ""), "\n";
' "$root/version.php")
[[ "$component" =~ ^[a-z]+_[a-z0-9_]+$ ]] || die "version.php has no valid \$plugin->component: '$component'"
[[ "$release" =~ ^[0-9A-Za-z.+-]+$ ]] || die "version.php has no valid \$plugin->release: '$release'"
# The folder name under the plugin type directory (local/<name>).
name="${component#*_}"

# Development-only paths: never part of an installed plugin.
dev_paths=(
    ':!ui' ':!e2e' ':!tests' ':!bin' ':!docs' ':!.github'
    ':!.gitignore' ':!AGENTS.md' ':!phpunit.xml.dist'
    ':!release-please-config.json' ':!.release-please-manifest.json'
)

dirty="$(cd "$root" && git status --porcelain --untracked-files=all -- . "${dev_paths[@]}")"
if [[ -n "$dirty" ]]; then
    if [[ "${ALLOW_DIRTY:-0}" == '1' ]]; then
        echo "build-zip: ALLOW_DIRTY=1, building with uncommitted changes (untracked files are left out):" >&2
        echo "$dirty" >&2
    else
        echo "$dirty" >&2
        die 'shipped files have uncommitted changes or untracked files (listed above); commit them or set ALLOW_DIRTY=1'
    fi
fi

# 1. The React entry. amd/build/inertia_app.min.js loads dist/app.js and dist/app.css.
if [[ "${SKIP_UI_BUILD:-0}" != '1' ]]; then
    command -v npm >/dev/null || die 'npm is required (or set SKIP_UI_BUILD=1)'
    (cd "$root/ui" && npm ci --no-audit --no-fund && npm run build) >&2
fi
for asset in app.js app.css; do
    [[ -s "$root/dist/$asset" ]] || die "dist/$asset is missing; the UI build did not run"
done

# 2. Staging: the tracked shipped files, as they are in the working tree.
work="$(mktemp -d)"
trap 'rm -rf "$work"' EXIT
stage="$work/$name"
mkdir -p "$stage"

(
    cd "$root"
    git ls-files -z -- . "${dev_paths[@]}" | while IFS= read -r -d '' file; do
        [[ -e "$file" ]] || continue
        mkdir -p "$stage/$(dirname "$file")"
        cp -p "$file" "$stage/$file"
    done
)
cp -Rp "$root/dist" "$stage/dist"

# 3. Production dependencies: the plugin's entry points require vendor/autoload.php.
(
    cd "$stage"
    composer install --no-dev --optimize-autoloader \
        --no-interaction --prefer-dist --no-progress --no-scripts
) >&2
[[ -f "$stage/vendor/autoload.php" ]] || die 'composer install did not write vendor/autoload.php'

# 4. The ZIP, with the plugin's folder name as its top folder.
mkdir -p "$out_dir"
out_dir="$(cd "$out_dir" && pwd)"
zip_file="$out_dir/$component-$release.zip"
rm -f "$zip_file"
(cd "$work" && zip -rqX "$zip_file" "$name")

echo "build-zip: $(unzip -Z1 "$zip_file" | wc -l | tr -d ' ') entries in $zip_file" >&2
echo "$zip_file"
