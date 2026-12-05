# Editor flows

## Save

1. The editor serializes current Tiptap HTML.
2. `POST /api/save.php` receives a JSON `html` field and optional `fileName`.
3. Remote and embedded images are imported into local validated storage.
4. `HtmlSanitizer` applies the server-side allow-list.
5. A validated story name optionally writes the approved HTML.
6. The response updates the preview and formatted approved-HTML display.

The save request has a 1 MB HTML limit. Expected failures return JSON and a
suitable HTTP status.

## Paste and HTML import

Clipboard HTML is normalized in the browser to the supported editor schema.
Embedded image data remains temporary while editing; it is not trusted as stored
content. On save, PHP decodes, size-checks, validates, and converts each embedded
image to a generated local upload.

Other supported sources:

- Local `.html` and `.htm` files.
- Accessible or published Google Docs URLs.
- Existing fixture files.
- Editable HTML in the large modal.

A restricted Google document cannot be fetched by the server. Download it as a
web page and use the local HTML file import instead.

## Image flows

Direct uploads use `upload-image.php`, which validates and moves browser
multipart uploads. Cropped images use the same endpoint.

Remote images are downloaded only through the importer. Temporary downloads are
created inside the final upload directory so validation and final rename occur
on one filesystem. This avoids cross-filesystem or policy-denied moves.

## Links and image links

Text links are Tiptap link marks. A selected image stores its own safe `href`.
The image and an optional caption are rendered inside the resulting anchor and
sanitized again by PHP on save.

## Unsaved changes

Editor updates and filename changes mark the document dirty. Clicking an
application link opens a Save/Discard/Cancel dialog. Browser reload, tab close,
and external navigation still use the browser-native warning, because web pages
cannot replace those controls.

## Preview-only features

The preview adds a divider after its first paragraph and computes character,
word, and image counts. These nodes and counts are generated from a copy and do
not change editor or stored HTML.

The Server-approved HTML section is collapsed by default. Its indented output is
display-only; saving still uses the unformatted sanitized response.
