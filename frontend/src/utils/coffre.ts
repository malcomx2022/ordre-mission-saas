/**
 * Saisies en attente d'envoi, gardées par le navigateur (IndexedDB). Aucun montant, aucune
 * coordonnée : ni dépense, ni position ne passent par ici.
 */
export interface SaisieRapport { depart_reel: string | null; retour_reel: string | null; activites: string | null; resultats: string | null; difficultes: string | null; recommandations: string | null; version: number }
export interface SaisiePassage { sens: 'ARRIVEE' | 'DEPART'; etape_id: number | null; date: string; code?: string; note?: string }
export interface SaisieDemande { objet: string; contexte: string | null; destination: string; date_depart: string; date_retour: string; moyen_transport: string | null }

interface Commune {
  /** Clé d'idempotence : la même saisie envoyée deux fois n'est enregistrée qu'une fois. */
  cle: string
  /** Compte qui a saisi : une autre personne sur le même appareil ne voit rien. */
  compte: number
  titre: string
  /** Heure du téléphone : une déclaration, que le serveur affiche à côté de l'heure de réception. */
  saisi_le: string
  /** Faux quand la saisie faite en ligne attend une décision (rapport modifié entre-temps). */
  hors_connexion: boolean
  refus?: string
  conflit?: boolean
}
export type Saisie = Commune & (
  | { type: 'passage'; mission: number; donnees: SaisiePassage }
  | { type: 'rapport'; mission: number; donnees: SaisieRapport }
  | { type: 'demande'; mission: null; donnees: SaisieDemande }
)

const BASE = 'saisies'
let ouverture: Promise<IDBDatabase> | null = null

function ouvrir(): Promise<IDBDatabase> {
  ouverture ??= new Promise<IDBDatabase>((ok, non) => {
    const r = indexedDB.open(BASE, 1)
    r.onupgradeneeded = () => r.result.createObjectStore(BASE, { keyPath: 'cle' })
    r.onsuccess = () => ok(r.result)
    r.onerror = () => non(r.error)
  }).catch((e) => { ouverture = null; throw e })
  return ouverture
}

async function faire<T>(mode: IDBTransactionMode, action: (s: IDBObjectStore) => IDBRequest<T>): Promise<T> {
  const t = (await ouvrir()).transaction(BASE, mode)
  const r = action(t.objectStore(BASE))
  // La fin de la transaction, pas celle de la requête : c'est elle qui garantit l'écriture.
  return new Promise<T>((ok, non) => {
    t.oncomplete = () => ok(r.result)
    t.onerror = t.onabort = () => non(t.error ?? r.error)
  })
}

export const coffre = {
  tout: () => faire<Saisie[]>('readonly', (s) => s.getAll() as IDBRequest<Saisie[]>),
  mettre: (x: Saisie) => faire('readwrite', (s) => s.put(x)),
  oter: (cle: string) => faire('readwrite', (s) => s.delete(cle)),
}
