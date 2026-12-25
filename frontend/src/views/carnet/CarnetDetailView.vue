<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import AppLayout from '@/components/shared/AppLayout.vue'
import AppCard from '@/components/shared/AppCard.vue'
import AppAlert from '@/components/shared/AppAlert.vue'
import AppBadge from '@/components/shared/AppBadge.vue'
import AppButton from '@/components/shared/AppButton.vue'
import HorsConnexion from '@/components/demandes/HorsConnexion.vue'
import SaisiesEnAttente from '@/components/demandes/SaisiesEnAttente.vue'
import CarnetPassages from '@/components/terrain/CarnetPassages.vue'
import CarnetDepenses from '@/components/terrain/CarnetDepenses.vue'
import RapportLecture from '@/components/demandes/RapportLecture.vue'
import { carnetService } from '@/services/carnet'
import { demandesService } from '@/services/demandes'
import { getErrorMessage, getValidationErrors } from '@/composables/useApi'
import { enLigne } from '@/composables/useConnexion'
import { deposer as deposerSaisie, envois, sansReponse, useSaisies } from '@/composables/useSaisies'
import { useToast } from '@/composables/useToast'
import { CHAMP, ETIQUETTE, STATUTS_RAPPORT, aujourdhui, dateFr, periodeFr } from '@/utils/mission'
import { RUBRIQUES_RAPPORT, type Carnet, type RapportSaisie } from '@/types'

const id = Number(useRoute().params.id)
const toast = useToast()
const c = ref<Carnet | null>(null)
const echec = ref('')
const enCours = ref('')
const erreurs = ref<Record<string, string[]>>({})
const rapport = ref<RapportSaisie>({ depart_reel: '', retour_reel: '', activites: '', resultats: '', difficultes: '', recommandations: '' })

const { saisies } = useSaisies(id)
/** Version du rapport sur laquelle on écrit : le serveur refuse d'en écraser une plus récente. */
const version = ref(0)
function reprendreRapport(m: Carnet) {
  version.value = m.rapport?.version ?? 0
  // Texte gardé sur l'appareil et pas encore parti : c'est lui que l'on continue.
  const attente = saisies.value.find((s) => s.type === 'rapport' && !s.conflit && !s.refus)
  // Dates prévues proposées d'emblée : il suffit de les corriger si la réalité a différé.
  const r = attente?.type === 'rapport' ? attente.donnees : m.rapport
  rapport.value = {
    depart_reel: r?.depart_reel ?? m.date_depart, retour_reel: r?.retour_reel ?? m.date_retour,
    activites: r?.activites ?? '', resultats: r?.resultats ?? '', difficultes: r?.difficultes ?? '', recommandations: r?.recommandations ?? '',
  }
}
onMounted(async () => {
  try {
    c.value = await carnetService.get(id)
    reprendreRapport(c.value)
  } catch (e) {
    echec.value = enLigne.value ? getErrorMessage(e, 'Impossible d’ouvrir cette mission.') : 'Cette mission n’a pas encore été ouverte sur cet appareil : reconnectez-vous pour la consulter.'
  }
})

const partie = computed(() => !!c.value && c.value.date_depart <= aujourdhui())
const AIDES: Record<keyof typeof RUBRIQUES_RAPPORT, string> = {
  activites: 'Ce que vous avez fait, étape par étape.',
  resultats: 'Ce que la mission a obtenu, par rapport à son objet.',
  difficultes: 'Imprévus, retards, moyens manquants. Laissez vide s’il n’y en a pas eu.',
  recommandations: 'Suites à donner, décisions attendues.',
}

// Une saisie en attente vient de partir : la mission est relue, rapport compris.
watch(envois, async () => {
  try { c.value = await carnetService.get(id); reprendreRapport(c.value) } catch { /* l'écran garde ce qu'il montre */ }
})

async function agir(cle: string, action: () => Promise<Carnet>, message = '') {
  enCours.value = cle
  erreurs.value = {}
  try {
    c.value = await action()
    if (message) toast.success(message)
  } catch (e) {
    erreurs.value = getValidationErrors(e)
    if (!Object.keys(erreurs.value).length) toast.error(getErrorMessage(e))
  } finally {
    enCours.value = ''
  }
}
const donnees = () => Object.fromEntries(Object.entries(rapport.value).map(([k, v]) => [k, v || null])) as unknown as RapportSaisie
async function garder(conflit = false) {
  const { depart_reel, retour_reel, activites, resultats, difficultes, recommandations } = donnees()
  try {
    await deposerSaisie({ type: 'rapport', mission: id, titre: c.value!.objet, donnees: { depart_reel, retour_reel, activites, resultats, difficultes, recommandations, version: version.value } }, conflit ? { conflit, hors_connexion: false } : {})
    if (conflit) toast.warning('Le rapport a changé entre-temps. Votre texte est gardé en haut de l’écran : choisissez la version à conserver.')
    else toast.success('Rapport gardé sur cet appareil. Il partira au retour du réseau.')
  } catch {
    toast.error('Ce navigateur refuse de garder des données : attendez le réseau avant de fermer cette page.')
  }
}
/** Enregistre en ligne ; sans réponse du serveur ou en cas de conflit, le texte reste sur l'appareil. */
async function ecrire(): Promise<Carnet | null> {
  try {
    const m = await carnetService.enregistrerRapport(id, { ...donnees(), version: version.value })
    toast.success('Rapport enregistré.')
    version.value = m.rapport?.version ?? 0
    return m
  } catch (e) {
    const conflit = (e as { response?: { status?: number } }).response?.status === 409
    if (!conflit && !sansReponse(e)) throw e
    await garder(conflit)
    return null
  }
}
const enregistrer = () => (enLigne.value ? agir('rapport', async () => (await ecrire()) ?? c.value!) : garder())
const envoyer = () => agir('envoi', async () => {
  if (!(await ecrire())) return c.value!
  const m = await carnetService.soumettreRapport(id)
  toast.success('Rapport envoyé pour validation.')
  return m
})

// ── Livrables ──
const intitule = ref('')
function deposer(e: Event, livrable?: number) {
  const champ = e.target as HTMLInputElement
  const fichier = champ.files?.[0]
  champ.value = ''
  if (!fichier) return
  if (fichier.size > 5 * 1024 * 1024) { toast.warning('Le fichier dépasse 5 Mo.'); return }
  void agir(`livrable-${livrable ?? 'nouveau'}`, async () => {
    const r = await carnetService.remettre(id, fichier, livrable ? { livrable } : { intitule: intitule.value.trim() })
    if (!livrable) intitule.value = ''
    return r
  }, 'Livrable remis.')
}
/** Après un passage : on relit la mission sans toucher au rapport en cours de saisie. */
async function relire() {
  try { c.value = await carnetService.get(id) } catch (e) { toast.error(getErrorMessage(e)) }
}
async function telecharger(action: () => Promise<void>) {
  try { await action() } catch (e) { toast.error(getErrorMessage(e, 'Téléchargement impossible.')) }
}
const FICHIERS = 'image/jpeg,image/png,application/pdf'
</script>

<template>
  <AppLayout :title="c?.objet ?? 'Mission'" :subtitle="c?.reference ?? ''">
    <div class="max-w-4xl mx-auto space-y-5">
      <HorsConnexion />
      <SaisiesEnAttente :mission="id" />
      <AppAlert v-if="echec" type="error" role="alert">{{ echec }} <router-link to="/carnet" class="underline font-semibold">Retour au carnet</router-link></AppAlert>
      <p v-else-if="!c" class="text-center text-sm text-gray-400 font-body py-10">Chargement…</p>
      <template v-else>
        <AppAlert v-if="c.annulee" type="error"><strong>Mission annulée.</strong><template v-if="c.motif_annulation"> {{ c.motif_annulation }}</template> Votre ordre n’est plus valable.</AppAlert>

        <AppCard>
          <div class="flex flex-col sm:flex-row gap-5">
            <div class="flex-1 min-w-0">
              <h2 class="font-display font-bold text-gray-800 mb-3">Ordre de mission</h2>
              <dl class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-sm font-body [&_dt]:text-[11px] [&_dt]:text-gray-500 [&_dd]:text-gray-800 [&_dd]:break-words">
                <div><dt>Destination</dt><dd>{{ c.destination }}</dd></div>
                <div><dt>Période</dt><dd>{{ periodeFr(c.date_depart, c.date_retour) }}</dd></div>
                <div v-if="c.moyen_transport || c.vehicule"><dt>Transport</dt><dd>{{ [c.moyen_transport, c.vehicule].filter(Boolean).join(' · ') }}</dd></div>
                <div v-if="c.projet"><dt>Projet</dt><dd>{{ c.projet }}</dd></div>
                <div class="sm:col-span-2"><dt>Équipe</dt><dd>{{ c.participants.map((p) => p.nom + (p.role === 'CAV' ? ' (conducteur)' : '')).join(', ') }}</dd></div>
              </dl>
              <template v-if="c.ordre">
                <p class="text-xs text-gray-500 font-body mt-4">Version {{ c.ordre.version }}, émise le {{ c.ordre.emis_le }}</p>
                <ul class="text-xs text-gray-600 font-body mt-1 space-y-0.5">
                  <li v-for="(v, i) in c.ordre.visas" :key="i" class="break-words">✓ {{ v.libelle }} : {{ v.nom }}<template v-if="v.fonction"> ({{ v.fonction }})</template>, {{ v.le }}</li>
                </ul>
                <button v-if="enLigne" type="button" class="min-h-10 mt-1 text-sm font-display font-semibold text-marque-600 hover:underline" @click="telecharger(() => demandesService.documentPdf(c!.ordre!.document_id))">Télécharger le PDF</button>
              </template>
              <p v-else-if="!c.annulee" class="text-xs text-gray-500 font-body mt-4">Ordre établi hors de la plateforme : présentez l’original.</p>
            </div>
            <figure v-if="c.ordre" class="shrink-0 text-center mx-auto">
              <img :src="c.ordre.qr" alt="QR code de vérification de l’ordre" class="w-44 h-44">
              <figcaption class="text-[11px] text-gray-500 font-body">À présenter lors d’un contrôle</figcaption>
            </figure>
          </div>
        </AppCard>

        <AppCard v-if="c.etapes.length">
          <h2 class="font-display font-bold text-gray-800 mb-3">Itinéraire</h2>
          <ol class="space-y-4">
            <li v-for="(e, i) in c.etapes" :key="i" class="border-l-4 border-marque-200 pl-3 text-sm font-body">
              <p class="font-display font-semibold text-gray-800 break-words">{{ e.lieu }}</p>
              <p class="text-xs text-gray-500">{{ periodeFr(e.date_arrivee, e.date_depart) }}</p>
              <p v-if="e.activites" class="text-gray-700 whitespace-pre-line break-words mt-1">{{ e.activites }}</p>
              <p v-if="e.contact_nom || e.contact_telephone" class="text-xs text-gray-600 mt-1 break-words">
                {{ e.contact_nom }}
                <a v-if="e.contact_telephone" :href="`tel:${e.contact_telephone.replace(/[^+\d]/g, '')}`" class="min-h-10 inline-flex items-center px-1 font-semibold text-marque-600 underline">{{ e.contact_telephone }}</a>
              </p>
            </li>
          </ol>
        </AppCard>

        <CarnetPassages v-if="!c.annulee" :carnet="c" @change="relire" />

        <AppCard v-if="!c.annulee">
          <h2 class="font-display font-bold text-gray-800 mb-3">Livrables</h2>
          <AppAlert v-if="erreurs.fichier || erreurs.intitule" type="error" class="mb-3" role="alert">{{ (erreurs.fichier ?? erreurs.intitule)![0] }}</AppAlert>
          <ul class="divide-y divide-gray-100 text-sm font-body">
            <li v-for="l in c.livrables" :key="l.id" class="py-3 flex flex-wrap items-center justify-between gap-2">
              <div class="min-w-0">
                <p class="text-gray-800 break-words">{{ l.intitule }}</p>
                <p class="text-xs text-gray-500 break-words">
                  <template v-if="l.fichier">Remis par {{ l.depose_par }} le {{ dateFr(l.depose_le) }} : <button type="button" class="min-h-10 text-left font-semibold text-marque-600 underline break-all" @click="telecharger(() => carnetService.livrable(l.id, l.fichier!))">{{ l.fichier }}</button></template>
                  <template v-else-if="l.echeance">Attendu pour le {{ dateFr(l.echeance) }}</template><template v-else>À remettre</template><template v-if="l.exige_par"> · exigé par {{ l.exige_par }}</template>
                </p>
              </div>
              <label v-if="enLigne && (c.rapport_ouvert || (l.exige_par && !l.fichier))" class="min-h-10 inline-flex items-center px-3 rounded-lg text-sm font-display font-semibold text-marque-600 hover:bg-marque-50 cursor-pointer">
                {{ enCours === `livrable-${l.id}` ? 'Envoi…' : l.fichier ? 'Remplacer' : 'Déposer' }}
                <input type="file" class="sr-only" :accept="FICHIERS" :disabled="!!enCours" @change="deposer($event, l.id)">
              </label>
            </li>
            <li v-if="!c.livrables.length" class="py-2 text-gray-500">Aucun livrable prévu.</li>
          </ul>
          <div v-if="c.rapport_ouvert && enLigne" class="mt-3 flex flex-col sm:flex-row gap-2 sm:items-end">
            <label class="flex-1 min-w-0 block"><span :class="ETIQUETTE">Ajouter un autre document (PDF ou photo, 5 Mo au plus)</span><input v-model="intitule" maxlength="200" placeholder="Intitulé" :class="CHAMP"></label>
            <label class="min-h-10 inline-flex items-center justify-center px-4 py-2.5 rounded-xl border-2 border-marque-500 text-sm font-display font-semibold text-marque-600" :class="intitule.trim() ? 'cursor-pointer' : 'opacity-50'">
              {{ enCours === 'livrable-nouveau' ? 'Envoi…' : 'Choisir le fichier' }}
              <input type="file" class="sr-only" :accept="FICHIERS" :disabled="!intitule.trim() || !!enCours" @change="deposer($event)">
            </label>
          </div>
        </AppCard>

        <AppCard v-if="!c.annulee">
          <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
            <h2 class="font-display font-bold text-gray-800">Rapport de mission</h2>
            <AppBadge v-if="c.rapport" :variant="STATUTS_RAPPORT[c.rapport.statut].variant">{{ STATUTS_RAPPORT[c.rapport.statut].label }}</AppBadge>
          </div>
          <AppAlert v-if="c.rapport?.commentaire" :type="c.rapport.statut === 'A_COMPLETER' ? 'warning' : 'info'" class="mb-4">{{ c.rapport.decide_par }} : « {{ c.rapport.commentaire }} »</AppAlert>
          <p v-if="c.rapport_ouvert && !partie" class="text-sm font-body text-gray-500">Vous rédigerez votre rapport une fois parti en mission.</p>
          <form v-else-if="c.rapport_ouvert" class="space-y-4" @submit.prevent="enregistrer">
            <AppAlert v-if="erreurs.rapport || erreurs.depart_reel || erreurs.retour_reel || erreurs.activites || erreurs.resultats" type="error" role="alert">
              <p v-for="m in Object.values(erreurs).flat()" :key="m">{{ m }}</p>
            </AppAlert>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <label class="block"><span :class="ETIQUETTE">Départ réel *</span><input v-model="rapport.depart_reel" type="date" :class="CHAMP" name="depart_reel"></label>
              <label class="block"><span :class="ETIQUETTE">Retour réel *</span><input v-model="rapport.retour_reel" type="date" :class="CHAMP" name="retour_reel"></label>
            </div>
            <label v-for="(titre, champ) in RUBRIQUES_RAPPORT" :key="champ" class="block">
              <span :class="ETIQUETTE"><strong class="text-gray-700">{{ titre }}{{ champ === 'activites' || champ === 'resultats' ? ' *' : '' }}</strong> — {{ AIDES[champ] }}</span>
              <textarea v-model="rapport[champ]" rows="4" maxlength="20000" :class="CHAMP" :name="champ"></textarea>
            </label>
            <div class="flex flex-wrap justify-end gap-3">
              <AppButton type="submit" variant="outline" :loading="enCours === 'rapport'" :disabled="!!enCours" data-test="enregistrer-rapport">{{ enLigne ? 'Enregistrer' : 'Garder sur l’appareil' }}</AppButton>
              <AppButton type="button" :loading="enCours === 'envoi'" :disabled="!!enCours || !enLigne" data-test="envoyer-rapport" @click="envoyer">Envoyer pour validation</AppButton>
            </div>
          </form>
          <RapportLecture v-else-if="c.rapport" :rapport="c.rapport" />
        </AppCard>

        <CarnetDepenses v-if="!c.annulee" :mission="c.id" />
      </template>
    </div>
  </AppLayout>
</template>
