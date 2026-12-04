# Changelog

All notable changes to `mindtwo/base-flipbook` will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## 1.0.1 - 2026-12-04

### Fixed

- Viewer: flipbooks whose markup is replaced after the viewer started (Vue 2 mounting on an in-DOM template, Alpine, Livewire morphing) no longer stay in the loading state or show a copy without function. The viewer watches for new flipbook nodes, starts them and destroys viewers whose node left the page. A node that a morph emptied in place is started again. `MtFlipbook.init()` no longer skips nodes that only carry `data-flipbook-ready`, and removes what an earlier viewer built in them. Options passed to `MtFlipbook.init()` stay with their flipbook when its markup is replaced and do not carry over to other flipbooks.
- Viewer: `MtFlipbook.init(scope, options)` rebuilds flipbooks that already run with the given options instead of ignoring them, so options also apply when the viewer started the flipbook first.
- Viewer: a second copy of `flipbook.js` on the same page (e.g. from a platform package and a theme) no longer builds a second viewer into every flipbook; it leaves the page to the first copy.
- Viewer: flipbooks without an `id` get one from their position on the page instead of a counter, so a re-rendered flipbook keeps its options and deep links (`#mt-flipbook-2-seite-5`).
- Viewer: destroyed viewers no longer keep StPageFlip's render loop running. The bundled StPageFlip 2.0.7 carries a one-line patch for this; `bin/build-assets.sh` fails if it is missing.

## 1.0.0 - 2026-12-01

### Added

- `Builder`: converts a PDF into page images (WebP, JPEG fallback) in several widths, the text of every page and a `flipbook.json` manifest; progress callback, page limit, clean-up on failure.
- `Poppler`: shell-free wrapper around `pdfinfo`, `pdftoppm` and `pdftotext` with timeouts and readable errors.
- `PageText`: turns pdftotext output into paragraphs (joins lines, removes hyphenation).
- `Html`: server-side viewer markup with the title, the download link and an escaped text version (configurable heading level), a placeholder while converting, and asset tags (German and English).
- `Assets`: the bundled viewer (StPageFlip 2.0.7, MIT) for platform packages to publish.
- Viewer: double pages on desktop, single pages on phones, floating toolbar, side arrows, keyboard control, live announcements, text version, full screen, deep links (`#seite-12`), reading progress, `prefers-reduced-motion`, light and dark variant, styling through CSS custom properties, `MtFlipbook.init()` and `MtFlipbook.destroy()` for single-page apps.
- CLI `vendor/bin/flipbook` (`build`, `assets`, `check`) for platforms without a dedicated package.
