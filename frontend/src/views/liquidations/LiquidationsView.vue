<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import AppLayout from '@/components/shared/AppLayout.vue'
import EcranListe from '@/components/terrain/EcranListe.vue'
import OngletsFiltre from '@/components/terrain/OngletsFiltre.vue'
import { liquidationsService } from '@/services/terrain'
import { useListe } from '@/composables/useListe'
import { dateFr, montantFr } from '@/utils/mission'
import type { LiquidationResume, VueLiquidations } from '@/types'

const ONGLETS = [['A_PREPARER', 'À préparer'], ['A_VALIDER', 'À valider'], ['VALIDEE', 'Validées']] as const
const vue = ref<VueLiquidations>('A_PREPARER')
const { lignes, loading, echec, charger } = useListe<LiquidationResume>(() => liquidationsService.list(vue.value), 'Impossible de charger les liquidations.')
watch(vue, charger, { immediate: true })
const vide = computed(() => ({ A_PREPARER: 'Aucun ordre à liquider : ils apparaissent une fois le rapport de mission validé.', A_VALIDER: 'Aucune liquidation à valider.', VALIDEE: 'Aucune liquidation validée.' })[vue.value])
</script>

<template>
  <AppLayout title="Liquidations" subtitle="Indemnités et frais justifiés, moins l’avance : ce qui reste dû">
    <div class="max-w-5xl mx-auto">
      <OngletsFiltre v-model="vue" :onglets="ONGLETS" label="Filtrer les liquidations" />
      <EcranListe :echec="echec" :loading="loading" :vide="!lignes.length" :texte-vide="vide" @recharger="charger">
        <ul class="space-y-3">
          <li v-for="l in lignes" :key="l.ordre_id">
            <router-link :to="`/liquidations/ordres/${l.ordre_id}`" class="block bg-white rounded-2xl border border-gray-100 p-4 hover:border-marque-200 transition-colors">
              <div class="flex flex-wrap items-start justify-between gap-2">
                <p class="min-w-0 font-display font-bold text-gray-800 break-words">{{ l.agent }}</p>
                <p v-if="l.solde != null" class="font-display font-bold whitespace-nowrap" :class="l.solde < 0 ? 'text-red-700' : 'text-gray-900'">{{ l.solde < 0 ? 'Trop-perçu ' : '' }}{{ montantFr(Math.abs(l.solde)) }}</p>
              </div>
              <p class="text-xs text-gray-500 font-body mt-1 break-words">{{ l.reference_om }} · {{ l.objet }} · retour le {{ dateFr(l.date_retour) }}<template v-if="l.preparee_par"> · préparée par {{ l.preparee_par }}</template></p>
            </router-link>
          </li>
        </ul>
      </EcranListe>
    </div>
  </AppLayout>
</template>
