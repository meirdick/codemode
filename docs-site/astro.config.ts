import { defineConfig } from "astro/config";
import tailwindcss from "@tailwindcss/vite";
import nimbus, {
  defineConfig as defineNimbusConfig,
} from "@cloudflare/nimbus-docs";
import { tableScroll } from "@cloudflare/nimbus-docs/markdown";

// The origin of the home site, with no trailing slash. The docs are served at
// /docs on it (see `base` below). CODEMODE_SITE_ORIGIN replaces it for a
// deploy to another address.
const origin = process.env.CODEMODE_SITE_ORIGIN ?? "https://codemode-laravel.meirdick.com";

const nimbusConfig = defineNimbusConfig({
  site: origin,
  title: "Code mode for Laravel",
  description:
    "Code mode for laravel/mcp servers and laravel/ai agents: the model writes one JavaScript program that calls your tools, and a runner executes it.",
  locale: "en",
  // The repository is not public yet, so the header has no GitHub link.
  github: process.env.CODEMODE_REPO_URL ?? null,
  socialImageAlt: "Code mode for Laravel documentation",
  // The home site owns the origin root, so these docs publish no
  // /.well-known discovery files of their own.
  agents: { discovery: false },
  // The home page leads the sidebar; every other page joins it automatically.
  sidebar: {
    items: ["index", { autogenerate: { collection: "docs" } }],
  },
});

export default defineConfig({
  // The docs are served at /docs on the home site.
  base: "/docs",
  // nimbus:adapter
  output: "static",
  // Tailwind v4 via its Vite plugin (the integration Astro recommends for
  // Tailwind v4 — replaces the PostCSS plugin, which doesn't build under
  // Astro 7's Vite 8 bundler).
  vite: {
    plugins: [tailwindcss()],
  },
  // Hover-prefetch link targets so full-page navigations feel instant without
  // a client-side router.
  prefetch: {
    prefetchAll: true,
    defaultStrategy: "hover",
  },
  integrations: [
    nimbus(nimbusConfig, {
      // Authoring rules are opt-in by design — your repo, your taste. The
      // two below are the load-bearing pair: frontmatter has to validate
      // against the content schema for the page to render properly, and
      // broken internal links are 404s for your readers. Add the others
      // (heading hierarchy, code-block language, style, etc.) when you're
      // ready to enforce them — see `nimbus-docs lint --help`.
      rules: {
        "nimbus/frontmatter-shape": "error",
        "nimbus/internal-link": "error",
      },
      markdown: {
        // Wrap wide tables so they scroll instead of overflowing the page
        // (styled by `.nb-table-scroll` in src/styles/prose.css).
        hastPlugins: [tableScroll()],
        // `## Install {#install}` gives a heading a fixed id. A heading that
        // ends in other `{…}` text, such as `{account_id}` in a .md file, is
        // read as attributes too; remove this to keep it as text.
        features: { headingAttributes: true },
      },
    }),
  ],
});
