<script setup lang="ts">
/** Ce que chaque bailleur supporte, projet par projet, et le relevé des justificatifs à lui remettre. */
import { computed, onMounted, ref } from 'vue'
import AppLayout from '@/components/shared/AppLayout.vue'
import AppButton from '@/components/shared/AppButton.vue'
import AppCard from '@/components/shared/AppCard.vue'
import EcranListe from '@/components/terrain/EcranListe.vue'
import { bailleursService } from '@/services/analyses'
import { getErrorMessage } from '@/composables/useApi'
import { useActions } from '@/composables/useActions'
import { origineFr } from '@/utils/devise'
import { CHAMP, ETIQUETTE, dateFr, montantFr } from '@/utils/mission'
import type { DepenseBailleur, VentilationProjet } from '@/types'

const { enCours, agir } = useActions()
const projets = ref<VentilationProjet[]>([])
const loading = ref(true)
const echec = ref('')
const bailleurs = computed(() => [...new Map(projets.value.map((p) => [p.bailleur_id, p.bailleur]))].map(([id, libelle]) => ({ id, libelle, projets: projets.value.filter((p) => p.bailleur_id === id) })))

async function charger() {
  echec.value = ''
  try {
    projets.value = await bailleursService.ventilation()
  } catch (e) {
    echec.value = getErrorMessage(e, 'Impossible de charger les bailleurs.')
  } finally {
    loading.value = false
  }
}
onMounted(charger)

const ouvert = ref<number | null>(null)
const du = ref('')
const au = ref('')
const depenses = ref<DepenseBailleur[]>([])
const periode = () => ({ du: du.value, au: au.value })
const releve = (id: number) => agir(`releve-${id}`, async () => {
  depenses.value = (await bailleursService.detail(id, periode())).depenses
  ouvert.value = id
})
const exporter = (id: number, nom: string) => agir(`export-${id}`, () => bailleursService.exporter(id, periode(), `depenses-${nom}.xlsx`))
const lignes = (p: VentilationProjet): [string, string][] => [
  ['Budget accordé', montantFr(p.budget)], ['Indemnités imputées', montantFr(p.indemnites)], ['Dépenses imputées', montantFr(p.frais)],
  ['Total imputé', montantFr(p.impute)], ['Reste du budget', montantFr(p.reste)], ['À la charge de l’organisation', montantFr(p.organisation)], ['Encore à liquider', montantFr(p.en_cours)],
]
</script>

<template>
  <AppLayout title="Bailleurs" subtitle="Dépenses et justificatifs par financeur">
    <div class="max-w-5xl mx-auto space-y-5">
      <EcranListe :echec="echec" :loading="loading" :vide="!projets.length" texte-vide="Aucun projet financé. Ajoutez un bailleur dans les référentiels, puis rattachez-lui un projet." @recharger="charger">
        <AppCard>
          <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <label class="block"><span :class="ETIQUETTE">Dépenses du</span><input v-model="du" type="date" :max="au || undefined" name="du" :class="CHAMP"></label>
            <label class="block"><span :class="ETIQUETTE">au</span><input v-model="au" type="date" :min="du || undefined" name="au" :class="CHAMP"></label>
          </div>
          <p class="mt-2 text-xs font-body text-gray-500">La période filtre le relevé des dépenses. La consommation du budget, elle, porte sur tout le projet.</p>
        </AppCard>
        <AppCard v-for="b in bailleurs" :key="b.id" :data-test="`bailleur-${b.id}`">
          <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="font-display font-bold text-gray-800 min-w-0 break-words">{{ b.libelle }}</h2>
            <div class="flex flex-wrap gap-2">
              <AppButton size="sm" variant="outline" :loading="enCours === `releve-${b.id}`" @click="releve(b.id)">Voir les dépenses</AppButton>
              <AppButton size="sm" :loading="enCours === `export-${b.id}`" @click="exporter(b.id, String(b.id))">Exporter le relevé</AppButton>
            </div>
          </div>
          <section v-for="p in b.projets" :key="p.projet_id" class="mt-4">
            <h3 class="text-sm font-display font-semibold text-gray-800 break-words">{{ p.projet }} <span class="font-mono text-xs text-gray-500">{{ p.projet_code }}</span> <span class="font-normal text-gray-500">· {{ p.missions }} mission(s)</span></h3>
            <dl class="mt-2 grid grid-cols-1 sm:grid-cols-2 gap-x-6 text-sm font-body">
              <div v-for="[l, v] in lignes(p)" :key="l" class="flex justify-between gap-3 py-1 border-b border-gray-50"><dt class="text-gray-500">{{ l }}</dt><dd class="text-gray-800 text-right">{{ v }}</dd></div>
            </dl>
            <p v-if="p.reste != null && p.reste < 0" class="mt-2 text-sm font-body text-red-700">Le budget accordé est dépassé.</p>
          </section>
          <div v-if="ouvert === b.id" class="mt-4 pt-4 border-t border-gray-100">
            <p v-if="!depenses.length" class="text-sm font-body text-gray-500">Aucune dépense retenue sur cette période.</p>
            <ul v-else class="divide-y divide-gray-100 text-sm font-body">
              <li v-for="d in depenses" :key="d.id" class="py-3 min-w-0 break-words">
                <p class="font-display font-semibold text-gray-800">{{ d.libelle }} · {{ montantFr(d.montant) }}<span v-if="d.devise_origine" class="font-normal text-gray-500"> ({{ origineFr(d.montant_origine!, d.devise_origine) }})</span></p>
                <p class="text-xs text-gray-500">{{ dateFr(d.date) }} · {{ d.nature }} · {{ d.agent }} · {{ d.reference_om }} · {{ d.projet }}</p>
                <p class="text-xs text-gray-600">{{ d.charge === 'BAILLEUR' ? 'À la charge du bailleur' : `À la charge de l’organisation${d.charge_motif ? ` : ${d.charge_motif}` : ''}` }} · {{ d.piece ?? `sans pièce : ${d.sans_justificatif}` }}</p>
              </li>
            </ul>
          </div>
        </AppCard>
      </EcranListe>
    </div>
  </AppLayout>
</template>
