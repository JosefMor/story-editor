# Story editor agent guide

## Project architecture

- The application is a Tiptap 3 editor implemented as plain JavaScript.
- Bootstrap 5 supplies the surrounding UI and styles. Do not add Bootstrap 4 or
  legacy directional utilities such as `ml-*` and `mr-*`.
- Apache 2.4 and PHP 8.1+ serve the runtime. Node.js 20+ and npm are build-time
  tools; do not introduce a required Node service.
- `assets/editor.js` is bundled to `public/editor.bundle.js`.
  `public/bootstrap.min.css` is copied from the locked Bootstrap package.
- Clipboard and editor HTML are normalized in the browser for usability only.
  `src/HtmlSanitizer.php` is the independent storage trust boundary and must
  continue to run before story HTML is saved.
- `api/upload-image.php` validates local uploads. `RemoteImageImporter` validates
  remote image downloads and uses the same upload directory.

## Portable development and operations

- Treat the current repository root as the project boundary. Use
  repository-relative paths and `${workspaceFolder}` in tools and
  documentation; never commit workstation-specific absolute paths.
- Default runtime paths resolve from `config/app.php`: `public/`, `api/`,
  `stories-repo/`, `public/uploads/`, and `paragraph-templates/`.
- Environment variables override those paths and URL settings for local,
  container, Apache, and VS Code Remote installations. Keep new configuration
  documented in `README.md`.
- Keep the browser-visible base URL distinct from filesystem paths. Generate
  navigation, API, asset, and upload-browser URLs from
  `STORY_EDITOR_BASE_PATH`; persist generated image references in the portable
  `uploads/<name>` form instead of embedding a host-root URL.
- The PHP built-in server is the portable development server. Apache-specific
  checks must use the deployment's configured host and are not tied to any
  particular `.test` domain or Apache installation path.
- VS Code Remote on Debian and local macOS use the same repository tasks and
  configuration. Do not assume a local Apache prefix, user, port, or hostname.

## Actions that do not require approval

- Read or edit files inside this repository when the change is within the
  requested scope.
- Run `npm install`, `npm ci`, the asset build/watch tasks, and the PHP
  development server.
- Run PHP syntax checks, focused repository tests, and frontend build checks.
- Make localhost/loopback HTTP requests for development verification, and
  forward a development port through VS Code.

## Actions that require approval

- Change production Apache, PHP-FPM, virtual-host, or operating-system
  configuration.
- Write outside the repository, including a deployed site directory or a shared
  operational data location.
- Upload, import, replace, or delete images or stories in a deployed
  environment.
- Run destructive repository or filesystem commands, or delete untracked data
  that may belong to the user.
- Upgrade PHP, Node.js, Apache, or a major frontend dependency/runtime.
- Make a pull request or commit unless the user explicitly requests it.

## Editing rules

- Preserve the approved HTML allow-list in `HtmlSanitizer.php`. Changes to tags,
  attributes, URL policy, image classes, or sanitization order require focused
  server-side tests and matching browser behavior.
- Never treat Tiptap JSON, `innerHTML`, or browser normalization as storage-safe.
  The PHP endpoint must re-import, validate, and sanitize before persistence.
- Keep upload and remote-import behavior on one directory and URL pipeline.
  Reject malformed input explicitly; do not silently substitute different
  content.
- Prefer small, focused changes and existing plain-PHP/JavaScript patterns.
- Update affected README configuration, Apache examples, scripts, and tests with
  behavior changes.

## Smallest validation set

Run the checks that match the change:

```sh
php -l <changed-file.php>
php tests/configuration.php
npm run build
```

For deployment-script changes, also run
`bash -n scripts/*.sh tests/sync-installations.sh` and
`tests/sync-installations.sh`. Use the two-target script's `--dry-run` before
real synchronization.

For endpoint or UI work, run `npm run serve`, forward or bind the configured
development port, and verify the relevant route over localhost. Do not modify
production configuration merely to test a change.
