#!/usr/bin/env sh
#
# Builds resources/dist from resources/src: one script (StPageFlip + viewer) and the stylesheet.
# Deliberately without a Node toolchain, so every platform package can ship the files as they are.
# Run it after changing anything in resources/src and commit the result.
#
# resources/src/page-flip.browser.js is StPageFlip 2.0.7 with one patch: the render loop in
# Render.start() stops once `stopped` is set, which Flipbook.destroy() does. Upstream keeps
# requesting animation frames forever after destroy(). Re-apply the patch when updating StPageFlip.

set -eu

root="$(cd "$(dirname "$0")/.." && pwd)"
src="$root/resources/src"
dist="$root/resources/dist"

if ! grep -q 'const t=e=>{this.stopped||(this.render(e),requestAnimationFrame(t))}' "$src/page-flip.browser.js"; then
    echo "page-flip.browser.js lacks the render loop patch, see the comment in $0" >&2
    exit 1
fi

mkdir -p "$dist"

{
    echo "/*! StPageFlip 2.0.7 (render loop stops after destroy, see bin/build-assets.sh) – Copyright (c) 2020 Nodlik – MIT License – https://github.com/Nodlik/StPageFlip */"
    cat "$src/page-flip.browser.js"
    echo
    cat "$src/flipbook.js"
} > "$dist/flipbook.js"

cp "$src/flipbook.css" "$dist/flipbook.css"

echo "Built $dist"
