import { fileURLToPath, URL } from "node:url";
import { defineConfig } from "vite";
import react from "@vitejs/plugin-react";
import tailwindcss from "@tailwindcss/vite";

// https://vite.dev/config/
export default defineConfig({
  plugins: [react(), tailwindcss()],
  resolve: {
    dedupe: ["react", "react-dom", "react-router-dom", "lucide-react"],
    alias: {
      "@": fileURLToPath(new URL("./src", import.meta.url)),
      // Eventful Core's calendar screens (shared by Free and Pro).
      "@core": fileURLToPath(new URL("../core/admin-src", import.meta.url)),
    },
  },
  // core/admin-src sits outside this folder: its bare imports resolve from
  // here, so both apps use one copy of React and the router.
  server: {
    host: "0.0.0.0",
    port: 3000,
    strictPort: true,
    cors: true,
  },
  build: {
    outDir: "./../src/Admin/assets/app",
    // Emit a real CSS file instead of inlining it into the JS. With the IIFE
    // output below, Vite would otherwise inject all styles via JS at runtime;
    // because the bundle loads in the page footer, that injection repaints the
    // whole admin (including the WP menu) and causes a visible flicker. A
    // separate file is enqueued in <head>, so styles apply before first paint.
    cssCodeSplit: false,
    rollupOptions: {
      output: {
        format: "iife", // ✅ always IIFE instead of ESM
        entryFileNames: "eventful-admin-app.js", // output file name
        assetFileNames: "eventful-admin-app.[ext]", // stable CSS file name
      },
    },
  },
});