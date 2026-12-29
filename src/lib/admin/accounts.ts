/** Les deux accès à l'administration, tels que les nomme l'API (`AdminAccount.php`). */
export const adminAccounts = { arzu: 'Arzu', noe: 'Noé' } as const
export type AdminAccount = keyof typeof adminAccounts
