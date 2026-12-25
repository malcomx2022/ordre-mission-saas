<script setup lang="ts">
import { ref, watch } from 'vue'
import AppLayout from '@/components/shared/AppLayout.vue'
import { carnetService } from '@/services/carnet'
import { getErrorMessage } from '@/composables/useApi'
import { dateFr } from '@/utils/mission'
import type { CompteRenduResume } from '@/types'

const ONGLETS = [['SOUMIS', 'À valider'], ['A_COMPLETER', 'Renvoyés'], ['VALIDE', 'Validés']] as const
const statut = ref<string>('SOUMIS')
const rapports = ref<CompteRenduResume[]>([])
const loading = ref(true)
const echec = ref('')

async function charger() {
  const demande = statut.value
  loading.value = true
  echec.value = ''
  try {
    const r = await carnetService.comptesRendus(demande)
    if (demande === statut.value) rapports.value = r
  } catch (e) {
    echec.value = getErrorMessage(e, 'Impossible de charger les rapports.')
  } finally {
    if (demande === statut.value) loading.value = false
  }
}
watch(statut, charger, { immediate: true })
</script>

<template>
  <AppLayout title="Rapports de mission" subtitle="Valider le travail rendu ; le paiement suit son propre circuit">
    <div class="flex flex-wrap gap-2 mb-5" role="group" aria-label="Filtrer les rapports">
      <button v-for="[code, label] in ONGLETS" :key="code" type="button" :aria-pressed="statut === code" class="min-h-10 px-4 rounded-xl text-sm font-display font-semibold" :class="statut === code ? 'bg-marque-500 text-white' : 'bg-white border border-gray-200 text-gray-700 hover:bg-gray-50'" @click="statut = code">{{ label }}</button>
    </div>
    <div v-if="echec" class="bg-red-50 border border-red-200 rounded-xl p-4 text-sm text-red-700" role="alert">{{ echec }} <button type="button" class="ml-2 min-h-10 px-2 font-semibold underline" @click="charger">Réessayer</button></div>
    <p v-else-if="loading" class="text-center text-sm text-gray-400 font-body py-10">Chargement…</p>
    <p v-else-if="!rapports.length" class="bg-white rounded-2xl border border-gray-100 text-center text-sm text-gray-500 font-body py-12 px-4">Aucun rapport ici.</p>
    <ul v-else class="space-y-3">
      <li v-for="r in rapports" :key="r.id">
        <router-link :to="`/comptes-rendus/${r.id}`" class="block bg-white rounded-2xl border border-gray-100 p-4 hover:border-marque-200 transition-colors">
          <p class="font-display font-bold text-gray-800 break-words">{{ r.objet }}</p>
          <p class="text-xs text-gray-500 font-body mt-1 break-words">{{ r.auteur }} · {{ r.destination }} · retour le {{ dateFr(r.date_retour) }} · rendu le {{ dateFr(r.soumis_le) }}</p>
        </router-link>
      </li>
    </ul>
  </AppLayout>
</template>
