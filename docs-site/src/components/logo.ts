/**
 * The site's logo, drawn once for every place it appears: the header and the
 * docs layout (Logo.astro) and the social cards (src/pages/og/_card.ts).
 * Replace the drawing here to rebrand them all. Keep it a single-colour
 * mark; each place fills it with its own text colour.
 */
export const logo = {
  /** The drawing's box; callers size it by height and keep the ratio. */
  width: 184,
  height: 184,
  /** A frame with one bar: the one result that goes back. */
  paths: [
    "M24 0H160A24 24 0 0 1 184 24V160A24 24 0 0 1 160 184H24A24 24 0 0 1 0 160V24A24 24 0 0 1 24 0ZM24 24V160H160V24Z",
    "M44 104H140V140H44Z",
  ],
};
