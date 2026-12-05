# Architecture

## Runtime model

Story Editor is a plain-JavaScript Tiptap 3 application served by Apache and PHP.
Node.js is only a build-time dependency. The deployed runtime does not require a
Node service.

```text
Browser
  -> Tiptap editor and Bootstrap UI
  -> Apache/PHP public pages
  -> PHP JSON API endpoints
     -> HTML sanitizer
     -> remote and embedded image importer
     -> image validator
     -> story repository
  -> static CSS, JavaScript, and uploaded images
```

Apache serves the `public/` directory. Depending on deployment, `/api/` is either
aliased directly to the repository `api/` directory or reached through matching
bridge entry points in `public/api/`.

## Main components

### Browser editor

`assets/editor.js` creates and controls the Tiptap editor. It:

- Normalizes pasted and imported HTML for usability.
- Provides text, table, image, gallery, crop, HTML, and template controls.
- Submits content and images to PHP endpoints.
- Shows preview-only formatting and document counters.
- Keeps display formatting separate from stored HTML.
- Warns about unsaved changes.

The build script bundles this source into `public/editor.bundle.js` and
`public/editor.bundle.css`.

### Public PHP pages

- `public/pure-editor.php` renders the editor and initial story.
- `public/index.php` lists saved stories.
- `public/diagnostics.php` verifies paths, permissions, sanitization, and file
  movement. It is restricted to loopback access unless a diagnostic token is
  configured.

### API endpoints

The canonical endpoints are in `api/`:

- `save.php`: imports referenced images, sanitizes HTML, and optionally stores a
  story.
- `upload-image.php`: validates and stores direct browser uploads.
- `import-image.php`: imports a selected remote image.
- `import-html.php`: exports accessible or published Google Docs as HTML.

`src/ApiResponse.php` standardizes JSON output and converts unexpected failures
to safe server responses while preserving details in the server log.

### Server services

- `src/HtmlSanitizer.php` is the independent storage trust boundary. It permits
  the approved HTML schema and normalizes local upload references.
- `src/RemoteImageImporter.php` imports HTTP(S), embedded data, and selected
  remote images using the same validated upload directory.
- `src/ImageValidator.php` validates MIME/image structure and sanitizes SVG.
- `src/StoryRepository.php` validates story names and reads or writes stories.

## Storage and URL separation

Filesystem paths and browser URLs are separate:

- Story and upload locations come from `config/app.php`.
- Browser links and API calls use `STORY_EDITOR_BASE_PATH`.
- Saved image references use portable `uploads/<generated-name>` values.
- No deployment-specific filesystem path is embedded in story HTML.

This keeps stories portable between root and subdirectory Apache installations.

## Security boundaries

Browser normalization is not storage validation. A story is persisted only after:

1. The browser submits editor HTML.
2. Remote and embedded images are imported and validated.
3. PHP independently sanitizes every element, attribute, and URL.
4. The story repository validates the file name and writes the approved HTML.

Uploaded files never retain an input filename. They are inspected by MIME and
image structure, assigned a random server-side name, and stored in the configured
upload directory. Diagnostics remove their temporary test files after use.

## Preview versus persisted content

The rendered preview, editor content, server-approved display, and persisted
HTML are intentionally separate:

- The preview can add presentation-only elements and counters.
- The approved-HTML panel pretty-prints a display copy.
- Neither display transformation is submitted as the canonical story.
- Saves use `editor.getHTML()`, followed by independent PHP sanitization.
