import Editor, { loader } from "@monaco-editor/react";

import { cn } from "@/lib/utils";

/**
 * Monaco-based code editor for Custom CSS / JavaScript fields.
 *
 * @monaco-editor/react lazy-loads the Monaco core at runtime, so the admin
 * bundle stays small and the editor only initialises when a code field renders.
 * The value/onChange contract matches a plain <textarea>, so saving / preview
 * keep working unchanged.
 */
// Pin the Monaco version the editor loads: @monaco-editor/react's default (0.55.1) bundles DOMPurify 3.2.7, which has
// known bypasses (GitHub Dependabot). 0.58.0 ships DOMPurify 3.4.17. Admin only; same CDN as before.
loader.config({ paths: { vs: "https://cdn.jsdelivr.net/npm/monaco-editor@0.58.0/min/vs" } });

export default function CodeEditor({ language = "css", value = "", onChange, label, height = 260, className }) {
  return (
    <div className={cn("overflow-hidden rounded-md border border-border bg-[#1e1e1e]", className)}>
      <div className="flex items-center gap-2 border-b border-border px-3 py-1.5 text-xs text-gray-400">
        <span className="font-mono uppercase tracking-wide">{label || language}</span>
      </div>
      <Editor
        height={height}
        language={language}
        theme="vs-dark"
        value={value}
        onChange={(v) => onChange(v ?? "")}
        loading={null}
        options={{
          minimap: { enabled: false },
          fontSize: 13,
          lineNumbers: "on",
          scrollBeyondLastLine: false,
          automaticLayout: true,
          wordWrap: "on",
          tabSize: 2,
          renderLineHighlight: "line",
          smoothScrolling: true,
          padding: { top: 10, bottom: 10 },
          fixedOverflowWidgets: true,
          scrollbar: { alwaysConsumeMouseWheel: false },
        }}
      />
    </div>
  );
}
