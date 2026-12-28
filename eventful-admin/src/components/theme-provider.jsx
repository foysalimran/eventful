import { createContext, useContext, useEffect, useState } from "react"

const initialState = {
  theme: "system",
  setTheme: () => null,
}

const ThemeProviderContext = createContext(initialState)

export function ThemeProvider({
  children,
  defaultTheme = "system",
  storageKey = "ep-theme",
  ...props
}) {
  const [theme, setTheme] = useState(
    () => localStorage.getItem(storageKey) || defaultTheme
  )

  useEffect(() => {
    const root = window.document.documentElement

    root.classList.remove("light", "dark")

    if (theme === "system") {
      const mq = window.matchMedia("(prefers-color-scheme: dark)")

      // Re-apply while "system" is selected, so the admin follows the OS the
      // moment it flips rather than only on the next page load. Without this
      // the preview iframe — which resolves the same query for itself — could
      // end up darker than the screen around it.
      const apply = () => {
        root.classList.remove("light", "dark")
        root.classList.add(mq.matches ? "dark" : "light")
      }

      apply()
      mq.addEventListener("change", apply)
      return () => mq.removeEventListener("change", apply)
    }

    root.classList.add(theme)
  }, [theme])

  const value = {
    theme,
    setTheme: (theme) => {
      localStorage.setItem(storageKey, theme)
      setTheme(theme)
    },
  }

  return (
    <ThemeProviderContext.Provider {...props} value={value}>
      {children}
    </ThemeProviderContext.Provider>
  )
}

/**
 * The theme actually painted, with "system" already resolved to light or dark.
 *
 * `useTheme()` reports the *setting*, which is what the toggle needs. Anything
 * carrying the theme out of this document — the preview iframe, which is a
 * separate document the `.dark` class cannot reach — needs the resolved value
 * instead, and needs it to change when the OS does.
 *
 * @returns {"light"|"dark"}
 */
export const useResolvedTheme = () => {
  const { theme } = useTheme()
  const [systemTheme, setSystemTheme] = useState(() =>
    window.matchMedia("(prefers-color-scheme: dark)").matches ? "dark" : "light"
  )

  useEffect(() => {
    const mq = window.matchMedia("(prefers-color-scheme: dark)")
    const onChange = (e) => setSystemTheme(e.matches ? "dark" : "light")
    mq.addEventListener("change", onChange)
    return () => mq.removeEventListener("change", onChange)
  }, [])

  return theme === "system" ? systemTheme : theme
}

export const useTheme = () => {
  const context = useContext(ThemeProviderContext)

  if (context === undefined)
    throw new Error("useTheme must be used within a ThemeProvider")

  return context
}
