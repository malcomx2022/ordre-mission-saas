<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import AppLayout from '@/components/shared/AppLayout.vue'
import AppCard from '@/components/shared/AppCard.vue'
import AppAlert from '@/components/shared/AppAlert.vue'
import AppBadge from '@/components/shared/AppBadge.vue'
import AppButton from '@/components/shared/AppButton.vue'
import AppModal from '@/components/shared/AppModal.vue'
import AlerteChevauchement from '@/components/demandes/AlerteChevauchement.vue'
import { demandesService } from '@/services/demandes'
import { getErrorMessage } from '@/composables/useApi'
import { typeLabel, useReferentiels, zoneLabel } from '@/composables/useReferentiels'
import { useToast } from '@/composables/useToast'
import { CHAMP, ETIQUETTE, STATUTS_APPROBATION, STATUTS_DEMANDE, STATUTS_DOCUMENT, STATUTS_RAPPORT, dateFr, montantFr, periodeFr } from '@/utils/mission'
import type { DemandeDetail } from '@/types'

const route = useRoute()
const router = useRouter()
const toast = useToast()
const { projets, centres, vehicules } = useReferentiels()

const d = ref<DemandeDetail | null>(null)
const echec = ref('')
const enCours = ref(false)

async function charger() {
  echec.value = ''
  try {
    d.value = await demandesService.get(Number(route.params.id))
  } catch (e) {
    echec.value = getErrorMessage(e, 'Impossible d’ouvrir cette demande.')
  }
}
// L'ouverture d'un avenant mène d'une demande à une autre sans remonter l'écran.
watch(() => route.params.id, (id) => { if (id) { d.value = null; void charger() } }, { immediate: true })

const libelle = (liste: { id: number; libelle: string }[], id: number | null) => (id ? liste.find((x) => x.id === id)?.libelle ?? `n° ${id}` : null)
const infos = computed(() => {
  const x = d.value
  if (!x) return []
  return ([
    ['Destination', `${x.destination} (${zoneLabel(x.zone_code)})`],
    ['Période', periodeFr(x.date_depart, x.date_retour)],
    ['Demandeur', x.demandeur_nom],
    ['Projet', libelle(projets.value, x.projet_id)],
    ['Centre de coûts', libelle(centres.value, x.centre_cout_id)],
    ['Transport', x.moyen_transport],
    ['Véhicule', libelle(vehicules.value, x.vehicule_id)],
    ['Autres frais', x.autres_frais ? montantFr(x.autres_frais) : null],
    ['Montant estimé', x.prise_en_charge_tiers ? 'Pris en charge par un tiers' : montantFr(x.montant_estime)],
  ] as [string, string | null][]).filter(([, v]) => v)
})
const dernierTour = computed(() => Math.max(0, ...(d.value?.approbations.map((a) => a.tour) ?? [])))

async function agir(action: () => Promise<unknown>, message: string) {
  enCours.value = true
  try {
    await action()
    toast.success(message)
    fermer()
    await charger()
  } catch (e) {
    toast.error(getErrorMessage(e))
  } finally {
    enCours.value = false
  }
}

// ── Fenêtre de motif : refus, correction, annulation de la mission ──
type Motif = 'REFUSEE' | 'CORRECTION' | 'APPROUVEE' | 'MISSION' | 'DEMANDE'
const fenetre = ref<Motif | null>(null)
const motif = ref('')
const FENETRES: Record<Motif, { titre: string; texte: string; bouton: string; exige: boolean; message: string }> = {
  APPROUVEE: { titre: 'Approuver la demande', texte: 'Votre décision est horodatée et scellée. À la dernière étape, les ordres de mission sont émis aussitôt.', bouton: 'Approuver', exige: false, message: 'Décision enregistrée.' },
  REFUSEE: { titre: 'Refuser la demande', texte: 'Le refus est définitif : le demandeur devra faire une nouvelle demande.', bouton: 'Refuser', exige: true, message: 'Demande refusée.' },
  CORRECTION: { titre: 'Renvoyer pour correction', texte: 'Le demandeur corrige, puis la demande repart de la première étape.', bouton: 'Renvoyer', exige: true, message: 'Demande renvoyée pour correction.' },
  MISSION: { titre: 'Annuler la mission', texte: 'Ses ordres ne vaudront plus rien : leur QR code l’indiquera à toute personne qui les contrôle.', bouton: 'Annuler la mission', exige: true, message: 'Mission annulée.' },
  DEMANDE: { titre: 'Annuler la demande', texte: 'Elle quitte le circuit et ne pourra plus être modifiée.', bouton: 'Annuler la demande', exige: false, message: 'Demande annulée.' },
}
const reglage = computed(() => (fenetre.value ? FENETRES[fenetre.value] : null))
function ouvrir(m: Motif) { motif.value = ''; fenetre.value = m }
function fermer() { fenetre.value = null }

function confirmer() {
  const x = d.value!
  const m = fenetre.value!
  const texte = motif.value.trim()
  void agir(() => {
    if (m === 'MISSION') return demandesService.annulerMission(x.mission!.id, texte)
    if (m === 'DEMANDE') return demandesService.annuler(x.id)
    return demandesService.decider(x.id, m, texte || null)
  }, reglage.value!.message)
}

async function ouvrirAvenant() {
  enCours.value = true
  try {
    const a = await demandesService.avenant(d.value!.mission!.id)
    await router.push(`/demandes/${a.id}/modifier`)
  } catch (e) {
    toast.error(getErrorMessage(e))
  } finally {
    enCours.value = false
  }
}

async function ouvrirDocument(id: number) {
  try {
    await demandesService.documentPdf(id)
  } catch (e) {
    toast.error(getErrorMessage(e, 'Impossible de télécharger l’ordre.'))
  }
}
</script>

<template>
  <AppLayout :title="d?.objet ?? 'Demande de mission'" :subtitle="d ? `${d.numero}${d.type === 'AVENANT' ? ' · Avenant' : ''}` : ''">
    <AppAlert v-if="echec" type="error" role="alert">{{ echec }} <router-link to="/demandes" class="underline font-semibold">Retour aux demandes</router-link></AppAlert>
    <p v-else-if="!d" class="text-center text-sm text-gray-400 font-body py-10">Chargement…</p>
    <div v-else class="max-w-5xl mx-auto space-y-5">
      <!-- Décision : en tête, avant le détail -->
      <div v-if="d.a_decider" class="bg-marque-50 border border-marque-200 rounded-2xl p-4 sm:p-5" data-test="decision">
        <p class="text-sm font-body text-gray-700 mb-3">Étape « <strong>{{ d.etape_courante }}</strong> » : votre décision est attendue.</p>
        <div class="flex flex-wrap gap-2">
          <AppButton @click="ouvrir('APPROUVEE')">Approuver</AppButton>
          <AppButton variant="outline" @click="ouvrir('CORRECTION')">Renvoyer pour correction</AppButton>
          <AppButton variant="danger" @click="ouvrir('REFUSEE')">Refuser</AppButton>
        </div>
      </div>
      <AlerteChevauchement :alertes="d.chevauchements" />
      <AppAlert v-if="d.mission?.annulee_le" type="error">Mission annulée le {{ dateFr(d.mission.annulee_le) }} : « {{ d.mission.motif_annulation }} »</AppAlert>

      <AppCard>
        <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
          <div class="flex flex-wrap gap-2">
            <AppBadge :variant="STATUTS_DEMANDE[d.statut].variant">{{ STATUTS_DEMANDE[d.statut].label }}</AppBadge>
            <AppBadge v-if="d.mission?.rapport" :variant="STATUTS_RAPPORT[d.mission.rapport].variant">{{ STATUTS_RAPPORT[d.mission.rapport].label }}</AppBadge>
          </div>
          <div class="flex flex-wrap gap-2">
            <router-link v-if="d.modifiable" :to="`/demandes/${d.id}/modifier`" class="min-h-10 inline-flex items-center px-4 rounded-xl bg-marque-500 text-white text-sm font-display font-semibold hover:bg-marque-600">Modifier</router-link>
            <AppButton v-if="d.est_demandeur && ['BROUILLON', 'SOUMISE', 'A_CORRIGER'].includes(d.statut)" size="sm" variant="ghost" @click="ouvrir('DEMANDE')">Annuler la demande</AppButton>
          </div>
        </div>
        <p v-if="d.motif" class="text-sm font-body text-gray-700 mb-4 whitespace-pre-line break-words"><strong>Motif :</strong> {{ d.motif }}</p>
        <dl class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4 text-sm font-body">
          <div v-for="[nom, valeur] in infos" :key="nom" class="min-w-0"><dt class="text-[11px] text-gray-500">{{ nom }}</dt><dd class="text-gray-800 break-words">{{ valeur }}</dd></div>
        </dl>
        <div v-if="d.contexte" class="mt-4 text-sm font-body"><p class="text-[11px] text-gray-500">Contexte</p><p class="text-gray-800 whitespace-pre-line break-words">{{ d.contexte }}</p></div>
      </AppCard>

      <AppCard v-if="d.mission && d.mission.ordres.length">
        <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
          <h2 class="font-display font-bold text-gray-800">Ordres de mission</h2>
          <div class="flex flex-wrap gap-2">
            <AppButton v-if="d.mission.peut_avenant" size="sm" variant="outline" :loading="enCours" @click="ouvrirAvenant">Demander un avenant</AppButton>
            <AppButton v-if="d.mission.peut_annuler" size="sm" variant="ghost" class="!text-red-600" @click="ouvrir('MISSION')">Annuler la mission</AppButton>
          </div>
        </div>
        <ul class="divide-y divide-gray-100">
          <li v-for="o in d.mission.ordres" :key="o.id" class="py-3 first:pt-0 last:pb-0">
            <p class="text-sm font-display font-semibold text-gray-800 break-words">{{ o.agent }} <span class="font-body font-normal text-gray-500">· {{ o.reference }}</span></p>
            <div v-for="doc in o.documents" :key="doc.id" class="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs font-body text-gray-600">
              <AppBadge :variant="STATUTS_DOCUMENT[doc.statut].variant">{{ STATUTS_DOCUMENT[doc.statut].label }}</AppBadge>
              Version {{ doc.version }}, émise le {{ dateFr(doc.emis_le) }}
              <button type="button" class="min-h-10 px-2 font-display font-semibold text-marque-600 hover:underline" @click="ouvrirDocument(doc.id)">Télécharger le PDF</button>
            </div>
          </li>
        </ul>
      </AppCard>

      <AppCard v-if="d.approbations.length">
        <h2 class="font-display font-bold text-gray-800 mb-4">Circuit d’approbation</h2>
        <ol class="space-y-3">
          <li v-for="a in d.approbations" :key="a.id" class="text-sm font-body border-l-4 pl-3" :class="a.statut === 'APPROUVEE' ? 'border-green-400' : ['REFUSEE', 'CORRECTION'].includes(a.statut) ? 'border-red-300' : 'border-gray-200'">
            <div class="flex flex-wrap items-center gap-2">
              <span class="font-display font-semibold text-gray-800 break-words">{{ a.rang }}. {{ a.libelle }}</span>
              <AppBadge :variant="STATUTS_APPROBATION[a.statut].variant">{{ STATUTS_APPROBATION[a.statut].label }}</AppBadge>
              <span v-if="dernierTour > 1" class="text-[11px] text-gray-500">envoi n° {{ a.tour }}</span>
            </div>
            <p v-if="a.par" class="text-xs text-gray-600 mt-0.5 break-words">{{ a.par }}<template v-if="a.fonction"> ({{ a.fonction }})</template><template v-if="a.pour">, par délégation de {{ a.pour }}</template>, le {{ dateFr(a.le) }}</p>
            <p v-else-if="a.statut === 'EN_ATTENTE' && a.libelle === d.etape_courante && d.approbateurs.length" class="text-xs text-gray-600 mt-0.5 break-words">Attendu de : {{ d.approbateurs.join(', ') }}</p>
            <p v-if="a.commentaire" class="text-xs text-gray-700 mt-0.5 whitespace-pre-line break-words">« {{ a.commentaire }} »</p>
          </li>
        </ol>
      </AppCard>

      <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
        <AppCard>
          <h2 class="font-display font-bold text-gray-800 mb-3">Personnes en mission</h2>
          <ul class="divide-y divide-gray-100 text-sm font-body">
            <li v-for="p in d.participants" :key="p.agent_id" class="py-2">
              <p class="font-semibold text-gray-800 break-words">{{ p.nom }}<template v-if="p.role === 'CAV'"> (conducteur)</template></p>
              <p class="text-xs text-gray-500 break-words">
                {{ typeLabel(p.type_prise_en_charge) }}{{ p.nb_jours ? ` · ${p.nb_jours} j` : '' }}{{ p.montant_transport ? ` · transport ${montantFr(p.montant_transport)}` : '' }}
                · <span v-if="p.montant_estime == null" class="text-gold-600">aucun taux au barème</span><template v-else>{{ montantFr(p.montant_estime) }}</template>
              </p>
            </li>
            <li v-if="!d.participants.length" class="text-gray-500">Personne pour le moment.</li>
          </ul>
        </AppCard>
        <AppCard>
          <h2 class="font-display font-bold text-gray-800 mb-3">Itinéraire et livrables</h2>
          <ol class="space-y-2 text-sm font-body">
            <li v-for="(e, i) in d.etapes" :key="i">
              <p class="font-semibold text-gray-800 break-words">{{ i + 1 }}. {{ e.lieu }} <span class="font-normal text-xs text-gray-500">{{ periodeFr(e.date_arrivee, e.date_depart) }}</span></p>
              <p v-if="e.activites" class="text-xs text-gray-600 whitespace-pre-line break-words">{{ e.activites }}</p>
              <p v-if="e.contact_nom" class="text-xs text-gray-500 break-words">Contact : {{ e.contact_nom }} {{ e.contact_telephone }}</p>
            </li>
            <li v-if="!d.etapes.length" class="text-gray-500">Aucune étape détaillée.</li>
          </ol>
          <template v-if="d.livrables.length">
            <p class="text-[11px] text-gray-500 mt-4">Livrables attendus</p>
            <ul class="text-sm font-body text-gray-800 list-disc pl-5">
              <li v-for="(l, i) in d.livrables" :key="i" class="break-words">{{ l.intitule }}<template v-if="l.echeance"> (pour le {{ dateFr(l.echeance) }})</template></li>
            </ul>
          </template>
        </AppCard>
      </div>
    </div>

    <AppModal :show="!!reglage" :title="reglage?.titre ?? ''" @close="fermer">
      <p class="text-sm font-body text-gray-700 mb-4">{{ reglage?.texte }}</p>
      <label v-if="fenetre !== 'DEMANDE'" class="block"><span :class="ETIQUETTE">{{ reglage?.exige ? 'Motif *' : 'Commentaire (facultatif)' }}</span>
        <textarea v-model="motif" rows="3" maxlength="1000" :class="CHAMP" name="motif-decision"></textarea>
      </label>
      <template #footer>
        <AppButton variant="ghost" @click="fermer">Fermer</AppButton>
        <AppButton :variant="fenetre === 'APPROUVEE' || fenetre === 'CORRECTION' ? 'primary' : 'danger'" :loading="enCours" :disabled="!!reglage?.exige && motif.trim().length < 5" data-test="confirmer" @click="confirmer">{{ reglage?.bouton }}</AppButton>
      </template>
    </AppModal>
  </AppLayout>
</template>
