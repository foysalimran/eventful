import { Card } from "@/components/ui/card";
import { cn } from "@/lib/utils";

/**
 * A titled panel: header rule, then body.
 *
 * The editor builds most of its screen out of this one shape — Publishing,
 * Media, Categories, Shortcode, the options panel — and every copy of the
 * markup was another chance for one card's padding to drift from the rest.
 * `bodyClassName` is for panels that manage their own padding, e.g. the options
 * panel whose field rows are full-bleed and carry their own dividers — pass
 * `p-0` there rather than fighting the default.
 */
export function SectionCard({
  className,
  bodyClassName,
  children,
  ...props
}) {
  return (
    <Card className={cn("gap-0 overflow-hidden p-0 shadow-sm", className)} {...props}>
      <div className={cn("p-5", bodyClassName)}>{children}</div>
    </Card>
  );
}

export default SectionCard;
