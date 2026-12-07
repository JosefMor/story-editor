import { Editor, Extension, Node as TiptapNode } from '@tiptap/core';
import StarterKit from '@tiptap/starter-kit';
import Image from '@tiptap/extension-image';
import { Table } from '@tiptap/extension-table';
import TableRow from '@tiptap/extension-table-row';
import TableHeader from '@tiptap/extension-table-header';
import TableCell from '@tiptap/extension-table-cell';
import Youtube from '@tiptap/extension-youtube';
import Audio from '@tiptap/extension-audio';
import { NodeSelection, Plugin } from '@tiptap/pm/state';
import Cropper from 'cropperjs';
import { audioConfig, youtubeConfig } from './media-config.js';
import 'cropperjs/dist/cropper.css';

const allowedElements = new Set([
  'p', 'h2', 'h3', 'ul', 'ol', 'li', 'blockquote', 'pre', 'code',
  'strong', 'b', 'em', 'i', 'br', 'hr', 'a', 'img', 'audio', 'iframe', 'table', 'thead', 'tbody',
  'tr', 'th', 'td', 'figure', 'figcaption',
]);
const unwrapElements = new Set(['span', 'div', 'section', 'article', 'font']);
const removeWithContent = new Set([
  'script', 'style', 'object', 'embed', 'svg', 'math',
  'template', 'noscript',
]);
const basePath = document.querySelector('meta[name="story-editor-base-path"]')?.content || '';
const uploadsUrl = document.querySelector('meta[name="story-editor-uploads-url"]')?.content || '/uploads/';
const legacyUploadsUrls = JSON.parse(
  document.querySelector('meta[name="story-editor-legacy-uploads-urls"]')?.content || '["/uploads/"]'
);
const appUrl = path => `${basePath}/${path.replace(/^\/+/, '')}`;
let savedFingerprint = '';
let isDirty = false;

async function readJsonResponse(response, fallbackMessage) {
  const text = await response.text();
  let result;
  try {
    result = JSON.parse(text);
  } catch {
    console.error('Expected JSON from the story editor API.', {
      url: response.url,
      status: response.status,
      contentType: response.headers.get('content-type'),
      bodyPreview: text.slice(0, 200),
    });
    throw new Error(`${fallbackMessage}. The server returned an invalid response.`);
  }
  if (!response.ok) {
    throw new Error(
      typeof result.error === 'string' && result.error
        ? result.error
        : fallbackMessage
    );
  }
  return result;
}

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
      if (![2, 3, 4].includes(columns)) return;
      const gallery = document.createElement('div');
      gallery.dataset.imageGallery = '';
      gallery.dataset.columns = String(columns);
      gallery.className = `image-gallery image-gallery-${columns}`;
      [...node.childNodes].forEach(child => appendNode(child, gallery));
      parent.append(gallery);
      return;
    }
    if (tag === 'div' && node.hasAttribute('data-youtube-video')) {
      const iframe = node.querySelector('iframe');
      if (!iframe || !isAllowedYoutubeUrl(iframe.getAttribute('src'))) return;
      const wrapper = document.createElement('div');
      wrapper.dataset.youtubeVideo = '';
      const cleanIframe = document.createElement('iframe');
      cleanIframe.src = iframe.getAttribute('src');
      cleanIframe.width = '560';
      cleanIframe.height = '315';
      cleanIframe.allowFullscreen = true;
      cleanIframe.className = 'story-youtube';
      cleanIframe.title = 'YouTube video';
      wrapper.append(cleanIframe);
      parent.append(wrapper);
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
    if (tag === 'audio') {
      const src = sanitizeMediaUrl(node.getAttribute('src'));
      if (!src) return;
      clean.setAttribute('src', src);
      clean.setAttribute('controls', '');
      clean.setAttribute('preload', 'metadata');
      clean.setAttribute('class', 'story-audio');
    }
    if (tag === 'figure') {
      clean.setAttribute('class', 'article-image-figure');
    }

    function sanitizeMediaUrl(value) {
      if (!value) return '';
      try {
        const url = new URL(value, window.location.href);
        if (!['http:', 'https:'].includes(url.protocol)) return '';
        if (!/\.(?:mp3|ogg|oga|wav|m4a|aac)(?:$|\?)/i.test(url.pathname)) return '';
        return url.href;
      } catch {
        return '';
      }
    }

    function isAllowedYoutubeUrl(value) {
      try {
        const url = new URL(value);
        return url.protocol === 'https:'
          && ['www.youtube.com', 'youtube.com', 'www.youtube-nocookie.com', 'youtube-nocookie.com'].includes(url.hostname)
          && url.pathname.startsWith('/embed/');
      } catch {
        return false;
      }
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
  if (/^data:image\/(?:jpeg|png|webp|gif|svg\+xml);base64,/i.test(value)) return value;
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
      href: {
        default: '',
        parseHTML: element => element.closest('a')?.getAttribute('href') || '',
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
    const image = node.attrs.showCaption
      ? ['figure', { class: 'article-image-figure', 'data-image-figure': '' }, [
      'img', attributes,
      ], ['figcaption', node.attrs.alt || '']]
      : ['img', attributes];
    return node.attrs.href
      ? ['a', { href: node.attrs.href, rel: 'noopener noreferrer nofollow' }, image]
      : image;
  },
});

const StoryTable = Table.extend({
  addAttributes() {
    return {
      ...this.parent?.(),
      width: {
        default: 'full',
        parseHTML: element => element.dataset.width || 'full',
        renderHTML: attributes => ({
          'data-width': attributes.width,
          class: attributes.width === 'auto' ? 'story-table story-table-auto' : 'story-table story-table-full',
        }),
      },
      borders: {
        default: true,
        parseHTML: element => element.dataset.borders !== 'false',
        renderHTML: attributes => ({
          'data-borders': attributes.borders ? 'true' : 'false',
          border: attributes.borders ? '1' : '0',
          class: attributes.borders
            ? `story-table story-table-${attributes.width === 'auto' ? 'auto' : 'full'}`
            : `story-table story-table-borderless story-table-${attributes.width === 'auto' ? 'auto' : 'full'}`,
        }),
      },
    };
  },
});

const StyledParagraph = TiptapNode.create({
  name: 'paragraph',
  group: 'block',
  content: 'inline*',
  defining: true,
  addCommands() {
    return {
      setParagraph: () => ({ commands }) => commands.setNode(this.name),
    };
  },
  addAttributes() {
    return {
      paragraphClass: {
        default: '',
        parseHTML: element => ['lead', 'note', 'quote', 'caption'].includes(element.className)
          ? element.className
          : '',
        renderHTML: attributes => attributes.paragraphClass
          ? { class: attributes.paragraphClass }
          : {},
      },
    };
  },
  parseHTML() {
    return [{ tag: 'p' }];
  },
  renderHTML({ HTMLAttributes }) {
    return ['p', HTMLAttributes, 0];
  },
});

const editorElement = document.querySelector('#editor');
const editor = new Editor({
  element: editorElement,
  extensions: [
    StarterKit.configure({
      heading: { levels: [2, 3] },
      paragraph: false,
      strike: false,
      codeBlock: false,
    }),
    RestrictedImage.configure({ allowBase64: true }),
    Youtube.configure(youtubeConfig),
    Audio.configure(audioConfig),
    StyledParagraph,
    ImageGallery,
    StoryTable.configure({ resizable: true }),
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
    try {
      if (command === 'heading2') {
        editor.chain().focus().toggleHeading({ level: 2 }).run();
      } else if (command === 'heading3') {
        editor.chain().focus().toggleHeading({ level: 3 }).run();
      } else if (command === 'link') {
        const selectedImage = isImageSelected();
        const currentUrl = selectedImage
          ? editor.state.selection.node.attrs.href || ''
          : editor.getAttributes('link').href || '';
        const url = window.prompt('Link URL', currentUrl);
        if (url === null) return;
        if (url === '') {
          if (selectedImage) {
            editor.commands.updateAttributes('image', { href: '' });
          } else {
            editor.chain().focus().unsetLink().run();
          }
        } else {
          const safeUrl = sanitizeUrl(url);
          if (!safeUrl) {
            showStatus('Enter a valid HTTP, HTTPS, relative, or mail link.', true);
            return;
          }
          if (selectedImage) {
            editor.commands.updateAttributes('image', { href: safeUrl });
          } else {
            editor.chain().focus().setLink({ href: safeUrl }).run();
          }
        }
      } else if (command === 'image') {
        document.querySelector('#image-file').click();
      } else if (command === 'youtube') {
        const url = window.prompt('YouTube video URL');
        if (url === null) return;
        if (!editor.chain().focus().setYoutubeVideo({ src: url }).run()) {
          showStatus('Enter a valid YouTube video URL.', true);
          return;
        }
      } else if (command === 'audio') {
        const url = window.prompt('Remote audio URL (mp3, ogg, wav, m4a, or aac)');
        if (url === null) return;
        if (!editor.chain().focus().setAudio({ src: url }).run()) {
          showStatus('Enter a valid remote audio URL.', true);
          return;
        }
      } else if (command === 'insertTable') {
        insertTable();
        return;
      } else if (command === 'toggleHtml') {
        toggleHtmlEditor();
      } else if (command === 'cleanSpacing') {
        cleanSpacing();
        return;
      } else if (command === 'normalText') {
        editor.chain().focus().setParagraph().updateAttributes('paragraph', {
          paragraphClass: '',
        }).unsetAllMarks().run();
      } else if (command === 'undoReload') {
        reloadSavedDocument();
        return;
      } else {
        const didRun = editor.chain().focus()[command]().run();
        if (!didRun) {
          showStatus('This command cannot be applied at the current selection.', true);
          return;
        }
      }
      showStatus(`${button.textContent.trim()} applied.`);
    } catch (error) {
      console.error(`Editor command "${command}" failed.`, error);
      showStatus('The editor could not complete this action.', true);
    }
  });
});

editor.on('selectionUpdate', () => {
  updateImageControls();
  updateTableControls();
  updateToolbarState();
});
editor.on('transaction', () => {
  updateImageControls();
  updateTableControls();
  updateHistoryControls();
  updateToolbarState();
});
updateImageControls();
updateTableControls();
updateHistoryControls();
updateToolbarState();
editor.on('update', () => {
  markUnsaved();
  updatePreview(editor.getHTML());
});
document.querySelector('#file-name').addEventListener('input', markUnsaved);
document.querySelector('#history-undo').addEventListener('click', () => {
  const applied = editor.chain().focus().undo().run();
  showStatus(applied ? 'Last edit undone.' : 'Nothing to undo.', !applied);
});
document.querySelectorAll('[data-table-command]').forEach(button => {
  button.addEventListener('click', () => runTableCommand(button.dataset.tableCommand));
});
document.querySelectorAll('[data-cell-align]').forEach(button => {
  button.addEventListener('click', () => setCellAlignment(button.dataset.cellAlign));
});
document.querySelector('#table-borders').addEventListener('change', event => {
  updateTableAttributes({ borders: event.target.checked });
});
document.querySelector('#table-width').addEventListener('change', event => {
  updateTableAttributes({ width: event.target.value });
});

document.querySelector('#image-alt').addEventListener('input', event => {
  if (!isImageSelected()) return;
  editor.commands.updateAttributes('image', {
    alt: event.target.value.slice(0, 500),
  });
});
document.querySelector('#image-full-width').addEventListener('click', () => {
  if (updateImageClass('article-image article-image-full')) showStatus('Image width updated.');
});
document.querySelector('#image-delete').addEventListener('click', () => {
  if (isImageSelected()) {
    editor.chain().focus().deleteSelection().run();
    showStatus('Selected image deleted.');
  }
});
document.querySelector('#image-caption').addEventListener('click', () => {
  if (!isImageSelected()) return;
  editor.chain().focus().updateAttributes('image', {
    showCaption: !editor.state.selection.node.attrs.showCaption,
  }).run();
  showStatus('Image caption updated.');
});
document.querySelector('#gallery-2').addEventListener('click', () => groupFollowingImages(2));
document.querySelector('#gallery-3').addEventListener('click', () => groupFollowingImages(3));
document.querySelector('#gallery-4').addEventListener('click', () => groupFollowingImages(4));
document.querySelector('#toggle-invisibles').addEventListener('click', event => {
  const visible = editorElement.querySelector('.ProseMirror')?.parentElement?.classList.toggle('show-invisibles');
  event.currentTarget.classList.toggle('active', visible);
  event.currentTarget.setAttribute('aria-pressed', visible ? 'true' : 'false');
  showStatus(visible ? 'Invisible-character markers shown.' : 'Invisible-character markers hidden.');
});
document.querySelector('#paragraph-style').addEventListener('change', event => {
  const value = event.target.value;
  const attributes = { paragraphClass: value };
  const applied = editor.isActive('paragraph')
    ? editor.chain().focus().updateAttributes('paragraph', attributes).run()
    : editor.chain().focus().setParagraph().updateAttributes('paragraph', attributes).run();
  if (!applied) {
    showStatus('The paragraph style could not be changed.', true);
    return;
  }
  showStatus(value ? `Paragraph style set to ${event.target.selectedOptions[0].text}.` : 'Paragraph style removed.');
});
document.querySelector('#html-cancel').addEventListener('click', () => {
  closeHtmlEditor();
  showStatus('HTML changes cancelled.');
});
document.querySelector('#html-apply').addEventListener('click', () => {
  editor.commands.setContent(normalizeHtml(document.querySelector('#html-source').value));
  cleanSpacing(false);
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
    showStatus(`Preview width set to ${width === 'auto' ? 'fit' : `${width} pixels`}.`);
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
    const result = await readJsonResponse(response, 'Upload failed');
    editor.chain().focus().setImage({ src: result.url, alt }).run();
    cleanSpacing(false);
    showStatus('Image uploaded and inserted.');
  } catch (error) {
    showStatus(error.message, true);
  } finally {
    event.target.value = '';
  }
});

document.querySelector('#editor-form').addEventListener('submit', async event => {
  event.preventDefault();
  await saveStory();
});

async function saveStory() {
  try {
    const response = await fetch(appUrl('api/save.php'), {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        html: editor.getHTML(),
        fileName: document.querySelector('#file-name').value.trim(),
      }),
    });
    const result = await readJsonResponse(response, 'Save failed');
    editor.commands.setContent(result.html);
    updatePreview(result.html);
    displayApprovedHtml(result.html);
    markSaved();
    const destination = result.savedTo ? ` Saved as ${result.savedTo}.` : ' File was not saved because File Name is empty.';
    showStatus(`Saved clean HTML (${result.savedBytes} bytes).${destination}`);
  } catch (error) {
    showStatus(error.message, true);
    return false;
  }
  return true;
}

document.querySelector('#fixture-select').addEventListener('change', async event => {
  if (!event.target.value) return;
  try {
    const response = await fetch(appUrl(`fixtures/${encodeURIComponent(event.target.value)}`));
    if (!response.ok) throw new Error('Fixture could not be loaded.');
    editor.commands.setContent(normalizeHtml(await response.text()));
    cleanSpacing(false);
    showStatus(`Loaded ${event.target.value}.`);
  } catch (error) {
    showStatus(error.message, true);
  }
});

document.querySelector('#html-file').addEventListener('change', async event => {
  const file = event.target.files[0];
  if (!file) return;
  try {
    if (file.size > 10_000_000) throw new Error('HTML file exceeds 10 MB.');
    editor.commands.setContent(normalizeHtml(await file.text()));
    cleanSpacing(false);
    showStatus(`Imported ${file.name}. Save to upload embedded images.`);
  } catch (error) {
    showStatus(error.message, true);
  } finally {
    event.target.value = '';
  }
});

document.querySelector('#google-doc-import').addEventListener('click', async () => {
  const url = document.querySelector('#google-doc-url').value.trim();
  if (!url) {
    showStatus('Enter a Google Docs URL.', true);
    return;
  }
  try {
    const response = await fetch(appUrl('api/import-html.php'), {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ url }),
    });
    const result = await readJsonResponse(response, 'Google Docs import failed');
    editor.commands.setContent(normalizeHtml(result.html));
    cleanSpacing(false);
    showStatus('Google Docs HTML imported. Save to upload embedded or remote images.');
  } catch (error) {
    showStatus(error.message, true);
  }
});

function showStatus(message, isError = false) {
  const status = document.querySelector('#status');
  status.className = `alert ${isError ? 'alert-danger' : 'alert-success'}`;
  status.textContent = message;
}

function documentFingerprint() {
  return JSON.stringify({
    html: editor.getHTML(),
    fileName: document.querySelector('#file-name').value.trim(),
  });
}

function markSaved() {
  savedFingerprint = documentFingerprint();
  isDirty = false;
}

function markUnsaved() {
  isDirty = documentFingerprint() !== savedFingerprint;
}

window.addEventListener('beforeunload', event => {
  if (!isDirty) return;
  event.preventDefault();
  event.returnValue = '';
});

let pendingNavigation = '';
document.addEventListener('click', event => {
  const link = event.target.closest('a[href]');
  if (!isDirty || !link || link.target === '_blank' || event.defaultPrevented) return;
  event.preventDefault();
  pendingNavigation = link.href;
  document.querySelector('#leave-dialog').classList.remove('d-none');
});
document.querySelector('#leave-cancel').addEventListener('click', () => {
  pendingNavigation = '';
  document.querySelector('#leave-dialog').classList.add('d-none');
});
document.querySelector('#leave-discard').addEventListener('click', () => {
  isDirty = false;
  window.location.assign(pendingNavigation);
});
document.querySelector('#leave-save').addEventListener('click', async event => {
  event.currentTarget.disabled = true;
  const saved = await saveStory();
  event.currentTarget.disabled = false;
  if (saved && pendingNavigation) window.location.assign(pendingNavigation);
});

function updatePreview(html) {
  const preview = document.querySelector('#html-preview');
  preview.innerHTML = html;
  const firstParagraph = preview.querySelector('p');
  if (firstParagraph) {
    const divider = document.createElement('hr');
    divider.className = 'preview-divider';
    firstParagraph.after(divider);
  }
  const text = preview.textContent.replace(/\s+/g, ' ').trim();
  const words = text === '' ? 0 : text.split(' ').length;
  const images = preview.querySelectorAll('img').length;
  document.querySelector('#preview-counts').textContent =
    `${text.length} characters · ${words} words · ${images} images`;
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

function updateHistoryControls() {
  document.querySelector('#history-undo').disabled = !editor.can().undo();
}

function updateToolbarState() {
  const activeCommands = {
    heading2: editor.isActive('heading', { level: 2 }),
    heading3: editor.isActive('heading', { level: 3 }),
    toggleBold: editor.isActive('bold'),
    toggleItalic: editor.isActive('italic'),
    toggleBulletList: editor.isActive('bulletList'),
    toggleOrderedList: editor.isActive('orderedList'),
    toggleBlockquote: editor.isActive('blockquote'),
    link: editor.isActive('link') || isImageSelected() && Boolean(editor.state.selection.node.attrs.href),
    normalText: editor.isActive('paragraph', { paragraphClass: '' }),
  };
  document.querySelectorAll('[data-command]').forEach(button => {
    const active = activeCommands[button.dataset.command] === true;
    button.classList.toggle('active', active);
    button.setAttribute('aria-pressed', active ? 'true' : 'false');
  });
  const paragraph = editor.getAttributes('paragraph').paragraphClass || '';
  document.querySelector('#paragraph-style').value = paragraph;
}

function isInTable() {
  return findNodeType(editor.state.selection.$from, 'tableCell') !== null
    || findNodeType(editor.state.selection.$from, 'tableHeader') !== null;
}

function findNodeType(position, type) {
  for (let depth = position.depth; depth > 0; depth -= 1) {
    if (position.node(depth).type.name === type) return position.node(depth);
  }
  return null;
}

function updateTableControls() {
  document.querySelector('#table-controls').classList.toggle('d-none', !isInTable());
  if (!isInTable()) return;
  const table = findNodeType(editor.state.selection.$from, 'table');
  if (!table) return;
  document.querySelector('#table-borders').checked = table.attrs.borders !== false;
  document.querySelector('#table-width').value = table.attrs.width || 'full';
}

function updateTableAttributes(attributes) {
  if (!isInTable()) return;
  const applied = editor.commands.updateAttributes('table', attributes);
  showStatus(applied ? 'Table appearance updated.' : 'Place the cursor in a table first.', !applied);
}

function setCellAlignment(alignment) {
  const command = editor.chain().focus().setCellAttribute('align', alignment).run();
  showStatus(command ? `Cell alignment set to ${alignment}.` : 'Cell alignment could not be changed.', !command);
}

function runTableCommand(command) {
  if (!isInTable()) {
    showStatus('Place the cursor in a table first.', true);
    return;
  }
  const applied = editor.chain().focus()[command]().run();
  showStatus(applied ? 'Table updated.' : 'That table operation is not available here.', !applied);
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
  if (!template) {
    showStatus('The selected paragraph template could not be loaded.', true);
    return;
  }
  const { from, to, empty } = editor.state.selection;
  const selectedText = empty ? 'vlozte text' : editor.state.doc.textBetween(from, to, ' ');
  const html = normalizeHtml(template.replaceAll('{{text}}', escapeHtml(selectedText)));
  if (empty) editor.chain().focus().insertContent(html).run();
  else editor.chain().focus().insertContentAt({ from, to }, html).run();
  cleanSpacing(false);
  showStatus(`Inserted the ${name} paragraph template.`);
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
      const result = await readJsonResponse(response, 'Remote image import failed');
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
    const result = await readJsonResponse(response, 'Cropped image upload failed');
    closeCropDialog();
    editor.chain().focus().setImage({ src: result.url, alt, class: 'article-image' }).run();
    cleanSpacing(false);
    showStatus('Cropped image inserted as a new image.');
  } catch (error) {
    showStatus(error.message, true);
  }
}

function updateImageClass(value) {
  if (!isImageSelected()) return false;
  return editor.chain().focus().updateAttributes('image', { class: value }).run();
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
  showStatus(`Created a ${columns}-image gallery.`);
}

function insertTable() {
  const rows = Number(window.prompt('Number of rows', '3'));
  const columns = Number(window.prompt('Number of columns', '3'));
  if (!Number.isInteger(rows) || !Number.isInteger(columns) || rows < 1 || columns < 1 || rows > 20 || columns > 10) {
    showStatus('Table size must be 1–20 rows and 1–10 columns.', true);
    return;
  }
  editor.chain().focus().insertTable({ rows, cols: columns, withHeaderRow: true }).run();
  cleanSpacing(false);
  showStatus(`Inserted a ${rows} by ${columns} table.`);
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
    if (inlineTags.has(tag)) {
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

function displayApprovedHtml(html) {
  document.querySelector('#clean-output').textContent = formatHtml(html);
}

displayApprovedHtml(document.querySelector('#clean-output').textContent);
updatePreview(editor.getHTML());
markSaved();

const findDialog = document.querySelector('#find-replace-dialog');
document.querySelector('#find-replace-open').addEventListener('click', () => {
  findDialog.classList.remove('d-none');
  document.querySelector('#find-text').focus();
});
document.querySelector('#find-replace-cancel').addEventListener('click', closeFindReplace);
document.querySelector('#find-next').addEventListener('click', findNext);
document.querySelector('#replace-current').addEventListener('click', replaceCurrent);
document.querySelector('#replace-all').addEventListener('click', replaceAll);

function closeFindReplace() {
  findDialog.classList.add('d-none');
}

function findOptions() {
  return {
    query: document.querySelector('#find-text').value,
    caseSensitive: document.querySelector('#find-case-sensitive').checked,
  };
}

function findNext(from = editor.state.selection.to) {
  const { query, caseSensitive } = findOptions();
  if (!query) return false;
  const text = editor.state.doc.textContent;
  const haystack = caseSensitive ? text : text.toLocaleLowerCase();
  const needle = caseSensitive ? query : query.toLocaleLowerCase();
  let index = haystack.indexOf(needle, from);
  if (index < 0 && from > 0) index = haystack.indexOf(needle);
  if (index < 0) {
    showStatus('No matching text found.', true);
    return false;
  }
  // Map document text offset to a text selection over matching document positions.
  let offset = 0;
  let start = 1;
  let end = text.length + 1;
  editor.state.doc.descendants((node, position) => {
    if (!node.isText) return;
    const nextOffset = offset + node.text.length;
    if (index >= offset && index < nextOffset) start = position + index - offset;
    const matchEnd = index + query.length;
    if (matchEnd > offset && matchEnd <= nextOffset) end = position + matchEnd - offset;
    offset = nextOffset;
  });
  editor.view.dispatch(editor.state.tr.setSelection(
    editor.state.selection.constructor.create(editor.state.doc, start, end)
  ).scrollIntoView());
  return true;
}

function replaceCurrent() {
  const selection = editor.state.selection;
  const query = document.querySelector('#find-text').value;
  if (selection.empty || !query) return;
  editor.chain().focus().insertContentAt(
    { from: selection.from, to: selection.to },
    document.querySelector('#replace-text').value
  ).run();
  findNext(selection.from + document.querySelector('#replace-text').value.length);
}

function replaceAll() {
  const { query, caseSensitive } = findOptions();
  if (!query) return;
  const flags = caseSensitive ? 'g' : 'gi';
  const escaped = query.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
  const expression = new RegExp(escaped, flags);
  const replacements = [];
  editor.state.doc.descendants((node, position) => {
    if (!node.isText) return;
    expression.lastIndex = 0;
    for (const match of node.text.matchAll(expression)) {
      replacements.push({
        from: position + match.index,
        to: position + match.index + match[0].length,
      });
    }
  });
  if (!replacements.length) {
    showStatus('No matching text found.', true);
    return;
  }
  const transaction = editor.state.tr;
  replacements.reverse().forEach(({ from, to }) => {
    transaction.insertText(document.querySelector('#replace-text').value, from, to);
  });
  editor.view.dispatch(transaction);
  showStatus(`${replacements.length} replacement(s) made.`);
}

function cleanSpacing(announce = true) {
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
  if (announce) showStatus('Excess empty paragraphs, line breaks, and spaces were removed.');
}

window.storyEditor = editor;
