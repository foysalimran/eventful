import * as React from "react";

import { cn } from "@/lib/utils";
import { useFieldLabelledBy } from "@/lib/fieldLabel";

function Textarea({ className, ...props }) {
  const labelledBy = useFieldLabelledBy(props);
  return (
    <textarea
      data-slot="textarea"
      aria-labelledby={labelledBy}
      className={cn(
        "text-foreground border-input placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-ring/50 aria-invalid:ring-destructive/20 aria-invalid:border-destructive flex field-sizing-content min-h-16 w-full !rounded-lg border bg-transparent px-3.5 py-2.5 text-base shadow-xs max-h-48 transition-[color,box-shadow] outline-none focus-visible:ring-[3px] disabled:cursor-not-allowed disabled:opacity-50 md:text-sm",
        className
      )}
      {...props}
    />
  );
}

export { Textarea };
