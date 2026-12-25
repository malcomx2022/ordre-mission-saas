import { ref } from 'vue'
import { api } from '@/services/http'
import { appliquerTheme } from '@/utils/theme'
import { pays } from '@/composables/usePays'
import type { AlerteAbonnement, Organisation, Pays } from '@/types'

/**
 * Validation OM par OM ouverte côté serveur (WORKFLOW_VALIDATION_PAR_OM) ? Ouverte
 * par défaut tant que la réponse n'est pas arrivée ; le serveur refuse de toute
 * façon (422) quand elle est fermée. Revue du 07/12/2026.
 */
export const validationParOm = ref(true)

/** Identité de l'organisation connectée ; null hors session et chez l'exploitant. */
export const organisation = ref<Organisation | null>(null)

/** Abonnement en retard ou échu ; null quand il n'y a rien à faire. */
export const alerteAbonnement = ref<AlerteAbonnement | null>(null)

/** Titre de l'onglet hors organisation (index.html). */
const TITRE = 'Ordres de mission'

/**
 * Réglages publics de l'application (Paramètres › Général et Paiements), lus par
 * la route `parametres/application`, ouverte à tout compte connecté — `settings`
 * reste réservée au SUPER_ADMIN.
 *
 * Le nom de l'application devient le titre de l'onglet du navigateur, la couleur de
 * l'organisation celle de l'interface. Un échec de lecture (401, 423, réseau) laisse
 * le titre et la couleur en place.
 */
export async function chargerApplication(): Promise<void>
{
  try {
    const { data } = await api.get('/api/admin/parametres/application')
    const nom = data?.data?.nom
    if (typeof nom === 'string' && nom.trim() !== '') document.title = nom
    if (data?.data?.organisation) {
      organisation.value = data.data.organisation as Organisation
      appliquerTheme(organisation.value.couleur)
    }
    if (data?.data?.pays) pays.value = data.data.pays as Pays
    alerteAbonnement.value = data?.data?.abonnement ?? null
    if (typeof data?.data?.validation_par_om === 'boolean') validationParOm.value = data.data.validation_par_om
  } catch {
    // Titre par défaut (index.html) conservé.
  }
}

/** Fin de session : rien de l'organisation ne doit subsister pour le compte suivant. */
export function oublierApplication(): void
{
  organisation.value = null
  pays.value = null
  alerteAbonnement.value = null
  validationParOm.value = true
  document.title = TITRE
  appliquerTheme(null)
}
