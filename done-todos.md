# Doladeni pure-editor.php

## add button 'Normal' text 
- DONE: Normal clears block/node formatting and inline marks from the selection.

## selected image in editor 
- DONE: selected images have a blue outline.
- DONE: select an image and use **Full width**. Gallery 2/3 groups it with the next consecutive image(s).

## image alt text value also under the image 
- DONE: Toggle caption displays alt text below full-width and gallery images.

## add button to image - crop image
- DONE: Crop uses Cropper.js, uploads a cropped PNG, and inserts it as a new image.
- DONE: remote images are first downloaded to a local upload and then cropped, avoiding source-host CORS requirements. Configured excluded domains remain remote and show an explicit error when cropping is requested.

## button to pure-editor.php UNDO (it is simple reload page)
- DONE: Undo/Reload reloads the named saved story or initial page, refreshing editor, preview, and approved HTML.

## link button
- DONE: paths beginning with `/` remain relative; bare domains receive `https://`; `http://` changes to `https://`.

## select list for elements 
- DONE: templates load from `paragraph-templates`; `{{text}}` receives selected text or `vlozte text`.
- DONE: `attention.html` and `bydlinek.html` use browser-safe template syntax.

DONE: table editing supports borders, 100% or content width, cell alignment,
row/column insertion and deletion, merge/split, header toggles, table deletion,
column resizing, and images with text in cells. Allowed table styling is
persisted through independent PHP sanitization.

DONE: bordered tables now carry the portable HTML `border` attribute in stored
content, so table borders remain visible even when a publishing system does not
load the editor stylesheet. Borderless tables persist with `border="0"`.

DONE: 100% tables now use explicit preview CSS and persist a portable
`width="100%"` attribute. Content-width tables omit this legacy width attribute
and remain auto-sized.

DONE: a separate Undo button performs Tiptap history stepping and becomes
disabled when no earlier change is available. The existing Undo/Reload control
remains available for reloading the saved document.