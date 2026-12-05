# Story editor prototype

## Runtime architecture

The Production target is Apache with PHP and Bootstrap 5. Node.js/npm is optional at runtime and
is used only to install frontend packages and build static assets.

```text
Browser
  -> Apache
     -> PHP API endpoints
     -> static Tiptap/Bootstrap assets
```

No Node process, npm web server, or JavaScript server-side processing is needed
after `npm run build`.

## Requirements

Apache:

- Apache 2.4 with `mod_alias` and PHP enabled
- A PHP 8.1+ handler module (or PHP-FPM)
- Document root: `public/`

PHP extensions:

- `curl`
- `dom`
- `fileinfo`
- `mbstring`

Writable by the Apache/PHP-FPM user:

- The configured upload directory (default: `public/uploads/`)
- The configured story directory (default: `stories-repo/`)

Build-time only:

- Node.js 20 or newer
- npm with lockfile support

## Editor controls

- **Normal** clears block/node formatting and inline marks from the selection.
- Select an image to reveal its controls. **Full width** applies to that image;
  Gallery 2/3 groups it with the next consecutive image(s).
- **Toggle caption** displays the image alt text below full-width and gallery images.
- **Crop** uses Cropper.js and inserts the cropped PNG as a new image. Remote
  images are downloaded first through the server importer and are then cropped
  from a portable local `uploads/...` reference, so source-host CORS is not
  required and the application base path is not embedded in saved content. Domains
  excluded in `config/image-import.php` remain remote and cannot be cropped.
- Paragraph templates are HTML files in `paragraph-templates/`. `{{text}}` is
  replaced by the selected text or by `vlozte text` at an empty cursor.

## Local development

```sh
npm install
npm run build
npm run serve
```

The server binds to `127.0.0.1:8087` by default. Set `STORY_EDITOR_HOST` and
`STORY_EDITOR_PORT` for another loopback address, container, or forwarded port:

```sh
STORY_EDITOR_HOST=0.0.0.0 STORY_EDITOR_PORT=8090 npm run serve
```

Open the matching local URL. With VS Code Remote, run the **Story editor: Serve**
task and forward the configured port; no machine-specific Apache path is
required.

## Production installation

From the project directory:

```sh
./scripts/install.sh
./scripts/build.sh
```

`install.sh` runs `npm ci`, so the committed `package-lock.json` determines the
exact frontend dependency versions. `build.sh` creates:

- `public/editor.bundle.js`
- `public/bootstrap.min.css`

These generated files can be built on the deployment server, in CI, or on a
trusted build machine and copied to the server. If `npm` is not installed on the
Apache server, build the assets during deployment. The server only needs the
generated files; it does not need `node_modules/`.

Configure Apache using `config/apache-story-editor.conf.example`, replacing the
`STORY_EDITOR_ROOT` and `STORY_EDITOR_BASE_PATH` defines with the deployment
values. The example uses `/story-editor/` and includes the equivalent root
virtual-host behavior by changing its defined base path to `""`. Serve `public/`
at the selected URL prefix and alias `api/` below that same prefix. Do not expose
the project root, source files, fixtures, package files, or story directory.
For document-root installations without the optional `/api/` alias, the
matching bridge entry points below `public/api/` invoke the same server-side
validated endpoints.

After deployment, keep writable permissions narrowly scoped:

```sh
install -d -o www-data -g www-data -m 0750 stories-repo public/uploads
```

Replace `www-data` with the actual PHP-FPM/Apache account.

The command above applies only to the default directories. For configured
external directories, create and permission those exact configured paths
instead.

## Synchronize two installations

`scripts/sync-installations.sh` updates exactly two existing Git checkouts to one
commit. It accepts local repository paths and SSH specifications in
`[user@]host:absolute/path` form, so the same command works from a workstation or
a Debian VS Code Remote host:

```sh
# Resolve HEAD once and deploy that exact commit to two local checkout paths.
./scripts/sync-installations.sh /srv/story-editor-local /srv/story-editor-staging

# Preview the same operation, including an SSH target.
./scripts/sync-installations.sh --dry-run \
  /srv/story-editor-local deploy@example.test:/srv/story-editor

# Pin a tag, branch, or commit instead of HEAD.
./scripts/sync-installations.sh --ref v1.2.3 \
  /srv/story-editor-local deploy@example.test:/srv/story-editor
```

Set `STORY_EDITOR_DEPLOY_REF` as an alternative to `--ref`. The script resolves
the source ref to a full object ID before contacting either target. It is
intentionally limited to two distinct targets so one invocation matches the
project's local and remote installation pair.

For each target, the worker fetches `origin`, rejects unrelated tracked or
untracked changes, preserves the configured story and upload directories, checks
out the resolved commit detached, runs `scripts/install.sh` and
`scripts/build.sh`, and restores runtime data. It never changes Apache, PHP-FPM,
or environment files and does not create a new checkout. Run it from a shell
account that can update the target checkout; SSH targets still require normal
SSH key/agent access. The target must have Git, PHP 8.1+, Node.js 20+, npm, and
the locked package registry access needed by `npm ci`.

Run `--dry-run` first. Review any reported dirty path rather than forcing
deployment. Runtime story/upload changes are the sole permitted local changes
and are copied aside and restored. A custom external runtime directory is not
managed by Git and is left untouched in place.

## Runtime configuration

`config/app.php` is the single PHP path boundary. Relative filesystem values
resolve from the repository root; absolute values are accepted for deployments
that intentionally keep writable data outside the checkout. All URL values are
web-root absolute paths, not filesystem paths.

| Variable | Default | Purpose |
| --- | --- | --- |
| `STORY_EDITOR_BASE_PATH` | empty | Optional URL prefix, for example `/story-editor`; `/` means root deployment |
| `STORY_EDITOR_PUBLIC_DIR` | `public` | Static application directory used by the PHP router |
| `STORY_EDITOR_API_DIR` | `api` | PHP endpoint directory used by the PHP router |
| `STORY_EDITOR_STORIES_DIR` | `stories-repo` | Writable story HTML directory |
| `STORY_EDITOR_UPLOADS_DIR` | `public/uploads` | Writable validated-image directory |
| `STORY_EDITOR_TEMPLATES_DIR` | `paragraph-templates` | Paragraph-template HTML directory |
| `STORY_EDITOR_UPLOADS_URL` | `<base path>/uploads/` | Optional assertion of the expected browser-visible upload prefix |
| `STORY_EDITOR_LEGACY_UPLOADS_URLS` | `/uploads/` | Comma-separated old prefixes migrated to portable references |

If an upload directory is outside `public/`, alias that filesystem directory to
`<base path>/uploads/` in Apache. `STORY_EDITOR_UPLOADS_URL` is not an
independent second base path; if set, it is validated to equal that derived
URL. This prevents saved `uploads/...` references and Apache from pointing at
different public locations. The PHP sanitizer accepts only generated image
names below recognized upload prefixes; an arbitrary local path is not accepted.

The browser-visible base path is a URL prefix, never a filesystem path. It must
contain only URL-safe path segments; query strings, fragments, backslashes,
repeated slashes, and `.`/`..` segments are rejected. A trailing slash is
accepted and normalized.

API responses and saved HTML use `uploads/<generated-name>` rather than an
absolute `/uploads/...` or environment-specific `/story-editor/uploads/...`
URL. The editor page resolves that portable reference below its current
application base path. On save and load, recognized current and legacy absolute
prefixes are converted to the portable form. When moving older content from a
custom prefix, add that prefix to `STORY_EDITOR_LEGACY_UPLOADS_URLS` until the
stories have been re-saved. Copying an uploaded image still requires the same
matching file in the configured upload directory.

The image importer additionally supports:

| Variable | Default |
| --- | --- |
| `STORY_EDITOR_IMAGE_EXCLUDED_DOMAINS` | `localhost,127.0.0.1,example.com` |
| `STORY_EDITOR_MAX_IMAGE_BYTES` | `5242880` |
| `STORY_EDITOR_MAX_IMAGES` | `20` |
| `STORY_EDITOR_IMAGE_TIMEOUT_SECONDS` | `10` |

Set Apache/FPM or shell environment variables directly. The application does
not load a dotenv file, so no secret-bearing local environment file is needed.
`npm run build` reads the same PHP path configuration and creates the configured
writable directories.

## Configuration diagnostics

Open `diagnostics.php` on the configured Apache development host to inspect paths,
permissions, PHP extensions, upload limits, and functional HTML/image storage.
Each generated story and image is removed after verification. The page also
accepts a real browser image upload to test the exact `move_uploaded_file()` path.

Diagnostics are available automatically to loopback clients. For other
development addresses, set a strong `STORY_EDITOR_DIAGNOSTICS_TOKEN` in the
Apache/PHP environment and open
`diagnostics.php?token=<the configured token>`. Do not enable this diagnostics
token on a public production host.

## Prototype flow

1. Clipboard or fixture HTML is normalized in the browser.
2. Tiptap accepts only the enabled document schema.
3. The save endpoint independently sanitizes the submitted HTML.
4. Approved HTML is returned to the editor and optionally written to
   `<configured story directory>/<file-name>.html`.

## Approved schema

- Blocks: `p`, `h2`, `h3`, `ul`, `ol`, `li`, `blockquote`, `pre`, `code`
- Marks/text: `strong`, `em`, `br`, links
- Images: `img` with `src`, `alt`, and `class="article-image"`
- Tables: `table`, `thead`, `tbody`, `tr`, `th`, `td`
- Links: relative URLs, HTTP(S), and `mailto`; all links receive a fixed safe `rel`
- Images: portable `uploads/<generated-name>` references or HTTP(S) URLs

All other elements, attributes, classes, inline styles, scripts, embedded objects, and event handlers are removed or safely unwrapped.

## Security boundary

Browser normalization is only a user-experience feature. `POST /api/save.php` independently rejects or strips unsupported markup and is
the only path to saved HTML. The endpoint limit is 1 MB. A non-empty validated
`fileName` replaces `<configured story directory>/<fileName>.html`; an empty `fileName` returns
the sanitized preview without writing a story file.

`POST /api/upload-image.php` accepts JPEG, PNG, WebP, GIF, and SVG files up to 5 MB,
validates their detected MIME type and image structure, sanitizes SVG active
content, generates server-side filenames, and stores them outside the fixture
directory. Unsupported-file errors include the detected MIME type and observed
file path.

When saving, `RemoteImageImporter` also downloads supported remote images copied
from another page and rewrites their `src` values to portable `uploads/...`
references. Domains in
`config/image-import.php` remain externally linked. Downloads reject non-image
content, private/reserved network targets, redirects, oversized files, and more
than the configured image count. If one referenced image cannot be imported,
the save request fails explicitly rather than silently publishing a different
set of assets.

To keep images on their original host, add exact domains or parent domains to:

```php
'excluded_domains' => ['cdn.example.org', 'example.net']
```

Domain matching includes subdomains.

## Verification result

The Word-like, Google Docs-like, and generic fixtures remove source styling, scripts/event handlers, unsafe links, and inline image data. The Tiptap schema and PHP sanitizer produce the same approved HTML element set.

Known limitation: generic Office list markers such as `1.` are not reliably converted to semantic `<ol><li>` structures by the free DOM normalization. A dedicated Office importer is justified only if real fixture documents show enough lost structure. Do not add a second live editor.
