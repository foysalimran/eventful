import { useState, useRef, useCallback, useEffect } from "react";
import { createPortal } from "react-dom";

/**
 * Portal-based tooltip / interactive popover.
 *
 * Renders at document.body so it is never clipped by parent overflow containers.
 *
 * variant
 *   "dark"  – compact dark tooltip (day-button hints, etc.)
 *   "light" – white bordered popover matching the original Codestar title_help panel.
 *             The panel stays visible when the mouse moves from the trigger onto the
 *             panel content — so buttons/links inside it remain clickable.
 *
 * placement   "top" | "bottom" | "right"
 * maxWidth    px
 * delay       ms before the panel appears (show delay)
 * grace       ms grace period after mouseleave before hiding (lets mouse travel to panel)
 */
export default function PortalTooltip({
  content,
  delay     = 200,
  grace     = 180,      // grace period: mouse can travel trigger → panel without closing
  placement = "top",
  maxWidth  = 220,
  variant   = "dark",
  padding,              // optional CSS padding override for the panel
  onVisibleChange,      // notified when the panel opens/closes
  children,
}) {
  const [visible, setVisible] = useState(false);
  const [pos, setPos]     = useState({ top: 0, left: 0 });

  // Let callers react to open/close (e.g. keep the trigger visible while open).
  useEffect(() => {
    if (onVisibleChange) onVisibleChange(visible);
  }, [visible, onVisibleChange]);

  const triggerRef  = useRef(null);
  const showTimer   = useRef(null);
  const closeTimer  = useRef(null);

  const isLegacy = variant === "legacy";

  /* ─── position calculation ──────────────────────────────────────── */
  const calcPos = useCallback(() => {
    const el = triggerRef.current;
    if (!el) return;
    const r  = el.getBoundingClientRect();
    const sx = window.scrollX;
    const sy = window.scrollY;

    if (placement === "right") {
      setPos({ top: r.top + sy + r.height / 2, left: r.right + sx + 12 });
    } else if (placement === "bottom") {
      setPos({ top: r.bottom + sy + 10, left: r.left + sx + r.width / 2 });
    } else {
      // top
      setPos({ top: r.top + sy - 8, left: r.left + sx + r.width / 2 });
    }
  }, [placement]);

  /* ─── mouse handlers ────────────────────────────────────────────── */
  const onTriggerEnter = () => {
    clearTimeout(closeTimer.current);
    calcPos();
    showTimer.current = setTimeout(() => setVisible(true), delay);
  };

  const onTriggerLeave = () => {
    clearTimeout(showTimer.current);
    // Start grace period — if mouse enters the panel before it expires, keep open
    closeTimer.current = setTimeout(() => setVisible(false), grace);
  };

  const onPanelEnter = () => {
    clearTimeout(closeTimer.current); // mouse is on the panel, cancel pending close
  };

  const onPanelLeave = () => {
    clearTimeout(closeTimer.current);
    setVisible(false);
  };

  /* ─── theme tokens ──────────────────────────────────────────────── */
  // "legacy" reproduces the original Codestar dark-navy title_help panel.
  // Non-legacy tooltips follow the active theme via the popover tokens, so they
  // render dark in dark mode and light in light mode. Legacy keeps the original
  // Codestar dark-navy title_help panel.
  const BG     = isLegacy ? "#0c1924" : "var(--popover)";
  const FG     = isLegacy ? "#94b2c1" : "var(--popover-foreground)";
  const BORDER = isLegacy ? "transparent" : "var(--border)";
  const ARROW  = isLegacy ? "rgba(12,25,36,.85)" : "var(--border)";
  const SHADOW = "0 4px 18px rgba(0,0,0,.20)";
  const RADIUS  = isLegacy ? 5 : 4;
  const PADDING = padding ?? (isLegacy ? "15px" : "12px  14px");

  /* ─── outer wrapper transform ───────────────────────────────────── */
  const wrapTransform = {
    right:  "translate(0, -50%)",
    bottom: "translate(-50%, 0)",
    top:    "translate(-50%, calc(-100% - 2px))",
  }[placement];

  /* ─── arrow elements ────────────────────────────────────────────── */
  const Arrow = () => {
    if (placement === "right") {
      return (
        <div style={{ display: "flex", flexDirection: "column", justifyContent: "center", flexShrink: 0 }}>
          {/* border-colour outer triangle */}
          <div style={{ width: 0, height: 0,
            borderTop:    "8px solid transparent",
            borderBottom: "8px solid transparent",
            borderRight:  `9px solid ${ARROW}` }} />
          {/* fill inner triangle (overlaps outer for bordered look) */}
          {!isLegacy && (
            <div style={{ position: "absolute", left: 9, width: 0, height: 0,
              borderTop:    "7px solid transparent",
              borderBottom: "7px solid transparent",
              borderRight:  `8px solid ${BG}` }} />
          )}
        </div>
      );
    }
    // top & bottom arrows are rendered absolutely, centered on the panel edge.
    return null;
  };

  /* ─── render ────────────────────────────────────────────────────── */
  return (
    <>
      <span
        ref={triggerRef}
        onMouseEnter={onTriggerEnter}
        onMouseLeave={onTriggerLeave}
        style={{ display: "inline-flex" }}
      >
        {children}
      </span>

      {visible && content && createPortal(
        <div
          onMouseEnter={onPanelEnter}
          onMouseLeave={onPanelLeave}
          style={{
            position:   "absolute",
            zIndex:     9999999,
            top:        pos.top + 5,
            left:       pos.left,
            maxWidth,
            transform:  wrapTransform,
            pointerEvents: "auto",
            display:    "flex",
            alignItems: "center",
          }}
        >
          <Arrow />

          <div style={{
            background:   BG,
            color:        FG,
            fontSize:     12,
            fontWeight:   400,
            lineHeight:   1.5,
            borderRadius: RADIUS,
            padding:      PADDING,
            border:       `1px solid ${BORDER}`,
            boxShadow:    SHADOW,
            wordBreak:    "break-word",
            whiteSpace:   "normal",
          }}>
            {content}
          </div>

          {/* Downward arrow for top-placement (points at trigger below). */}
          {placement === "top" && (
            <div style={{
              position: "absolute", bottom: -6, left: "50%",
              transform: "translateX(-50%)",
              width: 0, height: 0,
              borderLeft:  "6px solid transparent",
              borderRight: "6px solid transparent",
              borderTop:   `6px solid ${BG}`,
            }} />
          )}

          {/* Upward arrow for bottom-placement (points at trigger above). */}
          {placement === "bottom" && (
            <div style={{
              position: "absolute", top: -6, left: "50%",
              transform: "translateX(-50%)",
              width: 0, height: 0,
              borderLeft:   "6px solid transparent",
              borderRight:  "6px solid transparent",
              borderBottom: `6px solid ${BG}`,
            }} />
          )}
        </div>,
        document.body
      )}
    </>
  );
}
