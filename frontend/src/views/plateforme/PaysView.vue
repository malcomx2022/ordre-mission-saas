<script setup lang="ts">
import { onMounted, ref } from 'vue'
import AppLayout from '@/components/shared/AppLayout.vue'
import AppAlert from '@/components/shared/AppAlert.vue'
import AppBadge from '@/components/shared/AppBadge.vue'
import AppButton from '@/components/shared/AppButton.vue'
import AppCard from '@/components/shared/AppCard.vue'
import AppModal from '@/components/shared/AppModal.vue'
import DialogueMotif from '@/components/terrain/DialogueMotif.vue'
import EcranListe from '@/components/terrain/EcranListe.vue'
import { plateformeService, type AnalysesPays, type PaysPlateforme } from '@/services/plateforme'
import { getErrorMessage } from '@/composables/useApi'
import { useActions } from '@/composables/useActions'
import { CHAMP, ETIQUETTE, aujourdhui, dateFr } from '@/utils/mission'

const { enCours, erreurs, agir } = useActions()
const liste = ref<PaysPlateforme[]>([])
const loading = ref(true)
const echec = ref('')

async function charger() {
  echec.value = ''
  try {
    liste.value = await plateformeService.pays()
  } catch (e) {
    echec.value = getErrorMessage(e, 'Impossible de charger les pays.')
  } finally {
    loading.value = false
  }
}
onMounted(charger)

const vide = (): AnalysesPays => ({ juridique_par: '', juridique_le: '', juridique_reference: '', securite_par: '', securite_le: '', conclusions: '' })
const form = ref(vide())
const aOuvrir = ref<PaysPlateforme | null>(null)
const aFermer = ref<PaysPlateforme | null>(null)

function ouvrir(p: PaysPlateforme) {
  form.value = vide()
  erreurs.value = {}
  aOuvrir.value = p
}
async function confirmer() {
  if (await agir('ouvrir', async () => { liste.value = await plateformeService.ouvrirPays(aOuvrir.value!.code, form.value) }, 'Pays ouvert aux inscriptions.')) aOuvrir.value = null
}
async function fermer(motif: string) {
  if (await agir('fermer', async () => { liste.value = await plateformeService.fermerPays(aFermer.value!.code, motif) }, 'Pays fermé.')) aFermer.value = null
}
</script>

<template>
  <AppLayout title="Pays" subtitle="Où une organisation peut s’inscrire">
    <div class="max-w-5xl mx-auto space-y-4">
      <AppAlert type="info">Un pays s’ouvre après une analyse juridique et une analyse de sécurité, faites par des personnes compétentes. L’application en garde la trace ; elle ne les remplace pas.</AppAlert>
      <EcranListe :echec="echec" :loading="loading" :vide="!liste.length" texte-vide="Aucun pays." @recharger="charger">
        <AppCard v-for="p in liste" :key="p.code" :data-test="`pays-${p.code}`">
          <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0">
              <h2 class="font-display font-bold text-gray-800">{{ p.nom }} <AppBadge :variant="p.ouvert ? 'success' : 'neutral'">{{ p.origine ? 'Pays de la plateforme' : p.ouvert ? 'Ouvert' : 'Fermé' }}</AppBadge></h2>
              <p class="mt-1 text-sm font-body text-gray-600">{{ p.devise }} · {{ p.indicatif }} · {{ p.operateurs.join(', ') || 'aucun opérateur' }} · {{ p.nb_organisations }} organisation(s)</p>
            </div>
            <template v-if="!p.origine">
              <AppButton v-if="p.ouvert" size="sm" variant="outline" @click="aFermer = p; erreurs = {}">Fermer</AppButton>
              <AppButton v-else size="sm" @click="ouvrir(p)">Ouvrir</AppButton>
            </template>
          </div>
          <details v-if="p.historique.length" class="mt-3">
            <summary class="min-h-10 flex items-center cursor-pointer text-sm font-display font-semibold text-marque-600">Analyses consignées</summary>
            <ul class="space-y-3 text-sm font-body text-gray-700">
              <li v-for="h in p.historique" :key="h.id" class="rounded-xl bg-gray-50 p-3 break-words">
                <p>Juridique : {{ h.juridique_par }}, le {{ dateFr(h.juridique_le) }} ({{ h.juridique_reference }})</p>
                <p>Sécurité : {{ h.securite_par }}, le {{ dateFr(h.securite_le) }}</p>
                <p class="whitespace-pre-line">{{ h.conclusions }}</p>
                <p class="mt-1 text-xs text-gray-500">Ouvert le {{ dateFr(h.ouvert_le) }} par {{ h.ouvert_par_nom }}<template v-if="h.ferme_le"> · fermé le {{ dateFr(h.ferme_le) }} par {{ h.ferme_par_nom }} : {{ h.motif_fermeture }}</template></p>
              </li>
            </ul>
          </details>
        </AppCard>
      </EcranListe>
    </div>

    <AppModal :show="!!aOuvrir" :title="`Ouvrir : ${aOuvrir?.nom ?? ''}`" size="lg" @close="aOuvrir = null">
      <form id="form-pays" class="space-y-4" @submit.prevent="confirmer">
        <AppAlert v-if="Object.keys(erreurs).length" type="error" role="alert"><p v-for="m in Object.values(erreurs).flat()" :key="m">{{ m }}</p></AppAlert>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
          <label class="block"><span :class="ETIQUETTE">Analyse juridique rendue par *</span><input v-model="form.juridique_par" required maxlength="200" name="juridique_par" :class="CHAMP"></label>
          <label class="block"><span :class="ETIQUETTE">Rendue le *</span><input v-model="form.juridique_le" type="date" required :max="aujourdhui()" name="juridique_le" :class="CHAMP"></label>
        </div>
        <label class="block"><span :class="ETIQUETTE">Référence du document *</span><input v-model="form.juridique_reference" required maxlength="200" name="juridique_reference" :class="CHAMP"></label>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
          <label class="block"><span :class="ETIQUETTE">Analyse de sécurité rendue par *</span><input v-model="form.securite_par" required maxlength="200" name="securite_par" :class="CHAMP"></label>
          <label class="block"><span :class="ETIQUETTE">Rendue le *</span><input v-model="form.securite_le" type="date" required :max="aujourdhui()" name="securite_le" :class="CHAMP"></label>
        </div>
        <label class="block"><span :class="ETIQUETTE">Conclusions et conditions à respecter *</span><textarea v-model="form.conclusions" required minlength="20" maxlength="5000" rows="4" name="conclusions" :class="CHAMP"></textarea></label>
      </form>
      <template #footer>
        <AppButton variant="ghost" @click="aOuvrir = null">Annuler</AppButton>
        <AppButton type="submit" form="form-pays" :loading="enCours === 'ouvrir'">Ouvrir le pays</AppButton>
      </template>
    </AppModal>
    <DialogueMotif :show="!!aFermer" :titre="`Fermer : ${aFermer?.nom ?? ''}`" question="Pourquoi" action="Fermer" danger :en-cours="enCours === 'fermer'" :erreurs="erreurs" @close="aFermer = null" @envoyer="fermer">
      <p class="text-sm font-body text-gray-700">Aucune nouvelle organisation ne pourra s’y inscrire. Celles qui y travaillent continuent.</p>
    </DialogueMotif>
  </AppLayout>
</template>
