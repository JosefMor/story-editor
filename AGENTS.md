# this folder is for subproject: testing a selecting javascript wysiwyg editor for HTML new with 
- For development and verification activities in this project, do not ask for confirmation before making HTTP or HTTPS requests.
- All `curl` actions for development and verification are pre-approved; run them directly without confirmation.
- CLI commands operating within `/usr/local/slon/repostpr/projects/dbdevel26/story-editor/public` are pre-approved; run them directly when needed.
- Target runtime is Apache + PHP. Node/npm is build-time tooling only unless a later evaluated transformation explicitly requires a persistent Node service.
- Browser styling uses Bootstrap 5; do not add Bootstrap 4 dependencies or directional utilities such as `ml-*` and `mr-*`.
- Production installation, Apache configuration, writable paths, PHP extensions, and Node/npm requirements are documented in `README.md`.
- The Apache/PHP test site is `http://story-editor.bydleni.test/`. Its document root is `/usr/local/slon/repostpr/projects/dbdevel26/story-editor/public`, and its virtual-host configuration is `/opt/homebrew/etc/httpd/extra/apache-story-editor.conf`. Use this site instead of the PHP development server when verifying Apache-specific behavior.
- possiblity copy from html google.doc, MS Word
- insert images
- produced clean html, maybe with predefined styles, HTML elements, so copied parts will be transformed to it
- editor will have only selected possible styles, elements, inserted parts will be changed to it
- transformations could be done in javascript-browser or in server php or in combination


for css - javascript framework will be used twitter bootstrap 4.0 / or some library only for edited element

## TODO: Select a WYSIWYG editor

Create a minimal Bootstrap 4 prototype and evaluate:

- **Tiptap** — modern schema-based editor; good for custom toolbars, controlled output, images, and HTML transformations. Requires more integration work.
- **Lexical** — strong extensibility and performance; precise editor state and controlled nodes. Requires more JavaScript development and custom HTML import handling.
- **CKEditor 5** — mature editing and paste experience with a PHP-friendly integration. Some advanced features and redistribution options are license-sensitive.
- **TinyMCE** — easy setup, strong Word/Google Docs paste support, and many plugins. Check self-hosted/plugin licensing and output cleanup.
- **Summernote** — Bootstrap-oriented and simple to install. Less suitable if strict schema and clean output are required.

For PHP-side processing, evaluate:

- **HTML Purifier** — mature, configuration-driven HTML sanitization.
- **Symfony HtmlSanitizer** — modern allow-list sanitizer that can fit with Symfony components.
- **DOMDocument** plus PHP normalization — lightweight option for transformations, but sanitization rules require careful implementation.

Document, for each JavaScript editor:

- Browser-side setup complexity and PHP integration needs
- Bootstrap 4 compatibility and toolbar customization
- Google Docs and Microsoft Word paste quality
- Image insertion, upload handling, alt text, and paste behavior
- Ability to allow-list selected blocks, inline styles, marks, and attributes
- Output cleanliness, determinism, and conversion to predefined HTML classes/elements
- Accessibility, keyboard behavior, and mobile usability
- Maintenance activity, browser support, bundle size, and license/cost
- PHP-side sanitization and validation requirements

Use the same representative input in every prototype: headings, paragraphs, lists, links, bold/italic, tables, line breaks, pasted Word/Google Docs HTML, and images.

## Selection criteria

1. Only explicitly allowed HTML must reach storage.
2. Pasted content must be normalized to the predefined element and class schema.
3. Images must use the same upload and validation pipeline.
4. The preferred solution should be easy to maintain without custom forked code.
5. The prototype should produce deterministic JSON and/or clean HTML suitable for server-side validation.

## Deliverables

- A short recommendation with strengths, weaknesses, license, and estimated integration effort.
- A ranked comparison table with pass/fail results for the criteria above.
- One working proof of concept with paste cleanup and image insertion.
- The approved allowed-elements/attributes/styles configuration.
- A documented server-side sanitization boundary and threat model.

## Preliminary comparison

| Editor | Paste cleanup | Controlled HTML schema | Setup effort | Bootstrap 4 | Main concern |
| --- | --- | --- | --- | --- | --- |
| **Tiptap** | Good with custom import; paid tools improve it | Excellent | Medium | Straightforward because the editor is headless | More work for Word-specific cleanup |
| **CKEditor 5** | Very good, especially with enhanced Office paste | Excellent | Low to medium | Use a custom Bootstrap-styled skin/toolbar | GPL/commercial licensing; possible premium features |
| **Lexical** | Good with custom DOM import | Excellent | High | Possible, but nearly all UI is custom | Highest implementation and import-development effort |
| **TinyMCE** | Excellent with paid PowerPaste | Good | Low | Supported through custom styling | Best paste plugin is paid; less control than schema-first editors |
| **Summernote** | Basic | Weak to medium | Low | Excellent, because it is Bootstrap-oriented | Direct HTML model is difficult to keep deterministic and strict |

## Recommended stack

Start the proof of concept with:

1. **Tiptap with plain JavaScript** — avoid a JavaScript application framework for this small subproject.
2. **Bootstrap 4 only for the surrounding form and custom toolbar** — scope editor styles so Bootstrap does not alter article content unpredictably.
3. **Tiptap StarterKit plus a restricted set of explicit extensions** — only paragraphs, headings, lists, links, bold, italic, hard breaks, images, and any intentionally approved table support.
4. **Symfony HtmlSanitizer for server-side cleanup** or **HTML Purifier** if existing project compatibility favors it.
5. **A PHP endpoint that validates and normalizes the submitted HTML** — never trust the editor's browser output as storage-ready.

Use Tiptap JSON as the editable/intermediate format when possible and generate clean HTML after validation. Do not use `innerHTML` from arbitrary pasted content without sanitization.

Choose CKEditor 5 instead if testing shows that Tiptap requires excessive Word-paste repair and the project accepts CKEditor's licensing model. Keep Lexical as the fallback only if a highly specialized editor state becomes a requirement.

## Two-stage workflow

The intended workflow is useful:

1. **Import and normalize** content copied from HTML, Google Docs, Microsoft Word, or another editor.
2. **Edit the normalized result** using a restricted WYSIWYG schema.
3. **Sanitize and validate again on the server** before saving.

The import stage should remove or transform:

- Office/Google Docs comments, style attributes, classes, namespaces, and metadata
- Fonts, colors, margins, widths, and other visual formatting outside the approved schema
- Empty spans, paragraphs, links, lists, and unsupported wrappers
- Unsupported elements and attributes
- Inline image data; each image should use the approved upload/import pipeline
- Inconsistent headings, lists, links, tables, and line breaks

Use two responsibilities, not necessarily two complete editors:

### Preferred: one editor plus a dedicated paste/import normalizer

- Use **Tiptap** for subsequent editing.
- Implement paste conversion with Tiptap extension hooks/rules and a browser-side HTML normalizer.
- Send the normalized content through the **PHP allow-list sanitizer** before storage.
- Prefer a lightweight DOM parser such as `DOMParser` for browser-side transformation instead of another WYSIWYG editor.

This is the simplest option and avoids converting content between two editor data models.

### Alternative: specialized importer plus editor

Use a dedicated paste/import library when plain Tiptap rules fail the representative Word/Google Docs tests. Suitable candidates include an Office-paste integration from **CKEditor 5** or a paid paste solution such as **TinyMCE PowerPaste**. Import the source there, export clean HTML, and then load that HTML into Tiptap.

This combination is useful for difficult Office documents, but only if the licensing and bundle cost are acceptable. Do not keep two live visible editors or two editable document models; the first library should act as an importer only.

### Not recommended

Avoid round-tripping HTML between Tiptap and another schema-first editor such as Lexical unless tests prove a necessary feature is otherwise unavailable. Separate schemas can silently drop attributes, restructure lists/tables, or alter the document.

## Import/edit boundary

The importer produces one approved intermediate representation. The recommended order is:

1. Receive clipboard HTML and images.
2. Normalize browser HTML to the approved element/attribute schema.
3. Convert normalized HTML to Tiptap JSON.
4. Edit only through enabled Tiptap nodes and marks.
5. Serialize to clean HTML.
6. Re-sanitize and validate the HTML in PHP.
7. Store only the final server-approved HTML.

If PHP import is needed for uploaded `.html` or document content, perform the same schema mapping server-side and use the exact same allow-list. Browser and server normalization rules must be tested against the same fixtures.

## Prototype TODO

1. DONE — Bootstrap 4 demo page with a custom Tiptap toolbar.
2. DONE — Restricted Tiptap schema with selected blocks, marks, images, links, and tables.
3. DONE — Browser paste normalization removes source styles, metadata wrappers, and inline image data.
4. DONE — Validated JPEG/PNG/WebP upload endpoint with a 5 MB limit and generated filenames.
5. DONE — PHP save endpoint performs independent allow-list sanitization.
6. DONE — Representative Word-like, Google Docs-like, and generic HTML fixtures.
7. DONE — Known limitation recorded: free DOM normalization may retain Office list text as paragraphs.
8. DONE — Tiptap is the recommended baseline; CKEditor 5 remains a higher-fidelity paid/licensed comparison.
9. DONE — Browser normalizer and Tiptap are separate stages; Tiptap receives approved content only.
10. DEFERRED — An importer-only CKEditor/TinyMCE experiment is needed only if real Office fixtures fail acceptance criteria.
11. DONE — Browser and server cleanup follow the same approved schema and are exercised against shared fixtures.

See `README.md` for setup, the approved schema, the security boundary, and the verified result.

