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