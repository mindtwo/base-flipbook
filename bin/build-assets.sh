#!/usr/bin/env sh
#
# Builds resources/dist from resources/src: one script (StPageFlip + viewer) and the stylesheet.
# Deliberately without a Node toolchain, so every platform package can ship the files as they are.
# Run it after changing anything in resources/src and commit the result.

set -eu

root="$(cd "$(dirname "$0")/.." && pwd)"
src="$root/resources/src"
dist="$root/resources/dist"

mkdir -p "$dist"

{
    echo "/*! StPageFlip 2.0.7 – Copyright (c) 2020 Nodlik – MIT License – https://github.com/Nodlik/StPageFlip */"
    cat "$src/page-flip.browser.js"
    echo
    cat "$src/flipbook.js"
} > "$dist/flipbook.js"

cp "$src/flipbook.css" "$dist/flipbook.css"

echo "Built $dist"
