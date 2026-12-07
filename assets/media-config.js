export const youtubeConfig = {
  addPasteHandler: true,
  allowFullscreen: true,
  autoplay: false,
  controls: true,
  disableKBcontrols: false,
  enableIFrameApi: false,
  height: 315,
  inline: false,
  modestBranding: true,
  nocookie: true,
  rel: 0,
  width: 560,
  HTMLAttributes: {
    class: 'story-youtube',
    loading: 'lazy',
    referrerpolicy: 'strict-origin-when-cross-origin',
    title: 'YouTube video',
  },
};

export const audioConfig = {
  addPasteHandler: true,
  allowBase64: false,
  autoplay: false,
  controls: true,
  disableRemotePlayback: false,
  inline: false,
  loop: false,
  muted: false,
  preload: 'metadata',
  HTMLAttributes: {
    class: 'story-audio',
  },
};
