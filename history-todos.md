DONE: pasted embedded data images are retained temporarily and imported through
the server-side image validator and upload directory when the story is saved.
REVIEWED: fixed by retaining `data:image` sources in image normalization
DONE: embedded images are normalized for clipboard HTML and the editable HTML
workflow; normal file upload, remote image, template, and fixture flows remain supported.
REVIEWED: added direct HTML file import and accessible/published Google Docs URL import

TODO: test instert as google doc from file ./comam.htm and from https://docs.google.com/document/d/1DlsMFGwbkwKhpKkSAOBJROl2D_w4MHv6/edit


DONE: links are applied to selected images; visible captions are included inside
the image link and image links survive save/sanitize round trips.
REVIEWED: done

DONE: the workspace uses a light gray background, editor/preview remain white,
and secondary/danger outline controls use stronger filled contrast.
REVIEWED: styles are now scoped to the dedicated `#story-editor-app` shell

DONE: leaving a modified editor or filename prompts the browser's standard save/discard warning.
DONE: internal navigation uses Save and leave / Discard / Cancel; external reloads
retain the browser-native warning because browsers do not allow custom reload prompts


DONE: a divider is inserted after the first preview paragraph without entering editor or saved HTML.
REVIEWED: done

DONE: the preview shows live character, word, and image counts.
REVIEWED: done

DONE: Server-approved HTML is collapsed by default and expands on click.
REVIEWED: done