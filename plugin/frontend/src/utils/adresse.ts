/** La rue, puis « code postal ville » à la ligne. */
export const adresseComplete = (rue?: string | null, codePostal?: string | null, ville?: string | null) =>
  [rue, [codePostal, ville].filter(Boolean).join(' ')].filter(Boolean).join('\n')
