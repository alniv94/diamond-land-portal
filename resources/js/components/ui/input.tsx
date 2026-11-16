import * as React from "react"
import { Eye, EyeOff } from "lucide-react"

import { cn } from "@/lib/utils"

function Input({ className, type, id, ...props }: React.ComponentProps<"input">) {
  const [showPassword, setShowPassword] = React.useState(false)
  const generatedId = React.useId()
  const inputId = id ?? (type === "password" ? generatedId : undefined)
  const input = (
    <input
      id={inputId}
      type={type === "password" && showPassword ? "text" : type}
      data-slot="input"
      className={cn(
        "border-input file:text-foreground placeholder:text-muted-foreground selection:bg-primary selection:text-primary-foreground flex h-9 w-full min-w-0 rounded-md border bg-transparent px-3 py-1 text-base shadow-xs transition-[color,box-shadow] outline-none file:inline-flex file:h-7 file:border-0 file:bg-transparent file:text-sm file:font-medium disabled:pointer-events-none disabled:cursor-not-allowed disabled:opacity-50 md:text-sm",
        "focus-visible:border-ring focus-visible:ring-ring/50 focus-visible:ring-[3px]",
        "aria-invalid:ring-destructive/20 dark:aria-invalid:ring-destructive/40 aria-invalid:border-destructive",
        className
      )}
      {...props}
    />
  )

  if (type !== "password") return input

  const toggleLabel = showPassword ? "Hide password" : "Show password"

  return (
    <span className="password-field">
      {input}
      <button
        type="button"
        className="password-toggle"
        aria-label={toggleLabel}
        aria-controls={inputId}
        aria-pressed={showPassword}
        title={toggleLabel}
        disabled={props.disabled}
        onClick={() => setShowPassword(visible => !visible)}
      >
        {showPassword ? <EyeOff size={18} aria-hidden="true" /> : <Eye size={18} aria-hidden="true" />}
      </button>
    </span>
  )
}

export { Input }
