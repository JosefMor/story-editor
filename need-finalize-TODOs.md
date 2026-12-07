TODO: extend editor from TipTap features for adding

DONE: youtube
Uses the Tiptap YouTube extension with configuration in `assets/media-config.js`.
It defaults to privacy-enhanced youtube-nocookie embeds, controls enabled, no
autoplay, and same-origin-safe publishing attributes.

DONE: audio
Uses the Tiptap Audio extension. Audio is remote-link-only with native controls
and metadata preload. Base64 and local upload data are rejected.


Horizontal Rule — DONE

Emoji — QUESTION: Should emoji insertion use a fixed curated picker or a
searchable native emoji picker?

show Invisible characters — DONE

Find and replace button - function — DONE


DONE: add four imagages in row possiblity

DONE: paragraph style selector and `paragrapheditor.css` implement lead, note,
quote, and caption styles.

NEED PREPARATION: Propose code that checks whether the classes in the inserted code are consistent with the CSS files used by the site. If they are, do not strip the code; instead, create a button labeled "Remove loaded styles."
these .css files are there
    <link rel="stylesheet" href="http://b25.bydleni.test/_g24/assets/css/font-awesome.min.css">
    <link rel="stylesheet" href="http://b25.bydleni.test/_g24/assets/css/magnific-popup.css">
    <link rel="stylesheet" href="http://b25.bydleni.test/_g24/assets/css/nice-select.css">
    <link rel="stylesheet" href="http://b25.bydleni.test/_g24/assets/css/slick.css">
    <link rel="stylesheet" href="http://b25.bydleni.test/_g24/assets/css/stellarnav.css">
    <link rel="stylesheet" href="http://b25.bydleni.test/_g24/assets/css/default.css">
    <link rel="stylesheet" href="http://b25.bydleni.test/_g24/assets/css/style.css">
    <link rel="stylesheet" href="http://b25.bydleni.test/_g24/assets/styles/vintage.css">
    <link rel="stylesheet" href="http://b25.bydleni.test/_g24/assets/styles/flex-container.css">
    <link rel="stylesheet" href="http://b25.bydleni.test/assets/styles/app-seQzyJS.css">

QUESTION: Class validation must define which elements may retain site classes,
whether descendants may retain them, and whether unknown classes should be
removed or reported. The listed HTTP development stylesheets are not safe as a
production validation allow-list without server-side fetching/cache rules.