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

- `public/uploads/`
- `stories-repo/` (when stories are saved)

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
  from a local `/uploads/...` URL, so source-host CORS is not required. Domains
  excluded in `config/image-import.php` remain remote and cannot be cropped.
- Paragraph templates are HTML files in `paragraph-templates/`. `{{text}}` is
  replaced by the selected text or by `vlozte text` at an empty cursor.

## Local development

```sh
npm install
npm run build
npm run serve
```

Open <http://127.0.0.1:8087/>.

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
sample filesystem path. Serve `public/` as the document root and expose `api/`
with the shown alias. Do not expose the project root, source files, fixtures,
package files or `stories-repo/`.

After deployment, keep writable permissions narrowly scoped:

```sh
install -d -o www-data -g www-data -m 0750 stories-repo public/uploads
```

Replace `www-data` with the actual PHP-FPM/Apache account.

## Prototype flow

1. Clipboard or fixture HTML is normalized in the browser.
2. Tiptap accepts only the enabled document schema.
3. The save endpoint independently sanitizes the submitted HTML.
4. Approved HTML is returned to the editor and optionally written to
   `stories-repo/<file-name>.html`.

## Approved schema

- Blocks: `p`, `h2`, `h3`, `ul`, `ol`, `li`, `blockquote`, `pre`, `code`
- Marks/text: `strong`, `em`, `br`, links
- Images: `img` with `src`, `alt`, and `class="article-image"`
- Tables: `table`, `thead`, `tbody`, `tr`, `th`, `td`
- Links: relative URLs, HTTP(S), and `mailto`; all links receive a fixed safe `rel`
- Images: local `/uploads/` JPEG/PNG/WebP files or HTTP(S) URLs

All other elements, attributes, classes, inline styles, scripts, embedded objects, and event handlers are removed or safely unwrapped.

## Security boundary

Browser normalization is only a user-experience feature. `POST /api/save.php` independently rejects or strips unsupported markup and is
the only path to saved HTML. The endpoint limit is 1 MB. A non-empty validated
`fileName` replaces `stories-repo/<fileName>.html`; an empty `fileName` returns
the sanitized preview without writing a story file.

`POST /api/upload-image.php` accepts JPEG, PNG, WebP, GIF, and SVG files up to 5 MB,
validates their detected MIME type and image structure, sanitizes SVG active
content, generates server-side filenames, and stores them outside the fixture
directory. Unsupported-file errors include the detected MIME type and observed
file path.

When saving, `RemoteImageImporter` also downloads supported remote images copied
from another page and rewrites their `src` values to `/uploads/...`. Domains in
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
