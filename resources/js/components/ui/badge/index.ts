import type { VariantProps } from "class-variance-authority"
import { cva } from "class-variance-authority"

export { default as Badge } from "./Badge.vue"

export const badgeVariants = cva(
  "inline-flex items-center justify-center rounded-full border px-2.5 py-0.5 text-xs font-medium w-fit whitespace-nowrap shrink-0 [&>svg]:size-3 gap-1 [&>svg]:pointer-events-none outline-none focus-visible:ring-2 focus-visible:ring-[#00d4a4] focus-visible:ring-offset-2 transition-[color,box-shadow] overflow-hidden",
  {
    variants: {
      variant: {
        default:
          "border-transparent bg-primary text-primary-foreground font-semibold [a&]:hover:bg-[#1c1c1e]",
        accent:
          "border-transparent bg-[#00d4a4] text-[#0a0a0a] font-semibold [a&]:hover:bg-[#00b48a]",
        discount:
          "border-transparent bg-[#00d4a4] text-[#0a0a0a] font-semibold [a&]:hover:bg-[#00b48a]",
        success:
          "border-transparent bg-[#00d4a4]/15 text-[#00b48a] dark:bg-[#00d4a4]/20 dark:text-[#7cebcb] font-semibold",
        healthy:
          "border-transparent bg-[#00d4a4]/15 text-[#00b48a] dark:bg-[#00d4a4]/20 dark:text-[#7cebcb] font-semibold",
        warning:
          "border-transparent bg-[#c37d0d]/15 text-[#c37d0d] dark:bg-[#c37d0d]/20 dark:text-[#f5a623] font-semibold",
        pruned:
          "border-transparent bg-[#c37d0d]/15 text-[#c37d0d] dark:bg-[#c37d0d]/20 dark:text-[#f5a623] font-semibold",
        destructive:
          "border-transparent bg-[#d45656]/15 text-[#d45656] dark:bg-[#d45656]/20 dark:text-[#ff6b6b] font-semibold [a&]:hover:bg-[#d45656]/25",
        cut_down:
          "border-transparent bg-[#d45656]/15 text-[#d45656] dark:bg-[#d45656]/20 dark:text-[#ff6b6b] font-semibold [a&]:hover:bg-[#d45656]/25",
        tag:
          "border-transparent bg-[rgba(55,114,207,0.15)] text-[#3772cf] rounded-sm px-2 py-0.5 font-semibold",
        type:
          "border-transparent bg-surface text-steel font-mono text-[12px] rounded-sm px-2 py-0.5 dark:bg-surface-code dark:text-muted",
        required:
          "border-transparent bg-[#d45656] text-white uppercase text-[11px] tracking-wider rounded-sm px-1.5 py-0.5 font-semibold",
        secondary:
          "border-transparent bg-secondary text-secondary-foreground [a&]:hover:bg-secondary/90",
        outline:
          "border-hairline text-ink dark:border-hairline-dark dark:text-foreground [a&]:hover:bg-surface",
      },
    },
    defaultVariants: {
      variant: "default",
    },
  },
)
export type BadgeVariants = VariantProps<typeof badgeVariants>
