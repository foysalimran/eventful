import * as React from "react";
import { Slot } from "@radix-ui/react-slot";
import { cva } from "class-variance-authority";

import { cn } from "@/lib/utils";

/*
 * No `focus-visible:border-ring`. It repaints the border with --ring, which is
 * near-black (#16181d), and the ring that is supposed to soften it alongside is
 * a box-shadow — wiped app-wide by the `#eventful_admin_app button:focus`
 * rule in index.css that neutralizes wp-admin's own focus ring. That left the
 * hard border as the whole of the focus state, and because Radix hands focus
 * back to a menu trigger when the menu closes, it stayed painted on the button
 * long after the pointer had moved away — reading as a stuck border rather than
 * as focus.
 */
const buttonVariants = cva(
  "inline-flex items-center justify-center gap-2 whitespace-nowrap rounded-lg text-white text-sm font-medium transition-all disabled:pointer-events-none disabled:opacity-50 [&_svg]:pointer-events-none [&_svg:not([class*='size-'])]:size-4 shrink-0 [&_svg]:shrink-0 outline-none focus-visible:ring-ring/50 focus-visible:ring-[3px] aria-invalid:ring-destructive/20 aria-invalid:border-destructive cursor-pointer",
  {
    variants: {
      variant: {
        default:
          "bg-primary text-primary-foreground shadow-xs hover:bg-primary/90",
        destructive:
          "bg-destructive text-destructive-foreground shadow-xs hover:bg-destructive/90 focus-visible:ring-destructive/20 dark:bg-red-700 dark:hover:bg-red-700/90",
        outline:
          "border bg-background text-foreground shadow-xs hover:bg-accent hover:text-accent-foreground",
        secondary:
          "bg-secondary text-secondary-foreground shadow-xs hover:bg-secondary/80",
        ghost: "text-foreground hover:bg-accent hover:text-accent-foreground",
        link: "text-primary underline-offset-4 hover:underline",
      },
      // Heights match the form controls so a button never sits a few pixels
      // short of the input beside it:
      //   default  h-9  — Input / SelectTrigger default
      //   sm       h-9   — SelectTrigger size="sm"
      //   icon     size-9 — compact square for table rows and dense toolbars
      //   icon-lg  size-11 — square that lines up with default-height controls
      size: {
        default: "h-9 gap-1.5 px-3 has-[>svg]:px-2.5",
        sm: "h-9 gap-1.5 px-3 has-[>svg]:px-2.5",
        lg: "h-10 px-4 has-[>svg]:px-3.5",
        icon: "size-9",
        "icon-lg": "size-9",
      },
    },
    defaultVariants: {
      variant: "default",
      size: "default",
    },
  }
);

function Button({ className, variant, size, asChild = false, ...props }) {
  const Comp = asChild ? Slot : "button";
  return (
    <Comp
      data-slot="button"
      className={cn(buttonVariants({ variant, size, className }))}
      {...props}
    />
  );
}

export { Button, buttonVariants };
