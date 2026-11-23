/**
 * Production build of the plugin's React entry (src/main.tsx).
 *
 * Same approach as the middag-io demo's host build: an APP entry (side effects:
 * register the blocks, then createInertiaApp), not a library. Output goes to
 * ../dist/ (gitignored), which Moodle serves as static files under
 * /local/middagboilerplate/dist/. The AMD module
 * amd/build/inertia_app.min.js, which middag-io/moodle calls on every Inertia
 * page, loads dist/app.js and dist/app.css.
 *
 * `base: "./"` keeps the lazy-chunk imports relative to app.js, so the bundle
 * works under any Moodle wwwroot (with or without a sub-path).
 *
 * Moodle pages carry RequireJS, so a global AMD `define` exists. A few bundled
 * dependencies are UMD and would call that global `define()` anonymously
 * (RequireJS then throws "Mismatched anonymous define()" and the dependency
 * never gets its export). The banner declares a module-scoped `define` in
 * every chunk, which shadows the global one for the bundled code only.
 */
import { resolve } from "node:path";
import { defineConfig } from "vite";
import react from "@vitejs/plugin-react";

export default defineConfig({
  plugins: [react()],
  define: { "process.env.NODE_ENV": JSON.stringify("production") },
  base: "./",
  build: {
    outDir: resolve(__dirname, "../dist"),
    emptyOutDir: true,
    cssCodeSplit: false,
    // One app bundle on purpose (React, Inertia and @middag-io/react).
    chunkSizeWarningLimit: 2048,
    rollupOptions: {
      input: resolve(__dirname, "src/main.tsx"),
      output: {
        banner: "var define;",
        // Fixed names: the AMD loader references them.
        entryFileNames: "app.js",
        chunkFileNames: "[name]-[hash].js",
        assetFileNames: (assetInfo) =>
          assetInfo.names?.some((name) => name.endsWith(".css")) ? "app.css" : "[name]-[hash][extname]",
      },
    },
  },
});
