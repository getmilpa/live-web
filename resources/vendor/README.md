# Vendored front-end assets

Third-party assets vendored as-is (ADR#10: runtime first, bundler later — this package has no JS
build; the files are served verbatim by whoever mounts the live routes).

- **`alpine.min.js`** — Alpine.js **3.14.3**, the official **CSP build** (`@alpinejs/csp`), byte for byte.
  - Source: `https://cdn.jsdelivr.net/npm/@alpinejs/csp@3.14.3/dist/cdn.min.js`
  - License: **MIT** (© Caleb Porzio and contributors). The minified build carries no license banner; the
    attribution lives here.
  - SHA-256: `1c96c0da1cbc1c4f4e82993be925423215bcf8739f796d4cf69955e87eaedf61`

  This build never evaluates a string as code, so it runs without `'unsafe-eval'`. It reads a binding as a
  property path and calls it when it is a function; see [docs/CSP-MIGRATION.md](../../docs/CSP-MIGRATION.md).
  A text search does not tell the two builds apart: this one still contains the standard evaluator, and
  replaces it on its last line, before Alpine starts. `tests/js/strict-csp.test.mjs` runs it with code
  generation switched off, and `tests/browser` under the real header.

  Update by hand (bump the version and the SHA-256 here, and the version in
  `Milpa\Live\Support\ClientRuntime`):
  ```
  curl -fsSL https://cdn.jsdelivr.net/npm/@alpinejs/csp@3.14.3/dist/cdn.min.js -o resources/vendor/alpine.min.js
  sha256sum resources/vendor/alpine.min.js
  ```
