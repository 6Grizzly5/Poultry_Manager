import React from "react";

/** Logo PoultryManager : une poule et son œuf, dessin plat à une couleur + touches de crête rouge, bec et œuf jaunes.
 *  Le corps prend la couleur du texte (currentColor) : il suit automatiquement le fond (crème sur sombre, brun sur clair). */
export default function Logo({ size = 30 }) {
  return (
    <svg viewBox="0 0 64 64" width={size} height={size} aria-hidden="true" focusable="false">
  <g fill="currentColor" fill-rule="evenodd">
    <path d="M12 36 C11 26 21 21.5 31 22.5 C41 23 50 28 51.5 37 C52.5 45.5 43 51.5 32 51.5 C21 51.5 12.8 45 12 36 Z
             M21.5 36.5 C25 29.5 36 28.5 43 34.5 C42 41.5 31.5 44.5 21.5 36.5 Z
             M25.8 36.2 C29 32.6 35.3 32.2 39.4 35.2 C37.8 39.2 31.6 40.4 25.8 36.2 Z"/>
    <path d="M38 27 C43 25.5 45 22 44.5 17 C44 11.5 48 8.5 51.5 9 C55.5 9.5 57.5 13.5 56.5 18 C55.7 21.5 54 24.5 52 28 L50 33 Z
             M48.3 16 a1.5 1.5 0 1 0 3 0 a1.5 1.5 0 1 0 -3 0 Z"/>
    <path d="M15 35 C9 31 6.5 23 8.5 12.5 C12.5 15.5 15 20.5 16.5 27 Z"/>
    <path d="M17.5 33 C14.5 24 17 15.5 23 9.5 C24 16 23.2 23 21.5 31 Z"/>
    <path d="M14 40 C8 39.5 3.5 35 3 28.5 C6.5 31 10 32 14.5 32.5 Z"/>
  </g>
  <path d="M30 50.5 L29 58 M25.5 58.5 L32.5 58.5 M37.5 50.5 L38 58 M34 58.5 L41.5 58.5" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round"/>
  <path d="M46.5 11.5 C44.5 7.5 47 4.5 49.5 7 C50.5 3 55 3.5 54.8 8 C58 7.5 59 12 56 13 L47.5 13.5 Z" fill="#C4472C"/>
  <path d="M56.2 15 L62.5 17.8 L56.2 20.6 Z" fill="#E0A83A"/>
  <path d="M54.2 21.5 C56.8 21 57.6 26.5 55 27.2 C52.6 27.6 52.2 22.2 54.2 21.5 Z" fill="#C4472C"/>
  <path d="M53 50 C56 50 59 54 59 58 C59 61 56.5 62.7 53 62.7 C49.5 62.7 47 61 47 58 C47 54 50 50 53 50 Z" fill="#E0A83A"/>
    </svg>
  );
}
