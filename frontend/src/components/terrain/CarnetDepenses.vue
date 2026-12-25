<script setup lang="ts">
/** Dépenses de sa propre mission. Des montants : relus sur le serveur à chaque fois, jamais gardés sur l'appareil. */
import { computed, ref, watch } from 'vue'
import AppCard from '@/components/shared/AppCard.vue'
import AppButton from '@/components/shared/AppButton.vue'
import DepenseForm from './DepenseForm.vue'
import DepenseLigne from './DepenseLigne.vue'
import LiquidationMontants from './LiquidationMontants.vue'
import { depensesService } from '@/services/terrain'
import { useActions } from '@/composables/useActions'
import { getErrorMessage } from '@/composables/useApi'
import { enLigne } from '@/composables/useConnexion'
import type { DepenseSaisie, MesDepenses } from '@/types'

const props = defineProps<{ mission: number }>()
const { enCours, agir } = useActions()
const d = ref<MesDepenses | null>(null)
const echec = ref('')
const saisie = ref(false)
const utile = computed(() => !!d.value && (d.value.ouvert || d.value.depenses.length > 0 || !!d.value.liquidation))

async function charger() {
  if (!enLigne.value) return
  echec.value = ''
  try { d.value = await depensesService.miennes(props.mission) } catch (e) { echec.value = getErrorMessage(e, 'Impossible de charger vos dépenses.') }
}
watch(enLigne, (oui) => { if (oui && !d.value) void charger() }, { immediate: true })

const envoyer = (x: DepenseSaisie) => depensesService.declarer(props.mission, x)
async function retirer(id: number) {
  if (await agir(`retirer-${id}`, () => depensesService.retirer(props.mission, id), 'Dépense retirée.')) await charger()
}
</script>

<template>
  <AppCard v-if="!enLigne || echec || utile">
    <h2 class="font-display font-bold text-gray-800 mb-3">Dépenses et règlement</h2>
    <p v-if="!enLigne" class="text-sm font-body text-gray-500">Les montants ne sont jamais gardés sur l’appareil : ils s’afficheront au retour du réseau. Conservez vos pièces.</p>
    <p v-else-if="echec" class="text-sm font-body text-red-700" role="alert">{{ echec }} <button type="button" class="min-h-10 px-2 font-semibold underline" @click="charger">Réessayer</button></p>
    <template v-else-if="d">
      <ul v-if="d.depenses.length" class="divide-y divide-gray-100 mb-3">
        <li v-for="x in d.depenses" :key="x.id" class="py-3 flex flex-wrap justify-between gap-2">
          <DepenseLigne :depense="x" class="flex-1" />
          <button v-if="d.ouvert && x.statut === 'SOUMISE'" type="button" class="min-h-10 px-3 rounded-lg text-sm font-display font-semibold text-red-600 hover:bg-red-50" :disabled="!!enCours" @click="retirer(x.id)">Retirer</button>
        </li>
      </ul>
      <p v-else class="text-sm font-body text-gray-500 mb-3">Transport, carburant, hébergement… Déclarez ici ce que vos indemnités ne couvrent pas, avec la pièce.</p>
      <DepenseForm v-if="saisie" :natures="d.natures" :devises="d.devises" :bailleur="d.bailleur" :envoyer="envoyer" @annuler="saisie = false" @enregistree="saisie = false; charger()" />
      <AppButton v-else-if="d.ouvert" type="button" variant="outline" data-test="ajouter-depense" @click="saisie = true">Ajouter une dépense</AppButton>
      <div v-if="d.liquidation" class="mt-4 pt-4 border-t border-gray-100">
        <h3 class="font-display font-semibold text-gray-800 text-sm mb-1">Votre compte, {{ d.liquidation.jours_retenus }} jour(s) retenu(s)</h3>
        <LiquidationMontants :compte="d.liquidation" />
        <p v-if="d.liquidation.observation" class="text-xs text-gray-600 font-body mt-2 break-words">{{ d.liquidation.preparee_par }} : « {{ d.liquidation.observation }} »</p>
      </div>
    </template>
  </AppCard>
</template>
