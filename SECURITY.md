# Security Policy

## Reporting a vulnerability

Please report security issues by email to **info@mindtwo.de** — do not open a
public issue. We will confirm receipt, investigate, and coordinate a fix and
disclosure timeline with you.

## Design notes

- PDFs are processed by the poppler-utils command line tools. Every call passes its
  arguments as an array to `proc_open`, never through a shell, so file names cannot
  inject commands. Each call has a timeout.
- Conversion runs into its own directory; on failure the directory is removed and the
  published flipbook stays untouched.
- The server-side text version is HTML-escaped. The viewer builds all markup with
  `textContent` and never inserts PDF text as HTML.
- The viewer loads no third-party resources: no CDN, no fonts, no tracking.
