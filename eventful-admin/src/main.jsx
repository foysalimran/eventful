import { StrictMode } from "react";
import { createRoot } from "react-dom/client";
import "./index.css";
import App from "./App.jsx";

// The element Admin::render_react_app() prints. Every Eventful admin screen
// renders that same element, so the app mounts once per page load and the
// router decides what appears inside it.
const root = document.getElementById("eventful_admin_app");

if (root) {
  createRoot(root).render(
    <StrictMode>
      <App />
    </StrictMode>,
  );
}
