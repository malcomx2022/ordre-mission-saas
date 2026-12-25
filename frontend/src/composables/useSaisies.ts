import { computed, ref, toRaw, watch } from 'vue'
import { api, unwrap } from '@/services/http'
import { enLigne } from '@/composables/useConnexion'
import { chargerReferentiels, useReferentiels, zoneParDefaut } from '@/composables/useReferentiels'
import { getErrorMessage } from '@/composables/useApi'
import { coffre, type Saisie, type SaisieDemande, type SaisiePassage, type SaisieRapport } from '@/utils/coffre'
import type { User } from '@/types'

/** Au-delà, le serveur refuse la saisie (App\Support\HorsConnexion::JOURS). */
export const JOURS = 30

const saisies = ref<Saisie[]>([])
const envoi = ref(false)
/** Incrémenté après chaque envoi abouti : les écrans relisent leur mission. */
export const envois = ref(0)
/** Brouillons de demande créés pendant cette session, à compléter. */
export const brouillons = ref<{ id: number; objet: string }[]>([])
let compte: User | null = null

const vieille = (s: Saisie) => Date.now() - Date.parse(s.saisi_le) > JOURS * 24 * 3600 * 1000
const statut = (e: unknown) => (e as { response?: { status?: number } } | null)?.response?.status
/** Rien n'est revenu du serveur, ou il est en panne : on ne sait pas, donc on garde. */
export const sansReponse = (e: unknown) => {
  const s = statut(e)
  return s === undefined ? (e as { isAxiosError?: boolean } | null)?.isAxiosError === true : s >= 500
}

/** À l'ouverture de session : relit les saisies du compte, efface les trop vieilles, tente l'envoi. */
export async function reprendreSaisies(user: User | null): Promise<void> {
  compte = user
  clearTimeout(relance)
  if (!user) { saisies.value = []; brouillons.value = []; return }
  try {
    const toutes = await coffre.tout()
    for (const s of toutes.filter(vieille)) await coffre.oter(s.cle)
    if (compte === user) saisies.value = toutes.filter((s) => s.compte === user.id && !vieille(s)).sort((a, b) => a.saisi_le.localeCompare(b.saisi_le))
  } catch {
    // Stockage refusé par le navigateur (navigation privée) : la saisie se fera en ligne.
    return
  }
  void transmettre()
}

type Depot = { type: 'passage'; mission: number; donnees: SaisiePassage } | { type: 'rapport'; mission: number; donnees: SaisieRapport } | { type: 'demande'; mission: null; donnees: SaisieDemande }
interface Options { cle?: string; conflit?: boolean; hors_connexion?: boolean }

/** Garde une saisie sur l'appareil. Lève une erreur si le navigateur refuse : elle ne serait pas gardée. */
export async function deposer(d: Depot & { titre: string }, o: Options = {}): Promise<void> {
  if (!compte) throw new Error('Session absente')
  const s = { cle: crypto.randomUUID(), hors_connexion: true, ...o, ...structuredClone(toRaw(d)), compte: compte.id, saisi_le: new Date().toISOString() } as Saisie
  // Un seul rapport en attente par mission : le dernier écrit remplace le précédent.
  const anciennes = s.type === 'rapport' ? saisies.value.filter((x) => x.type === 'rapport' && x.mission === s.mission) : []
  await coffre.mettre(s)
  for (const a of anciennes) await coffre.oter(a.cle)
  saisies.value = [...saisies.value.filter((x) => !anciennes.includes(x) && x.cle !== s.cle), s]
}

export async function abandonner(cle: string): Promise<void> {
  await coffre.oter(cle)
  saisies.value = saisies.value.filter((s) => s.cle !== cle)
}

async function modifier(s: Saisie, champs: Partial<Saisie>): Promise<void> {
  const neuve = { ...structuredClone(toRaw(s)), ...champs } as Saisie
  await coffre.mettre(neuve)
  if (neuve.cle !== s.cle) await coffre.oter(s.cle)
  saisies.value = saisies.value.map((x) => (x.cle === s.cle ? neuve : x))
}

/** Le rapport a changé depuis : la personne choisit le sien en connaissance de cause. */
export async function garderLaMienne(s: Saisie): Promise<void> {
  if (s.type !== 'rapport') return
  const r = unwrap<{ rapport: { version: number } | null }>((await api.get(`/api/carnet/${s.mission}`)).data).rapport
  await modifier(s, { cle: crypto.randomUUID(), conflit: false, refus: undefined, donnees: { ...toRaw(s.donnees), version: r?.version ?? 0 } } as Partial<Saisie>)
  await transmettre()
}

export async function reessayer(s: Saisie): Promise<void> {
  await modifier(s, { refus: undefined })
  await transmettre()
}

async function envoyer(s: Saisie): Promise<void> {
  // `silencieux` : un refus s'affiche sur la saisie concernée, sans détourner l'écran en cours.
  const options = { silencieux: true }
  const suivi = { cle_saisie: s.cle, ...(s.hors_connexion ? { hors_connexion: true, saisi_le: s.saisi_le } : {}) }
  if (s.type === 'passage') await api.post(`/api/carnet/${s.mission}/passages`, { ...s.donnees, ...suivi }, options)
  else if (s.type === 'rapport') await api.put(`/api/carnet/${s.mission}/rapport`, { ...s.donnees, ...suivi }, options)
  else {
    await chargerReferentiels()
    const zone = zoneParDefaut()
    const types = useReferentiels().typesPourZone(zone)
    const moi = compte?.agent_id ? [{ agent_id: compte.agent_id, role: 'PARTICIPANT', type_prise_en_charge: types.includes('JOURNEE_COMPLETE') ? 'JOURNEE_COMPLETE' : types[0], nb_jours: null, montant_transport: 0 }] : []
    const d = unwrap<{ id: number }>((await api.post('/api/demandes', { ...s.donnees, zone_code: zone, participants: moi, etapes: [], livrables: [], cle_saisie: s.cle }, options)).data)
    brouillons.value = [...brouillons.value, { id: d.id, objet: s.donnees.objet }]
  }
}

/** Incident passager alors que le réseau est là : nouvel essai une minute plus tard, application ouverte. */
let relance: ReturnType<typeof setTimeout> | undefined
function reessayerPlusTard() {
  clearTimeout(relance)
  relance = setTimeout(() => void transmettre(), 60_000)
}

/** Envoie ce qui attend, dans l'ordre de saisie. Une à la fois ; rien n'est perdu sur un échec. */
export async function transmettre(): Promise<void> {
  if (envoi.value || !compte || !enLigne.value) return
  envoi.value = true
  const pour = compte
  let aboutis = 0
  try {
    for (const s of saisies.value.filter((x) => !x.refus && !x.conflit)) {
      if (compte !== pour) return
      try {
        await envoyer(s)
        await abandonner(s.cle)
        aboutis++
      } catch (e) {
        const code = statut(e)
        // Session finie, réseau reperdu, serveur en panne ou trop sollicité : on reprendra plus tard.
        if (code === undefined || code === 401 || code === 423 || code === 429 || code >= 500) {
          if (code !== 401 && code !== 423) reessayerPlusTard()
          return
        }
        await modifier(s, code === 409 ? { conflit: true } : { refus: getErrorMessage(e) })
      }
    }
  } finally {
    envoi.value = false
    if (aboutis) envois.value++
  }
}
watch(enLigne, (oui) => { if (oui) void transmettre() })

export function useSaisies(mission?: number) {
  const visibles = computed(() => (mission === undefined ? saisies.value : saisies.value.filter((s) => s.mission === mission)))
  return { saisies: visibles, envoi }
}
/** Pour la déconnexion : ce qui serait perdu. */
export const nombreEnAttente = () => saisies.value.length
export async function toutAbandonner(): Promise<void> {
  for (const s of saisies.value) await coffre.oter(s.cle)
  saisies.value = []
}
