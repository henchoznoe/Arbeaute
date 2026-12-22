import { Search, X } from 'lucide-react'
import type { Ref } from 'react'
import { Button } from '@/components/ui/button'
import { formControlClass } from '@/components/ui/form-field'

/** Le champ de recherche de l'administration : il cherche pendant qu'on tape. */
export const SearchInput = ({
  value,
  onChange,
  label,
  placeholder,
  ref,
}: Readonly<{
  value: string
  onChange: (value: string) => void
  label: string
  placeholder: string
  ref?: Ref<HTMLInputElement>
}>) => (
  <div className="relative">
    <Search
      aria-hidden="true"
      className="pointer-events-none absolute top-1/2 left-4 size-5 -translate-y-1/2 text-muted-foreground"
    />
    <input
      ref={ref}
      type="search"
      value={value}
      onChange={event => onChange(event.target.value)}
      aria-label={label}
      placeholder={placeholder}
      autoComplete="off"
      className={`${formControlClass} min-h-14 pr-12 pl-12 text-lg`}
    />
    {value ? (
      <Button
        type="button"
        variant="ghost"
        size="icon"
        onClick={() => onChange('')}
        aria-label="Effacer la recherche"
        className="absolute top-1.5 right-1.5 text-muted-foreground"
      >
        <X className="size-5" />
      </Button>
    ) : null}
  </div>
)
