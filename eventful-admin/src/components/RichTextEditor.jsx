import { useEffect, useRef, useState } from "react";
import {
  Bold,
  Italic,
  Underline,
  List,
  ListOrdered,
  Quote,
  Link as LinkIcon,
  Eraser,
  ImagePlus,
} from "lucide-react";

import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Textarea } from "@/components/ui/textarea";
import { Popover, PopoverContent, PopoverTrigger } from "@/components/ui/popover";
import { Separator } from "@/components/ui/separator";
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";
import { cn } from "@/lib/utils";
import { __ } from "@/lib/i18n";
import { ChevronDown } from "lucide-react";

/**
 * Lightweight HTML rich-text editor styled with shadcn primitives.
 *
 * Drop-in replacement for the framework `wp_editor` field: the value is an
 * HTML string (same shape the WP editor produced), so it round-trips through
 * the existing REST/meta layer unchanged. Offers a Visual (WYSIWYG) and a Code
 * (raw HTML) mode, like the classic editor's Visual/Code tabs.
 *
 * `id` goes on the Code mode textarea (a <label for> target); `label` names the
 * Visual mode's editable area for screen readers (a div can't be labelled by
 * <label for>). Both optional.
 */
export default function RichTextEditor({ value = "", onChange, className, placeholders = [], id, label }) {
  const [mode, setMode] = useState("visual");
  const [shortcodeOpen, setShortcodeOpen] = useState(false);
  const [shortcodeQuery, setShortcodeQuery] = useState("");
  const [block, setBlock] = useState("p");
  const editorRef = useRef(null);
  const codeRef = useRef(null);
  const savedRange = useRef(null);

  // Remember the caret/selection inside the editor so media can be inserted at
  // the right spot after the media modal steals focus.
  const saveSelection = () => {
    const sel = window.getSelection();
    if (sel && sel.rangeCount > 0 && editorRef.current?.contains(sel.anchorNode)) {
      savedRange.current = sel.getRangeAt(0);
    }
  };
  const restoreSelection = () => {
    const sel = window.getSelection();
    if (savedRange.current && sel) {
      sel.removeAllRanges();
      sel.addRange(savedRange.current);
    }
  };

  // Sync external value into the editable surface without disturbing the caret:
  // skip when the DOM already matches (e.g. right after our own onInput).
  useEffect(() => {
    const el = editorRef.current;
    if (mode === "visual" && el && el.innerHTML !== (value ?? "")) {
      el.innerHTML = value ?? "";
    }
  }, [value, mode]);

  const emit = () => {
    if (editorRef.current) onChange(editorRef.current.innerHTML);
  };

  const exec = (command, arg) => {
    editorRef.current?.focus();
    document.execCommand(command, false, arg);
    emit();
  };

  const applyBlock = (tag) => {
    setBlock(tag);
    exec("formatBlock", tag === "p" ? "<p>" : `<${tag}>`);
  };

  const insertLink = () => {
    const url = window.prompt(__("Enter URL", "eventful"));
    if (url) exec("createLink", url);
  };

  // Open the WordPress media library and insert the chosen image into the content.
  const insertMedia = () => {
    const wp = window.wp;
    if (!wp || !wp.media) {
      alert(__("WordPress media library is unavailable on this screen.", "eventful"));
      return;
    }
    const frame = wp.media({ title: __("Insert media", "eventful"), multiple: false });
    frame.on("select", () => {
      const a = frame.state().get("selection").first().toJSON();
      const url = a.url;
      const alt = (a.alt || a.title || "").replace(/"/g, "&quot;");
      const img = `<img src="${url}" alt="${alt}" style="max-width:100%;height:auto;" />`;
      if (mode === "visual" && editorRef.current) {
        editorRef.current.focus();
        restoreSelection();
        document.execCommand("insertHTML", false, img);
        emit();
      } else {
        // Code mode: append the raw markup to the HTML source.
        onChange(`${value ?? ""}${img}`);
      }
    });
    frame.open();
  };

  /**
   * Drop a token in at the caret.
   *
   * Visual mode inserts text rather than HTML so the braces stay literal; code
   * mode splices into the textarea at its selection. With no caret to use —
   * the field was never focused — the token is appended, which is the only
   * sensible place left.
   */
  const insertToken = (token) => {
    if (!token) return;

    if (mode === "visual") {
      const el = editorRef.current;
      if (!el) return;
      el.focus();
      restoreSelection();
      document.execCommand("insertText", false, token);
      emit();
      saveSelection();
      return;
    }

    const el = codeRef.current;
    const text = value ?? "";

    if (!el || typeof el.selectionStart !== "number") {
      onChange(text + token);
      return;
    }

    const { selectionStart: start, selectionEnd: end } = el;
    onChange(text.slice(0, start) + token + text.slice(end));

    // Restore the caret after the inserted token once React has re-rendered.
    requestAnimationFrame(() => {
      el.focus();
      const at = start + token.length;
      el.setSelectionRange(at, at);
    });
  };

  // Matches on the token and on its description, so "price" finds {{price}} and
  // "currency" finds the variants that carry the symbol.
  const q = shortcodeQuery.trim().toLowerCase();
  const visibleShortcodes = q
    ? placeholders.filter(
        (p) =>
          p.token.toLowerCase().includes(q) ||
          String(p.label || "").toLowerCase().includes(q),
      )
    : placeholders;

  const ToolbarButton = ({ icon: Icon, title, onClick }) => (
    <Button
      type="button"
      variant="ghost"
      size="icon"
      title={title}
      className="size-8"
      // Keep the editor selection alive while clicking the toolbar.
      onMouseDown={(e) => e.preventDefault()}
      onClick={onClick}
    >
      <Icon className="size-4" />
    </Button>
  );

  return (
    <div className={cn("max-w-full overflow-hidden rounded-md border bg-card", className)}>
      <div className="flex flex-wrap items-center gap-1 border-b bg-muted/30 px-2 py-1.5">
        <Button
          type="button"
          variant="outline"
          size="sm"
          className="h-8 bg-background"
          onMouseDown={(e) => {
            e.preventDefault();
            saveSelection();
          }}
          onClick={insertMedia}
        >
          <ImagePlus className="size-4" />
          {__("Add Media", "eventful")}
        </Button>

        <Separator orientation="vertical" className="mx-1 !h-5" />

        <Select value={block} onValueChange={applyBlock}>
          <SelectTrigger size="sm" className="h-8 w-[128px] min-w-0 bg-background">
            <SelectValue />
          </SelectTrigger>
          <SelectContent>
            <SelectItem value="p">{__("Paragraph", "eventful")}</SelectItem>
            <SelectItem value="h2">{__("Heading 2", "eventful")}</SelectItem>
            <SelectItem value="h3">{__("Heading 3", "eventful")}</SelectItem>
            <SelectItem value="h4">{__("Heading 4", "eventful")}</SelectItem>
          </SelectContent>
        </Select>

        <Separator orientation="vertical" className="mx-1 !h-5" />

        <ToolbarButton icon={Bold} title={__("Bold", "eventful")} onClick={() => exec("bold")} />
        <ToolbarButton icon={Italic} title={__("Italic", "eventful")} onClick={() => exec("italic")} />
        <ToolbarButton icon={Underline} title={__("Underline", "eventful")} onClick={() => exec("underline")} />

        <Separator orientation="vertical" className="mx-1 !h-5" />

        <ToolbarButton icon={List} title={__("Bullet list", "eventful")} onClick={() => exec("insertUnorderedList")} />
        <ToolbarButton icon={ListOrdered} title={__("Numbered list", "eventful")} onClick={() => exec("insertOrderedList")} />
        <ToolbarButton icon={Quote} title={__("Quote", "eventful")} onClick={() => applyBlock("blockquote")} />
        <ToolbarButton icon={LinkIcon} title={__("Insert link", "eventful")} onClick={insertLink} />
        <ToolbarButton icon={Eraser} title={__("Clear formatting", "eventful")} onClick={() => exec("removeFormat")} />

        {placeholders.length > 0 && (
          <div className="ml-auto flex items-center">
            <Popover
              open={shortcodeOpen}
              onOpenChange={(open) => {
                setShortcodeOpen(open);
                if (!open) setShortcodeQuery("");
              }}
            >
              <PopoverTrigger asChild>
                <button
                  type="button"
                  // Save the caret before the menu takes focus, or the token
                  // lands at the start of the content.
                  onMouseDown={saveSelection}
                  className="border-input flex h-8 w-[132px] items-center justify-between gap-1.5 rounded-md border bg-background px-2.5 text-xs text-muted-foreground shadow-xs transition-colors outline-none hover:text-foreground focus-visible:border-ring cursor-pointer"
                >
                  {__("Shortcode", "eventful")}
                  <ChevronDown className="size-3.5 shrink-0 opacity-60" />
                </button>
              </PopoverTrigger>

              <PopoverContent
                align="end"
                className="w-87.5 p-0"
                onOpenAutoFocus={(e) => {
                  e.preventDefault();
                  e.currentTarget.querySelector("input")?.focus();
                }}
              >
                <div className="border-b p-2 border-border">
                  <Input
                    value={shortcodeQuery}
                    onChange={(e) => setShortcodeQuery(e.target.value)}
                    placeholder={__("Search shortcodes…", "eventful")}
                    className="h-8"
                    aria-label={__("Search shortcodes", "eventful")}
                  />
                </div>

                <div className="max-h-64 overflow-y-auto p-1">
                  {visibleShortcodes.length === 0 ? (
                    <p className="px-2 py-4 text-center text-sm text-muted-foreground">
                      {__("No shortcodes found", "eventful")}
                    </p>
                  ) : (
                    visibleShortcodes.map((p) => (
                      <button
                        key={p.token}
                        type="button"
                        onClick={() => {
                          insertToken(p.token);
                          setShortcodeOpen(false);
                          setShortcodeQuery("");
                        }}
                        className="block w-full cursor-pointer rounded-sm px-2 py-1.5 text-left text-xs leading-relaxed break-words hover:bg-accent hover:text-accent-foreground"
                      >
                        <span className="font-mono">{p.token}</span>
                        <span className="text-muted-foreground"> — {p.label}</span>
                      </button>
                    ))
                  )}
                </div>
              </PopoverContent>
            </Popover>
          </div>
        )}

        <div className={cn("inline-flex items-center rounded-md border p-0.5", placeholders.length === 0 && "ml-auto")}>
          <button
            type="button"
            onClick={() => setMode("visual")}
            className={cn(
              "rounded-md px-2.5 py-1 text-xs font-medium transition cursor-pointer",
              mode === "visual" ? "bg-primary/10 text-primary" : "text-muted-foreground hover:text-foreground"
            )}
          >
            {__("Visual", "eventful")}
          </button>
          <button
            type="button"
            onClick={() => setMode("code")}
            className={cn(
              "rounded-md px-2.5 py-1 text-xs font-medium transition cursor-pointer",
              mode === "code" ? "bg-primary/10 text-primary" : "text-muted-foreground hover:text-foreground"
            )}
          >
            {__("Code", "eventful")}
          </button>
        </div>
      </div>

      {mode === "visual" ? (
        <div
          ref={editorRef}
          contentEditable
          suppressContentEditableWarning
          role="textbox"
          aria-multiline="true"
          aria-label={label}
          onInput={emit}
          className={cn(
            "min-h-[180px] px-4 py-3 text-sm leading-relaxed outline-none",
            "[&_h2]:mb-2 [&_h2]:text-xl [&_h2]:font-semibold",
            "[&_h3]:mb-2 [&_h3]:text-lg [&_h3]:font-semibold",
            "[&_h4]:mb-2 [&_h4]:text-base [&_h4]:font-semibold",
            "[&_p]:mb-2 [&_a]:text-primary [&_a]:underline",
            "[&_ul]:mb-2 [&_ul]:list-disc [&_ul]:pl-6",
            "[&_ol]:mb-2 [&_ol]:list-decimal [&_ol]:pl-6",
            "[&_blockquote]:my-2 [&_blockquote]:border-l-2 [&_blockquote]:border-border [&_blockquote]:pl-3 [&_blockquote]:italic [&_blockquote]:text-muted-foreground"
          )}
        />
      ) : (
        <Textarea
          ref={codeRef}
          id={id}
          aria-label={label}
          value={value ?? ""}
          onChange={(e) => onChange(e.target.value)}
          rows={10}
          spellCheck={false}
          className="rounded-none border-0 font-mono text-xs shadow-none focus-visible:ring-0"
        />
      )}

    </div>
  );
}
