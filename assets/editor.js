import { Editor, Extension, Node as TiptapNode } from '@tiptap/core';
import StarterKit from '@tiptap/starter-kit';
import Image from '@tiptap/extension-image';
import { Table } from '@tiptap/extension-table';
import TableRow from '@tiptap/extension-table-row';
import TableHeader from '@tiptap/extension-table-header';
import TableCell from '@tiptap/extension-table-cell';
import { NodeSelection, Plugin } from '@tiptap/pm/state';
import Cropper from 'cropperjs';
import 'cropperjs/dist/cropper.css';

const allowedElements = new Set([
  'p', 'h2', 'h3', 'ul', 'ol', 'li', 'blockquote', 'pre', 'code',
  'strong', 'b', 'em', 'i', 'br', 'a', 'img', 'table', 'thead', 'tbody',
  'tr', 'th', 'td', 'figure', 'figcaption',
]);
const unwrapElements = new Set(['span', 'div', 'section', 'article', 'font']);
const removeWithContent = new Set([
  'script', 'style', 'iframe', 'object', 'embed', 'svg', 'math',
  'template', 'noscript',
]);
const basePath = document.querySelector('meta[name="story-editor-base-path"]')?.content || '';
const uploadsUrl = document.querySelector('meta[name="story-editor-uploads-url"]')?.content || '/uploads/';
const legacyUploadsUrls = JSON.parse(
  document.querySelector('meta[name="story-editor-legacy-uploads-urls"]')?.content || '["/uploads/"]'
);
const appUrl = path => `${basePath}/${path.replace(/^\/+/, '')}`;

function normalizeHtml(html) {
  const source = new DOMParser().parseFromString(html, 'text/html');
  const output = document.createElement('div');

  function appendNode(node, parent) {
    if (node.nodeType === Node.TEXT_NODE) {
      parent.append(document.createTextNode(node.textContent));
      return;
    }
    if (node.nodeType !== Node.ELEMENT_NODE) {
      return;
    }

    const tag = node.tagName.toLowerCase();
    if (removeWithContent.has(tag)) {
      return;
    }
    if (tag === 'div' && node.hasAttribute('data-image-gallery')) {
      const columns = Number(node.dataset.columns);
      if (![2, 3].includes(columns)) return;
      const gallery = document.createElement('div');
      gallery.dataset.imageGallery = '';
      gallery.dataset.columns = String(columns);
      gallery.className = `image-gallery image-gallery-${columns}`;
      [...node.childNodes].forEach(child => appendNode(child, gallery));
      parent.append(gallery);
      return;
    }
    if (tag === 'h1' || tag === 'h4' || tag === 'h5' || tag === 'h6') {
      const mapped = document.createElement(tag === 'h1' ? 'h2' : 'h3');
      [...node.childNodes].forEach(child => appendNode(child, mapped));
      parent.append(mapped);
      return;
    }
    if (unwrapElements.has(tag) || !allowedElements.has(tag)) {
      [...node.childNodes].forEach(child => appendNode(child, parent));
      return;
    }
    const imageSource = tag === 'img' ? normalizeImageSource(node.getAttribute('src')) : '';
    if (tag === 'img' && !imageSource) {
      return;
    }

    const clean = document.createElement(tag === 'b' ? 'strong' : tag === 'i' ? 'em' : tag);
    if (tag === 'a') {
      const href = sanitizeUrl(node.getAttribute('href'));
      if (!href) {
        [...node.childNodes].forEach(child => appendNode(child, parent));
        return;
      }
      clean.setAttribute('href', href);
      clean.setAttribute('rel', 'noopener noreferrer nofollow');
    }
    if (tag === 'img') {
      clean.setAttribute('src', imageSource);
      clean.setAttribute('alt', (node.getAttribute('alt') || '').trim().slice(0, 500));
    }
    if (tag === 'figure') {
      clean.setAttribute('class', 'article-image-figure');
    }

    [...node.childNodes].forEach(child => appendNode(child, clean));
    parent.append(clean);
  }

  [...source.body.childNodes].forEach(node => appendNode(node, output));
  output.querySelectorAll('p,li').forEach(element => {
    if (!element.textContent.trim() && !element.querySelector('img')) {
      element.remove();
    }
  });
  return output.innerHTML;
}

function sanitizeUrl(value) {
  if (!value) return '';
  value = value.trim();
  if (value.startsWith('/')) return value;
  if (/^http:\/\//i.test(value)) value = value.replace(/^http:/i, 'https:');
  if (!/^(?:https:|mailto:)/i.test(value) && !/^\/\//.test(value)) {
    value = `https://${value}`;
  }
  try {
    const url = new URL(value, window.location.href);
    return ['http:', 'https:', 'mailto:'].includes(url.protocol) ? url.href : '';
  } catch {
    return '';
  }
}

function normalizeImageSource(value) {
  if (!value) return '';
  const prefixes = ['uploads/', uploadsUrl, ...legacyUploadsUrls];
  for (const prefix of new Set(prefixes)) {
    if (value.startsWith(prefix)) {
      const filename = value.slice(prefix.length);
      return /^[A-Za-z0-9_-]+\.(?:jpe?g|png|webp|gif|svg)$/i.test(filename)
        ? `uploads/${filename}`
        : '';
    }
  }
  return /^https?:\/\//i.test(value) ? value : '';
}

const PasteNormalizer = Extension.create({
  name: 'pasteNormalizer',
  addProseMirrorPlugins() {
    return [new Plugin({
      props: {
        transformPastedHTML: normalizeHtml,
      },
    })];
  },
});

const ImageGallery = TiptapNode.create({
  name: 'imageGallery',
  group: 'block',
  content: 'image+',
  defining: true,
  addAttributes() {
    return {
      columns: {
        default: 2,
        parseHTML: element => Number(element.dataset.columns || 2),
        renderHTML: attributes => ({ 'data-columns': attributes.columns }),
      },
    };
  },
  parseHTML() {
    return [{ tag: 'div[data-image-gallery]' }];
  },
  renderHTML({ HTMLAttributes }) {
    return ['div', {
      ...HTMLAttributes,
      'data-image-gallery': '',
      class: `image-gallery image-gallery-${HTMLAttributes['data-columns']}`,
    }, 0];
  },
});

const RestrictedImage = Image.extend({
  addAttributes() {
    return {
      ...this.parent?.(),
      class: {
        default: 'article-image',
        parseHTML: element => element.getAttribute('class') || 'article-image',
        renderHTML: attributes => ({ class: attributes.class || 'article-image' }),
      },
      showCaption: {
        default: false,
        parseHTML: element => element.tagName.toLowerCase() === 'figure',
        renderHTML: () => ({}),
      },
    };
  },
  parseHTML() {
    return [
      {
        tag: 'figure[data-image-figure]',
        getAttrs: element => {
          const image = element.querySelector('img');
          return image ? {
            src: image.getAttribute('src'),
            alt: image.getAttribute('alt') || '',
            class: image.getAttribute('class') || 'article-image',
            showCaption: true,
          } : false;
        },
      },
      { tag: 'img[src]' },
    ];
  },
  renderHTML({ node }) {
    const attributes = {
      src: node.attrs.src,
      alt: node.attrs.alt || '',
      class: node.attrs.class || 'article-image',
    };
    if (!node.attrs.showCaption) {
      return ['img', attributes];
    }
    return ['figure', { class: 'article-image-figure', 'data-image-figure': '' }, [
      'img', attributes,
    ], ['figcaption', node.attrs.alt || '']];
  },
});

const editorElement = document.querySelector('#editor');
const editor = new Editor({
  element: editorElement,
  extensions: [
    StarterKit.configure({
      heading: { levels: [2, 3] },
      horizontalRule: false,
      strike: false,
      codeBlock: false,
    }),
    RestrictedImage.configure({ allowBase64: false }),
    ImageGallery,
    Table.configure({ resizable: false }),
    TableRow,
    TableHeader,
    TableCell,
    PasteNormalizer,
  ],
  content: document.querySelector('#initial-content').innerHTML,
  editorProps: {
    attributes: {
      'aria-label': 'Story content',
      'class': 'story-editor-content',
    },
  },
});

document.querySelectorAll('[data-command]').forEach(button => {
  button.addEventListener('click', () => {
    const command = button.dataset.command;
    if (command === 'heading2') {
      editor.chain().focus().toggleHeading({ level: 2 }).run();
    } else if (command === 'heading3') {
      editor.chain().focus().toggleHeading({ level: 3 }).run();
    } else if (command === 'link') {
      const url = window.prompt('Link URL', editor.getAttributes('link').href || '');
      if (url === null) return;
      if (url === '') editor.chain().focus().unsetLink().run();
      else editor.chain().focus().setLink({ href: sanitizeUrl(url) }).run();
    } else if (command === 'image') {
      document.querySelector('#image-file').click();
    } else if (command === 'insertTable') {
      insertTable();
    } else if (command === 'toggleHtml') {
      toggleHtmlEditor();
    } else if (command === 'cleanSpacing') {
      cleanSpacing();
    } else if (command === 'normalText') {
      editor.chain().focus().clearNodes().unsetAllMarks().run();
    } else if (command === 'undoReload') {
      reloadSavedDocument();
    } else {
      editor.chain().focus()[command]().run();
    }
  });
});

editor.on('selectionUpdate', updateImageControls);
editor.on('transaction', updateImageControls);
updateImageControls();

document.querySelector('#image-alt').addEventListener('input', event => {
  if (!isImageSelected()) return;
  editor.chain().focus().updateAttributes('image', { alt: event.target.value.trim().slice(0, 500) }).run();
});
document.querySelector('#image-full-width').addEventListener('click', () => updateImageClass('article-image article-image-full'));
document.querySelector('#image-delete').addEventListener('click', () => {
  if (isImageSelected()) editor.chain().focus().deleteSelection().run();
});
document.querySelector('#image-caption').addEventListener('click', () => {
  if (!isImageSelected()) return;
  editor.chain().focus().updateAttributes('image', {
    showCaption: !editor.state.selection.node.attrs.showCaption,
  }).run();
});
document.querySelector('#gallery-2').addEventListener('click', () => groupFollowingImages(2));
document.querySelector('#gallery-3').addEventListener('click', () => groupFollowingImages(3));
document.querySelector('#html-cancel').addEventListener('click', closeHtmlEditor);
document.querySelector('#html-apply').addEventListener('click', () => {
  editor.commands.setContent(normalizeHtml(document.querySelector('#html-source').value));
  closeHtmlEditor();
  showStatus('HTML applied locally. Save to validate it on the server.');
});

document.querySelector('#insert-template').addEventListener('click', insertParagraphTemplate);

let cropper = null;
document.querySelector('#image-crop').addEventListener('click', startImageCrop);
document.querySelector('#crop-cancel').addEventListener('click', closeCropDialog);
document.querySelector('#crop-save').addEventListener('click', saveCroppedImage);

document.querySelectorAll('[data-preview-width]').forEach(button => {
  button.addEventListener('click', () => {
    const width = button.dataset.previewWidth;
    const preview = document.querySelector('#html-preview');
    preview.style.width = width === 'auto' ? '100%' : `${width}px`;
    preview.style.maxWidth = width === 'auto' ? '750px' : 'none';
    document.querySelectorAll('[data-preview-width]').forEach(candidate => {
      candidate.classList.toggle('active', candidate === button);
    });
  });
});

document.querySelector('#image-file').addEventListener('change', async event => {
  const file = event.target.files[0];
  if (!file) return;
  const alt = window.prompt('Image alternative text', '') || '';
  const form = new FormData();
  form.append('image', file);
  try {
    const response = await fetch(appUrl('api/upload-image.php'), { method: 'POST', body: form });
    const result = await response.json();
    if (!response.ok) throw new Error(result.error || 'Upload failed');
    editor.chain().focus().setImage({ src: result.url, alt }).run();
  } catch (error) {
    showStatus(error.message, true);
  } finally {
    event.target.value = '';
  }
});

document.querySelector('#editor-form').addEventListener('submit', async event => {
  event.preventDefault();
  try {
    const response = await fetch(appUrl('api/save.php'), {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        html: editor.getHTML(),
        fileName: document.querySelector('#file-name').value.trim(),
      }),
    });
    const result = await response.json();
    if (!response.ok) throw new Error(result.error || 'Save failed');
    editor.commands.setContent(result.html);
    document.querySelector('#html-preview').innerHTML = result.html;
    document.querySelector('#clean-output').textContent = result.html;
    const destination = result.savedTo ? ` Saved as ${result.savedTo}.` : ' File was not saved because File Name is empty.';
    showStatus(`Saved clean HTML (${result.savedBytes} bytes).${destination}`);
  } catch (error) {
    showStatus(error.message, true);
  }
});

document.querySelector('#fixture-select').addEventListener('change', async event => {
  if (!event.target.value) return;
  const response = await fetch(appUrl(`fixtures/${encodeURIComponent(event.target.value)}`));
  if (!response.ok) {
    showStatus('Fixture could not be loaded.', true);
    return;
  }
  editor.commands.setContent(normalizeHtml(await response.text()));
  showStatus(`Loaded ${event.target.value}`);
});

function showStatus(message, isError = false) {
  const status = document.querySelector('#status');
  status.className = `alert ${isError ? 'alert-danger' : 'alert-success'}`;
  status.textContent = message;
}

function isImageSelected() {
  return editor.state.selection instanceof NodeSelection && editor.state.selection.node.type.name === 'image';
}

function updateImageControls() {
  const controls = document.querySelector('#image-controls');
  const selected = isImageSelected();
  controls.classList.toggle('d-none', !selected);
  if (!selected) return;
  document.querySelector('#image-alt').value = editor.state.selection.node.attrs.alt || '';
}

function reloadSavedDocument() {
  const fileName = document.querySelector('#file-name').value.trim();
  const request = appUrl(fileName
    ? `pure-editor.php?file-name=${encodeURIComponent(fileName)}`
    : 'pure-editor.php');
  window.location.assign(request);
}

function insertParagraphTemplate() {
  const name = document.querySelector('#paragraph-template').value;
  if (!name) {
    showStatus('Choose a paragraph template.', true);
    return;
  }
  const templates = JSON.parse(document.querySelector('#paragraph-templates').textContent);
  const template = templates[name];
  if (!template) return;
  const { from, to, empty } = editor.state.selection;
  const selectedText = empty ? 'vlozte text' : editor.state.doc.textBetween(from, to, ' ');
  const html = normalizeHtml(template.replaceAll('{{text}}', escapeHtml(selectedText)));
  if (empty) editor.chain().focus().insertContent(html).run();
  else editor.chain().focus().insertContentAt({ from, to }, html).run();
}

function escapeHtml(value) {
  const element = document.createElement('span');
  element.textContent = value;
  return element.innerHTML;
}

async function startImageCrop() {
  if (!isImageSelected()) return;
  let source = editor.state.selection.node.attrs.src;
  if (/^https?:\/\//i.test(source)) {
    showStatus('Downloading remote image for local cropping...');
    try {
      const response = await fetch(appUrl('api/import-image.php'), {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ url: source }),
      });
      const result = await response.json();
      if (!response.ok) throw new Error(result.error || 'Remote image import failed');
      source = result.url;
      if (/^https?:\/\//i.test(source)) {
        throw new Error('The configured domain is excluded from local imports and cannot be cropped.');
      }
      editor.chain().focus().updateAttributes('image', { src: source }).run();
    } catch (error) {
      showStatus(error.message, true);
      return;
    }
  }
  const image = document.querySelector('#crop-image');
  image.src = source;
  document.querySelector('#crop-dialog').classList.remove('d-none');
  try {
    await image.decode();
    cropper = new Cropper(image, { viewMode: 1, responsive: true });
    showStatus('Image is local and ready for cropping.');
  } catch {
    closeCropDialog();
    showStatus('This image cannot be loaded for cropping. Cross-origin image hosts may block it.', true);
  }
}

function closeCropDialog() {
  cropper?.destroy();
  cropper = null;
  document.querySelector('#crop-dialog').classList.add('d-none');
}

async function saveCroppedImage() {
  if (!cropper) return;
  const alt = editor.state.selection.node.attrs.alt || '';
  try {
    const blob = await new Promise((resolve, reject) => {
      cropper.getCroppedCanvas().toBlob(
        result => result ? resolve(result) : reject(new Error('Crop could not be generated.')),
        'image/png'
      );
    });
    const form = new FormData();
    form.append('image', blob, 'cropped.png');
    const response = await fetch(appUrl('api/upload-image.php'), { method: 'POST', body: form });
    const result = await response.json();
    if (!response.ok) throw new Error(result.error || 'Cropped image upload failed');
    closeCropDialog();
    editor.chain().focus().setImage({ src: result.url, alt, class: 'article-image' }).run();
    showStatus('Cropped image inserted as a new image.');
  } catch (error) {
    showStatus(error.message, true);
  }
}

function updateImageClass(value) {
  if (isImageSelected()) {
    editor.chain().focus().updateAttributes('image', { class: value }).run();
  }
}

function groupFollowingImages(columns) {
  if (!isImageSelected()) {
    showStatus('Select an image first.', true);
    return;
  }

  const { state } = editor;
  const startIndex = state.selection.$from.index(0);
  const images = [];
  for (let index = startIndex; index < state.doc.childCount && images.length < columns; index += 1) {
    const node = state.doc.child(index);
    if (node.type.name !== 'image') break;
    images.push(node);
  }
  if (images.length !== columns) {
    showStatus(`Select a starting image followed by ${columns - 1} consecutive image(s).`, true);
    return;
  }

  const start = state.selection.from;
  const end = start + images.reduce((size, image) => size + image.nodeSize, 0);
  const gallery = state.schema.nodes.imageGallery.create(
    { columns },
    images
  );
  editor.view.dispatch(state.tr.replaceWith(start, end, gallery).scrollIntoView());
  editor.commands.focus();
}

function insertTable() {
  const rows = Number(window.prompt('Number of rows', '3'));
  const columns = Number(window.prompt('Number of columns', '3'));
  if (!Number.isInteger(rows) || !Number.isInteger(columns) || rows < 1 || columns < 1 || rows > 20 || columns > 10) {
    showStatus('Table size must be 1–20 rows and 1–10 columns.', true);
    return;
  }
  editor.chain().focus().insertTable({ rows, cols: columns, withHeaderRow: true }).run();
}

function toggleHtmlEditor() {
  const panel = document.querySelector('#html-source-panel');
  if (!panel.classList.contains('d-none')) {
    closeHtmlEditor();
    return;
  }
  document.querySelector('#html-source').value = formatHtml(editor.getHTML());
  panel.classList.remove('d-none');
  document.querySelector('#html-source').focus();
}

function formatHtml(html) {
  const source = new DOMParser().parseFromString(`<div id="format-root">${html}</div>`, 'text/html');
  const root = source.querySelector('#format-root');
  const inlineTags = new Set(['strong', 'em', 'code', 'a', 'br']);
  const voidTags = new Set(['br', 'img', 'col', 'hr', 'input']);

  function formatNode(node, depth) {
    const indent = '  '.repeat(depth);
    if (node.nodeType === Node.TEXT_NODE) {
      const text = node.textContent.trim();
      return text ? indent + text : '';
    }
    if (node.nodeType !== Node.ELEMENT_NODE) {
      return '';
    }

    const element = node.cloneNode(false);
    const tag = element.tagName.toLowerCase();
    if (voidTags.has(tag)) {
      return indent + element.outerHTML.replace(/<\/[^>]+>$/, '');
    }
    if (inlineTags.has(tag) || node.childNodes.length === 1 && node.firstChild.nodeType === Node.TEXT_NODE) {
      return indent + node.outerHTML;
    }

    const start = indent + element.outerHTML.replace(/<\/[^>]+>$/, '');
    const children = [...node.childNodes]
      .map(child => formatNode(child, depth + 1))
      .filter(Boolean)
      .join('\n');
    return `${start}\n${children}\n${indent}</${tag}>`;
  }

  return [...root.childNodes]
    .map(node => formatNode(node, 0))
    .filter(Boolean)
    .join('\n');
}

function closeHtmlEditor() {
  document.querySelector('#html-source-panel').classList.add('d-none');
}

function cleanSpacing() {
  const container = document.createElement('div');
  container.innerHTML = editor.getHTML();
  container.querySelectorAll('br + br').forEach(lineBreak => lineBreak.remove());
  container.querySelectorAll('p').forEach(paragraph => {
    const visible = paragraph.textContent.replace(/\u00a0/g, ' ').trim();
    if (!visible && !paragraph.querySelector('img')) paragraph.remove();
  });
  container.querySelectorAll('p').forEach(paragraph => {
    paragraph.innerHTML = paragraph.innerHTML.replace(/(?:&nbsp;|\s){3,}/g, ' ');
  });
  editor.commands.setContent(container.innerHTML);
  showStatus('Excess empty paragraphs, line breaks, and spaces were removed.');
}

window.storyEditor = editor;
