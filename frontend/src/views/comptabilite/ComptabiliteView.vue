<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import AppLayout from '@/components/shared/AppLayout.vue'
import AppAlert from '@/components/shared/AppAlert.vue'
import AppButton from '@/components/shared/AppButton.vue'
import AppCard from '@/components/shared/AppCard.vue'
import DialogueMotif from '@/components/terrain/DialogueMotif.vue'
import EcranListe from '@/components/terrain/EcranListe.vue'
import { comptabiliteService } from '@/services/finance'
import { getErrorMessage } from '@/composables/useApi'
import { useActions } from '@/composables/useActions'
import { heureFr } from '@/utils/finance'
import { CHAMP, ETIQUETTE, aujourdhui, dateFr, montantFr } from '@/utils/mission'
import { operateurs } from '@/composables/usePays'
import type { Comptabilite, ExportComptable, PlanComptable } from '@/types'

const { enCours, erreurs, agir } = useActions()
const etat = ref<Comptabilite | null>(null)
const plan = ref<PlanComptable | null>(null)
const jusquAu = ref(aujourdhui())
const loading = ref(true)
const echec = ref('')
const aAnnuler = ref<ExportComptable | null>(null)
const CHAMPS = computed(() => [
  ['journal_paiement', 'Journal des paiements'], ['journal_operations', 'Journal des opérations diverses'],
  ...operateurs.value.map((o) => [`compte_${o.code.toLowerCase()}`, `Trésorerie ${o.libelle}`]),
  ['compte_personnel', 'Personnel, avances et soldes'], ['compte_retenue', 'Retenues sur salaire'],
  ['compte_indemnites', 'Indemnités de mission'], ['compte_frais', 'Frais de mission remboursés'],
] as [string, string][])

let derniere = 0
async function charger() {
  const moi = ++derniere
  echec.value = ''
  try {
    const r = await comptabiliteService.lire(jusquAu.value)
    if (moi !== derniere) return
    etat.value = r
    plan.value ??= { ...r.plan }
  } catch (e) {
    if (moi === derniere) echec.value = getErrorMessage(e, 'Impossible de charger la comptabilité.')
  } finally {
    if (moi === derniere) loading.value = false
  }
}
onMounted(charger)

async function enregistrer() {
  if (plan.value && await agir('plan', () => comptabiliteService.enregistrerPlan(plan.value!), 'Comptes enregistrés.')) await charger()
}
async function exporter() {
  if (await agir('exporter', () => comptabiliteService.exporter(jusquAu.value), 'Export prêt : téléchargez le fichier.')) await charger()
}
async function annuler(motif: string) {
  if (await agir('annuler', () => comptabiliteService.annuler(aAnnuler.value!.id, motif), 'Export annulé : ses écritures ressortiront dans le prochain.')) {
    aAnnuler.value = null
    await charger()
  }
}
const dernierValide = () => etat.value?.exports.find((e) => !e.annule_le)?.id
</script>

<template>
  <AppLayout title="Comptabilité" subtitle="Écritures à remettre au comptable">
    <div class="max-w-5xl mx-auto space-y-5">
      <EcranListe :echec="echec" :loading="loading" :vide="!etat" texte-vide="Rien à afficher." @recharger="charger">
        <template v-if="etat && plan">
          <AppAlert v-if="!etat.plan_enregistre" type="warning">Les comptes ci-dessous sont une proposition (SYSCOHADA). Faites-les vérifier par votre comptable, puis enregistrez-les : aucun export n’est possible avant.</AppAlert>

          <AppCard v-if="etat.plan_enregistre">
            <h2 class="font-display font-bold text-gray-800">Prochain export</h2>
            <p class="text-sm font-body text-gray-600 mt-1">Paiements confirmés, liquidations validées et retenues. Chaque écriture sort une seule fois ; une opération annulée après son export sort en écriture inverse.</p>
            <form class="mt-4 flex flex-wrap items-end gap-4" @submit.prevent="exporter">
              <label class="block"><span :class="ETIQUETTE">Jusqu’au</span><input v-model="jusquAu" type="date" required :max="aujourdhui()" :class="CHAMP" name="jusqu_au" @change="charger"></label>
              <p class="flex-1 min-w-[12rem] text-sm font-body text-gray-700" role="status" data-test="apercu"><strong>{{ etat.apercu.nb_pieces }}</strong> écriture(s) · {{ montantFr(etat.apercu.total) }}<span v-if="etat.apercu.contrepassations" class="block text-xs text-gray-500">dont {{ etat.apercu.contrepassations }} écriture(s) inverse(s)</span></p>
              <AppButton type="submit" :disabled="!etat.apercu.nb_pieces" :loading="enCours === 'exporter'">Exporter</AppButton>
            </form>
            <AppAlert v-if="etat.apercu.essais" class="mt-4" type="warning">{{ etat.apercu.essais }} paiement(s) d’essai compris : aucun argent n’a été versé. N’importez pas ce fichier dans votre comptabilité.</AppAlert>
            <p v-if="erreurs.jusqu_au || erreurs.abonnement" class="mt-3 text-sm text-red-700 font-body" role="alert">{{ (erreurs.jusqu_au ?? erreurs.abonnement)?.[0] }}</p>
          </AppCard>

          <AppCard v-if="etat.exports.length">
            <h2 class="font-display font-bold text-gray-800 mb-3">Exports</h2>
            <ul class="divide-y divide-gray-100">
              <li v-for="e in etat.exports" :key="e.id" class="py-3 flex flex-wrap items-center justify-between gap-3 text-sm font-body">
                <div class="min-w-0">
                  <p class="font-display font-semibold" :class="e.annule_le ? 'text-gray-500 line-through' : 'text-gray-800'">N° {{ e.numero }} · jusqu’au {{ dateFr(e.jusqu_au) }}</p>
                  <p class="text-xs text-gray-500 break-words">{{ e.nb_pieces }} écriture(s) · {{ montantFr(e.total) }} · {{ e.par }}, {{ heureFr(e.le) }}</p>
                  <p v-if="e.annule_le" class="text-xs text-red-700 break-words">Annulé par {{ e.annule_par }} : {{ e.motif_annulation }}</p>
                </div>
                <div v-if="!e.annule_le" class="flex flex-wrap gap-2">
                  <AppButton size="sm" variant="outline" type="button" @click="agir(`f${e.id}`, () => comptabiliteService.fichier(e.id, 'xlsx'))">Excel</AppButton>
                  <AppButton size="sm" variant="outline" type="button" @click="agir(`f${e.id}`, () => comptabiliteService.fichier(e.id, 'csv'))">CSV</AppButton>
                  <AppButton v-if="e.id === dernierValide()" size="sm" variant="ghost" type="button" @click="aAnnuler = e">Annuler</AppButton>
                </div>
              </li>
            </ul>
          </AppCard>

          <AppCard>
            <h2 class="font-display font-bold text-gray-800 mb-4">Comptes et journaux</h2>
            <form class="space-y-4" data-test="plan" @submit.prevent="enregistrer">
              <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <label v-for="[cle, titre] in CHAMPS" :key="cle" class="block"><span :class="ETIQUETTE">{{ titre }}</span><input v-model.trim="plan[cle]" required maxlength="20" pattern="[A-Za-z0-9]+" :class="CHAMP" :name="cle"><span v-if="erreurs[cle]" class="text-xs text-red-700">{{ erreurs[cle][0] }}</span></label>
                <label class="block"><span :class="ETIQUETTE">Exporter les opérations à partir du</span><input v-model="plan.depuis" type="date" required :class="CHAMP" name="depuis"><span class="block mt-1 text-[11px] text-gray-500">Ce qui précède est supposé déjà comptabilisé.</span></label>
              </div>
              <div class="flex justify-end"><AppButton type="submit" :loading="enCours === 'plan'">Enregistrer les comptes</AppButton></div>
            </form>
          </AppCard>
        </template>
      </EcranListe>
    </div>
    <DialogueMotif :show="!!aAnnuler" titre="Annuler l’export" question="Pourquoi l’annuler ?" action="Annuler l’export" danger :en-cours="enCours === 'annuler'" :erreurs="erreurs" @close="aAnnuler = null" @envoyer="annuler">
      <p class="text-sm font-body text-gray-700">Seulement si le comptable n’a pas importé ce fichier : ses écritures ressortiront dans le prochain export.</p>
    </DialogueMotif>
  </AppLayout>
</template>
