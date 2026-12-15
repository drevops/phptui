import React, { useEffect, useRef } from 'react';

// The browser refuses a file whose hash differs from its integrity value, so
// update the version and both hashes together.
const PLAYER_BASE_URL =
  'https://cdn.jsdelivr.net/npm/asciinema-player@3.19.0/dist/bundle';
const PLAYER_CSS_INTEGRITY =
  'sha384-Yn8PvH1/b3JcY3/foiDV8Uh+1CrHj//nlQEvCkWelMiyeP864lRMxx4ywG2RYNqj';
const PLAYER_JS_INTEGRITY =
  'sha384-qTBQdeRrowWuLIkBCroZZq9W/+FD0pN2NB9VTcRb+4N3PacAr77DxMj5acMuPtmQ';

const AsciinemaPlayer = ({
  src,
  poster,
  startAt,
  autoPlay = false,
  loop = false,
  preload = true,
  controls = true,
  theme = 'asciinema',
  terminalLineHeight = 1.0,
  terminalFontFamily = 'Consolas, "Courier New", Courier, "Liberation Mono", monospace',
  ...props
}) => {
  const containerRef = useRef(null);

  useEffect(() => {
    const createPlayer = () => {
      if (!containerRef.current || !window.AsciinemaPlayer) {
        return;
      }

      const options = {
        autoPlay,
        loop,
        preload,
        controls,
        theme,
        terminalLineHeight,
        terminalFontFamily,
      };

      if (poster) {
        options.poster = poster;
      }

      if (startAt !== undefined) {
        options.startAt = startAt;
      }

      window.AsciinemaPlayer.create(src, containerRef.current, options);
    };

    const loadAsciinemaPlayer = async () => {
      if (typeof window === 'undefined') {
        return;
      }

      try {
        if (!document.querySelector('link[href*="asciinema-player.css"]')) {
          const link = document.createElement('link');
          link.rel = 'stylesheet';
          link.href = `${PLAYER_BASE_URL}/asciinema-player.css`;
          link.setAttribute('integrity', PLAYER_CSS_INTEGRITY);
          link.setAttribute('crossorigin', 'anonymous');
          document.head.appendChild(link);
        }

        if (window.AsciinemaPlayer) {
          createPlayer();
          return;
        }

        const script = document.createElement('script');
        script.src = `${PLAYER_BASE_URL}/asciinema-player.min.js`;
        script.setAttribute('integrity', PLAYER_JS_INTEGRITY);
        script.setAttribute('crossorigin', 'anonymous');
        script.onload = createPlayer;
        document.head.appendChild(script);
      } catch (error) {
        console.error('Failed to load Asciinema player:', error);
      }
    };

    loadAsciinemaPlayer();
  }, [
    src,
    poster,
    startAt,
    autoPlay,
    loop,
    preload,
    controls,
    theme,
    terminalLineHeight,
    terminalFontFamily,
  ]);

  return <div ref={containerRef} {...props} />;
};

export default AsciinemaPlayer;
