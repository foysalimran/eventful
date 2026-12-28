import { Check, AlertTriangle } from "lucide-react";

import {
  Toast,
  ToastClose,
  ToastDescription,
  ToastProvider,
  ToastTitle,
  ToastViewport,
} from "@/components/ui/toast"
import { useToast } from "@/hooks/use-toast"
import { cn } from "@/lib/utils"

/*
 * The badge that leads each toast, keyed on the toast's variant.
 *
 * A filled disc with the glyph knocked out of it, rather than a plain outline
 * icon: at this size the fill is what carries from the corner of the screen,
 * which is the whole job — the toast is read at a glance or not at all.
 *
 * The destructive variant already sits on a red panel, so its badge inverts
 * instead of adding a second red that would disappear into the background.
 */
const VARIANT_ICONS = {
  default: { Icon: Check, className: "bg-emerald-500 text-white" },
  destructive: { Icon: AlertTriangle, className: "bg-white/20 text-current" },
};

export function Toaster() {
  const { toasts } = useToast()

  return (
    <ToastProvider>
      {toasts.map(function ({ id, title, description, action, open, variant, ...props }) {
        const { Icon, className } = VARIANT_ICONS[variant] || VARIANT_ICONS.default;

        return (
          <Toast key={id} open={open} variant={variant} {...props}>
            <span
              aria-hidden="true"
              className={cn(
                "flex size-6 shrink-0 items-center justify-center rounded-full",
                className
              )}
            >
              <Icon className="size-3.5" strokeWidth={3} />
            </span>
            <div className="grid flex-1 gap-1">
              {title && <ToastTitle>{title}</ToastTitle>}
              {description && (
                <ToastDescription>{description}</ToastDescription>
              )}
            </div>
            {action}
            <ToastClose />
          </Toast>
        )
      })}
      <ToastViewport />
    </ToastProvider>
  )
}
