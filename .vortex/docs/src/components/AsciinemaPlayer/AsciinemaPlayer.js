import React, { useEffect, useRef } from 'react';

// Pinned to an exact version so the integrity hashes match the served files.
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
  fit,
  theme = 'asciinema',
  terminalLineHeight = 1.0,
  terminalFontFamily = 'Consolas, "Courier New", Courier, "Liberation Mono", monospace',
  ...props
}) => {
  const containerRef = useRef(null);

  useEffect(() => {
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

        if (!window.AsciinemaPlayer) {
          const script = document.createElement('script');
          script.src = `${PLAYER_BASE_URL}/asciinema-player.min.js`;
          script.setAttribute('integrity', PLAYER_JS_INTEGRITY);
          script.setAttribute('crossorigin', 'anonymous');
          script.onload = () => {
            if (containerRef.current && window.AsciinemaPlayer) {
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

              if (fit !== undefined) {
                options.fit = fit;
              }

              window.AsciinemaPlayer.create(src, containerRef.current, options);
            }
          };
          document.head.appendChild(script);
        } else {
          if (containerRef.current && window.AsciinemaPlayer) {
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

            if (fit !== undefined) {
              options.fit = fit;
            }

            window.AsciinemaPlayer.create(src, containerRef.current, options);
          }
        }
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
    fit,
    theme,
    terminalLineHeight,
    terminalFontFamily,
  ]);

  return <div ref={containerRef} {...props} />;
};

export default AsciinemaPlayer;
