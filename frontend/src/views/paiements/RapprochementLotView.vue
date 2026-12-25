<script setup lang="ts">
/** Relevé de l'opérateur face au lot déposé : l'application propose, une personne décide de chaque ligne. */
import { computed, onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import AppLayout from '@/components/shared/AppLayout.vue'
import AppAlert from '@/components/shared/AppAlert.vue'
import AppBadge from '@/components/shared/AppBadge.vue'
import AppButton from '@/components/shared/AppButton.vue'
import AppCard from '@/components/shared/AppCard.vue'
import PaiementStatusBadge from '@/components/paiements/PaiementStatusBadge.vue'
import { rapprochementService } from '@/services/terrain'
import { getErrorMessage } from '@/composables/useApi'
import { useActions } from '@/composables/useActions'
import { CHAMP, ETIQUETTE, montantFr } from '@/utils/mission'
import { TAILLE_MAX, instantFr } from '@/utils/terrain'
import type { ColonneReleve, Rapprochement } from '@/types'

const id = Number(useRoute().params.id)
const r = ref<Rapprochement | null>(null)
const echec = ref('')
const decisions = ref<Record<number, 'PAYE' | 'ECHEC' | ''>>({})
const motif = ref('')
function recevoir(x: Rapprochement) {
  r.value = x
  decisions.value = Object.fromEntries(x.versements.map((v) => [v.versement_id, v.proposition === 'A_DECIDER' ? '' : v.proposition]))
}
onMounted(async () => {
  try { recevoir(await rapprochementService.get(id)) } catch (e) { echec.value = getErrorMessage(e, 'Impossible d’ouvrir ce lot.') }
})
const { enCours, erreurs, agir, toast } = useActions()

// ── Relevé ──
const COLONNES: Record<ColonneReleve, string> = { telephone: 'Numéro de téléphone *', montant: 'Montant *', statut: 'Statut', reference: 'Référence de transaction' }
const fichier = ref<File | null>(null)
const colonnes = ref<Record<ColonneReleve, number | null>>({ telephone: null, montant: null, statut: null, reference: null })
const importer = (avec: Partial<typeof colonnes.value> = {}) => agir('importer', async () => {
  const x = await rapprochementService.importer(id, fichier.value!, avec)
  if (x.colonnes) colonnes.value = { ...x.colonnes }
  recevoir(x)
  if (x.colonnes_a_designer) toast.warning('Indiquez les colonnes du numéro et du montant.')
})
function choisir(e: Event) {
  const champ = e.target as HTMLInputElement
  const f = champ.files?.[0]
  champ.value = ''
  if (!f) return
  if (f.size > TAILLE_MAX) { toast.warning('Le fichier dépasse 5 Mo.'); return }
  fichier.value = f
  void importer()
}

// ── Décision ──
const aDecider = computed(() => r.value?.versements.filter((v) => !decisions.value[v.versement_id]).length ?? 0)
const payes = computed(() => r.value?.versements.filter((v) => decisions.value[v.versement_id] === 'PAYE') ?? [])
const ecarts = computed(() => r.value?.versements.some((v) => decisions.value[v.versement_id] && decisions.value[v.versement_id] !== v.proposition) ?? false)
const appliquer = () => agir('appliquer', async () => {
  recevoir(await rapprochementService.appliquer(id, {
    releve_id: r.value!.releve!.id, motif: motif.value.trim() || null,
    decisions: r.value!.versements.map((v) => ({ versement_id: v.versement_id, paye: decisions.value[v.versement_id] === 'PAYE' })),
  }))
  motif.value = ''
}, 'Rapprochement appliqué.')
</script>

<template>
  <AppLayout title="Rapprochement du relevé" :subtitle="r?.lot.nom_fichier ?? ''">
    <div class="max-w-5xl mx-auto space-y-5">
      <AppAlert v-if="echec" type="error" role="alert">{{ echec }} <router-link to="/paiements" class="underline font-semibold">Retour aux lots</router-link></AppAlert>
      <p v-else-if="!r" class="text-center text-sm text-gray-400 font-body py-10">Chargement…</p>
      <template v-else>
        <AppCard>
          <div class="flex flex-wrap items-start justify-between gap-2">
            <div class="min-w-0 font-body text-sm">
              <p class="font-display font-bold text-gray-800 break-words">{{ r.lot.mission?.objet ?? 'Lot' }}</p>
              <p class="text-gray-600">{{ r.lot.tranche === 'AVANCE' ? 'Avance' : 'Reliquat' }} · {{ r.lot.operateur }} · {{ r.lot.nb_lignes }} versement(s) · {{ montantFr(r.lot.montant_total) }}</p>
            </div>
            <PaiementStatusBadge :statut="r.lot.statut" />
          </div>
          <template v-if="r.lot.statut === 'GENERE'">
            <p class="text-sm font-body text-gray-600 mt-3">Déposez le relevé fourni par l’opérateur (CSV ou Excel). Rien n’est réglé dans l’application avant votre décision.</p>
            <label class="mt-3 min-h-10 inline-flex items-center px-4 py-2 rounded-xl border-2 border-marque-500 text-sm font-display font-semibold text-marque-600 cursor-pointer">{{ enCours === 'importer' ? 'Lecture…' : r.releve ? 'Remplacer le relevé' : 'Choisir le relevé' }}<input type="file" class="sr-only" accept=".csv,.txt,.xlsx" :disabled="!!enCours" @change="choisir"></label>
          </template>
          <p v-if="r.releve" class="text-xs text-gray-500 font-body mt-2 break-words">{{ r.releve.nom }} : {{ r.releve.nb_lignes }} ligne(s), importé par {{ r.releve.importe_par }}, {{ instantFr(r.releve.importe_le) }}<template v-if="r.releve.applique_par">. Appliqué par {{ r.releve.applique_par }}, {{ instantFr(r.releve.applique_le) }}</template>.</p>
        </AppCard>
        <AppAlert v-if="Object.keys(erreurs).length" type="error" role="alert"><p v-for="m in Object.values(erreurs).flat()" :key="m">{{ m }}</p></AppAlert>

        <AppCard v-if="r.colonnes_a_designer && fichier">
          <h2 class="font-display font-bold text-gray-800">Colonnes du relevé</h2>
          <p class="text-sm font-body text-gray-600 mt-1 mb-3">Leurs intitulés n’ont pas été reconnus. Désignez-les.</p>
          <form class="grid grid-cols-1 sm:grid-cols-2 gap-3" @submit.prevent="importer(colonnes)">
            <label v-for="(titre, c) in COLONNES" :key="c" class="block"><span :class="ETIQUETTE">{{ titre }}</span>
              <select v-model="colonnes[c]" :required="c === 'telephone' || c === 'montant'" :class="CHAMP" :name="c"><option :value="null">—</option><option v-for="(e, i) in r.entetes" :key="i" :value="i">{{ e || `Colonne ${i + 1}` }}</option></select>
            </label>
            <div class="sm:col-span-2"><AppButton type="submit" :loading="enCours === 'importer'">Lire le relevé</AppButton></div>
          </form>
        </AppCard>

        <AppCard v-if="r.versements.length">
          <h2 class="font-display font-bold text-gray-800">Versements du lot</h2>
          <ul class="divide-y divide-gray-100">
            <li v-for="v in r.versements" :key="v.versement_id" class="py-4 flex flex-col sm:flex-row sm:items-center gap-3">
              <div class="flex-1 min-w-0 text-sm font-body">
                <p class="font-display font-semibold text-gray-800 break-words">{{ v.beneficiaire }} <span class="whitespace-nowrap">{{ montantFr(v.montant) }}</span></p>
                <p class="text-xs text-gray-500 break-words">{{ v.reference_om }} · {{ v.telephone }}<template v-if="v.reference"> · transaction {{ v.reference }}</template></p>
                <p class="mt-1 text-gray-700 break-words"><AppBadge v-if="v.proposition === 'A_DECIDER'" variant="warning">À décider</AppBadge> {{ v.explication }}</p>
              </div>
              <fieldset class="flex gap-4 shrink-0" :aria-label="`Décision pour ${v.beneficiaire}`">
                <label class="min-h-10 inline-flex items-center gap-2 text-sm font-body text-gray-800"><input v-model="decisions[v.versement_id]" type="radio" :name="`v${v.versement_id}`" value="PAYE" class="w-4 h-4 text-marque-500"> Payé</label>
                <label class="min-h-10 inline-flex items-center gap-2 text-sm font-body text-gray-800"><input v-model="decisions[v.versement_id]" type="radio" :name="`v${v.versement_id}`" value="ECHEC" class="w-4 h-4 text-marque-500"> Échec</label>
              </fieldset>
            </li>
          </ul>
          <form class="mt-4 pt-4 border-t border-gray-100 space-y-3" @submit.prevent="appliquer">
            <label v-if="ecarts || r.versements.some((v) => v.proposition === 'A_DECIDER')" class="block"><span :class="ETIQUETTE">Ce qui justifie vos décisions là où le relevé ne suffit pas *</span><textarea v-model="motif" required rows="2" maxlength="1000" :class="CHAMP" name="motif"></textarea></label>
            <p class="text-sm font-body text-gray-700">{{ payes.length }} versement(s) payé(s) sur {{ r.versements.length }}, {{ montantFr(payes.reduce((s, v) => s + v.montant, 0)) }}. Les échecs pourront être repris dans un lot complémentaire.</p>
            <AppButton type="submit" :disabled="aDecider > 0" :loading="enCours === 'appliquer'" data-test="appliquer">{{ aDecider ? `${aDecider} ligne(s) à décider` : 'Appliquer' }}</AppButton>
          </form>
        </AppCard>

        <AppAlert v-if="r.inconnues.length" type="warning">
          <p class="font-display font-semibold">{{ r.inconnues.length }} ligne(s) du relevé hors de ce lot</p>
          <ul><li v-for="(l, i) in r.inconnues.slice(0, 20)" :key="i" class="break-words">{{ l.telephone }} · {{ montantFr(l.montant) }}<template v-if="l.statut"> · {{ l.statut }}</template></li></ul>
        </AppAlert>
      </template>
    </div>
  </AppLayout>
</template>
