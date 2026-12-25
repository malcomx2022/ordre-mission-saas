<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import AppLayout from '@/components/shared/AppLayout.vue'
import DecisionDepense from '@/components/terrain/DecisionDepense.vue'
import DepenseLigne from '@/components/terrain/DepenseLigne.vue'
import EcranListe from '@/components/terrain/EcranListe.vue'
import OngletsFiltre from '@/components/terrain/OngletsFiltre.vue'
import { depensesService } from '@/services/terrain'
import { useListe } from '@/composables/useListe'
import type { DepenseAVerifier, StatutDepense } from '@/types'

const ONGLETS = [['SOUMISE', 'À vérifier'], ['A_AUTORISER', 'Dépassements'], ['ACCEPTEE', 'Retenues'], ['REFUSEE', 'Refusées']] as const
const statut = ref<StatutDepense>('SOUMISE')
const { lignes, loading, echec, charger } = useListe<DepenseAVerifier>(() => depensesService.list(statut.value), 'Impossible de charger les dépenses.')
watch(statut, charger, { immediate: true })
const vide = computed(() => ({ SOUMISE: 'Aucune dépense à vérifier.', A_AUTORISER: 'Aucun dépassement à autoriser.', ACCEPTEE: 'Aucune dépense retenue.', REFUSEE: 'Aucune dépense refusée.' })[statut.value])
</script>

<template>
  <AppLayout title="Dépenses" subtitle="Vérifier les frais réels avant de liquider les ordres">
    <div class="max-w-5xl mx-auto">
      <OngletsFiltre v-model="statut" :onglets="ONGLETS" label="Filtrer les dépenses" />
      <EcranListe :echec="echec" :loading="loading" :vide="!lignes.length" :texte-vide="vide" @recharger="charger">
        <ul class="space-y-3">
          <li v-for="d in lignes" :key="d.id" class="bg-white rounded-2xl border border-gray-100 p-4">
            <p class="text-xs text-gray-500 font-body break-words">{{ d.agent }} · {{ d.reference_om }}</p>
            <router-link :to="`/liquidations/ordres/${d.ordre_id}`" class="min-h-10 inline-flex items-center text-sm font-body text-marque-600 hover:underline break-words">{{ d.objet }}</router-link>
            <DepenseLigne :depense="d" />
            <DecisionDepense :depense="d" @change="charger" />
          </li>
        </ul>
      </EcranListe>
    </div>
  </AppLayout>
</template>
