export interface ReglagesPresence {
  presenceActive: boolean
  presencePosition: boolean
  presenceDepart: boolean
  presenceRayon: number
  presencePrecision: number
  presenceConservation: number
  presenceValiditeVisa: number
}

/** Valeurs du serveur tant que l'organisation n'a rien réglé (App\Support\Parametres::presence). */
export const PRESENCE_DEFAUT: ReglagesPresence = {
  presenceActive: true, presencePosition: false, presenceDepart: false,
  presenceRayon: 500, presencePrecision: 200, presenceConservation: 90, presenceValiditeVisa: 15,
}

/** Ne reprend que les réglages de présence, le reste gardant sa valeur par défaut. */
export function lirePresence(s: Record<string, unknown>): ReglagesPresence {
  const lus = Object.keys(PRESENCE_DEFAUT).filter((c) => s[c] !== undefined && s[c] !== null).map((c) => [c, s[c]])
  return { ...PRESENCE_DEFAUT, ...Object.fromEntries(lus) }
}
