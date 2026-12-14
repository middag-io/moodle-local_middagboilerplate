#!/usr/bin/env bash
# Swap release-candidate versions into the render gate before installing.
#
# The committed floors (composer.json, ui/package.json) resolve the 2.0
# release candidates the boilerplate was proven with. To gate another
# candidate, set any of these variables (the workflow_dispatch inputs of
# render-gate.yml map to them):
#
#   UI_CONSTRAINT         Composer constraint for middag-io/ui, e.g. 1.14.0-RC1
#   FRAMEWORK_CONSTRAINT  Composer constraint for middag-io/framework
#   MOODLE_CONSTRAINT     Composer constraint for middag-io/moodle
#   MIN_STABILITY         Composer minimum-stability when a constraint is set
#                         (default RC; use dev for a branch, e.g.
#                         "dev-my-branch as 1.14.0")
#   REACT_VERSION         npm version or tag of @middag-io/react, e.g. 0.50.0-rc.0
#
# framework and moodle require middag-io/ui themselves, so a ui major (2.x)
# needs matching framework and moodle constraints too.
#
# Usage: apply-overrides.sh <plugin-dir>
# With no variable set it changes nothing. Values come from the environment
# only, never interpolated into the workflow script, and are checked below.
set -euo pipefail

PLUGIN_DIR="${1:?Pass the plugin directory.}"

# Composer constraints and npm versions: letters, digits, space and . - _ ^ ~ * | / @ , < > = !
readonly SAFE_VALUE='^[A-Za-z0-9 ._^~*|/@,<>=!-]+$'
readonly STABILITIES='^(dev|alpha|beta|RC|stable)$'

check_value() {
  local name="$1" value="$2"
  if [[ ! "$value" =~ $SAFE_VALUE ]]; then
    echo "::error::$name has characters outside the allowed set: refusing it" >&2
    exit 1
  fi
}

composer_overrides=()
for pair in "middag-io/ui=${UI_CONSTRAINT:-}" \
            "middag-io/framework=${FRAMEWORK_CONSTRAINT:-}" \
            "middag-io/moodle=${MOODLE_CONSTRAINT:-}"; do
  package="${pair%%=*}"
  constraint="${pair#*=}"
  [ -n "$constraint" ] || continue
  check_value "$package constraint" "$constraint"
  composer_overrides+=("${package}:${constraint}")
done

if [ "${#composer_overrides[@]}" -gt 0 ]; then
  stability="${MIN_STABILITY:-RC}"
  if [[ ! "$stability" =~ $STABILITIES ]]; then
    echo "::error::MIN_STABILITY must be one of dev, alpha, beta, RC, stable (got: $stability)" >&2
    exit 1
  fi
  echo "Composer overrides (minimum-stability ${stability}): ${composer_overrides[*]}"
  composer --working-dir="$PLUGIN_DIR" config minimum-stability "$stability"
  composer --working-dir="$PLUGIN_DIR" require --no-update --no-interaction "${composer_overrides[@]}"
else
  echo "No Composer override: the committed floors apply."
fi

if [ -n "${REACT_VERSION:-}" ]; then
  check_value "@middag-io/react version" "$REACT_VERSION"
  echo "npm override: @middag-io/react@${REACT_VERSION}"
  # Rewrite the pin and the lockfile so the later `npm ci` installs it.
  npm --prefix "$PLUGIN_DIR/ui" pkg set "dependencies.@middag-io/react=${REACT_VERSION}"
  npm --prefix "$PLUGIN_DIR/ui" install --package-lock-only --no-audit --no-fund
else
  echo "No npm override: ui/package.json applies."
fi
