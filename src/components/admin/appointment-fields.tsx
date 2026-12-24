import { FormField, formControlClass } from '@/components/ui/form-field'
import { isAdminAppointmentTime } from '@/lib/admin/agenda-timeline'

export interface AppointmentPerson {
  firstName: string
  lastName: string
  email: string
  phone: string
}

/** Les coordonnées, à la saisie comme à la correction d'un rendez-vous. */
export const PersonFields = ({
  person,
}: Readonly<{ person: Partial<AppointmentPerson> }>) => (
  <div className="grid gap-5 sm:grid-cols-2">
    <FormField controlId="appointment-first-name" label="Prénom" optional>
      <input
        id="appointment-first-name"
        name="firstName"
        maxLength={100}
        defaultValue={person.firstName}
        autoComplete="off"
        className={formControlClass}
      />
    </FormField>
    <FormField controlId="appointment-last-name" label="Nom">
      <input
        id="appointment-last-name"
        name="lastName"
        required
        maxLength={100}
        defaultValue={person.lastName}
        autoComplete="off"
        className={formControlClass}
      />
    </FormField>
    <FormField controlId="appointment-phone" label="Téléphone">
      <input
        id="appointment-phone"
        name="phone"
        type="tel"
        required
        maxLength={40}
        defaultValue={person.phone}
        autoComplete="off"
        className={formControlClass}
      />
    </FormField>
    <FormField
      controlId="appointment-email"
      label="E-mail"
      help="Pour la confirmation et le rappel"
    >
      <input
        id="appointment-email"
        name="email"
        type="email"
        required
        maxLength={254}
        defaultValue={person.email}
        autoComplete="off"
        className={formControlClass}
      />
    </FormField>
  </div>
)

export const readPerson = (formData: FormData): AppointmentPerson => {
  const text = (name: string) => String(formData.get(name) ?? '').trim()
  return {
    firstName: text('firstName'),
    lastName: text('lastName'),
    email: text('email'),
    phone: text('phone'),
  }
}

/** Un jour et une heure libres de tout calcul : hors ouverture, ou en double. */
export const DateTimeFields = ({
  date,
  time,
}: Readonly<{ date: string; time?: string }>) => (
  <div className="grid grid-cols-2 gap-4">
    <FormField controlId="appointment-date" label="Date">
      <input
        id="appointment-date"
        name="date"
        type="date"
        required
        defaultValue={date}
        className={formControlClass}
      />
    </FormField>
    <FormField controlId="appointment-time" label="Heure">
      <input
        id="appointment-time"
        name="time"
        type="time"
        // Le navigateur compte le pas depuis la valeur de départ : 14:20, second
        // soin d'une visite, interdirait 14:30. L'API vérifie le quart d'heure.
        step={time && !isAdminAppointmentTime(time) ? 60 : 900}
        required
        defaultValue={time}
        className={formControlClass}
      />
    </FormField>
  </div>
)

export const CommentField = ({
  value,
  onChange,
}: Readonly<{ value: string; onChange: (value: string) => void }>) => (
  <FormField controlId="appointment-comment" label="Remarque" optional>
    <textarea
      id="appointment-comment"
      rows={3}
      maxLength={1000}
      value={value}
      onChange={event => onChange(event.target.value)}
      className={`${formControlClass} py-3`}
    />
  </FormField>
)
