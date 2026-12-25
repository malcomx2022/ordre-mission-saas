<script setup lang="ts">
import { onMounted, ref } from 'vue'
import AppLayout from '@/components/shared/AppLayout.vue'
import { plateformeService, type LigneJournal } from '@/services/plateforme'
import { getErrorMessage } from '@/composables/useApi'

const lignes = ref<LigneJournal[]>([])
const loading = ref(true)
const echec = ref('')

const LIBELLES: Record<string, string> = {
  LOGIN: 'Connexion',
  LOGIN_ECHEC: 'Connexion refusée',
  PWD_CHANGE: 'Mot de passe changé',
  PWD_RESET: 'Mot de passe réinitialisé',
  MFA_ACTIVATION: 'Double authentification activée',
  CREATE_ORGANISATION: 'Organisation créée',
  SUSPENDRE_ORGANISATION: 'Organisation suspendue',
  REACTIVER_ORGANISATION: 'Organisation réactivée',
  BACKUP_DATABASE: 'Sauvegarde créée',
  BACKUP_RESTORE: 'Base restaurée',
}

function detail(d: LigneJournal['donnees']): string {
  return Object.entries(d ?? {}).filter(([, v]) => v !== null && typeof v !== 'object').map(([k, v]) => `${k} : ${v}`).join(' · ')
}

async function charger() {
  echec.value = ''
  try {
    lignes.value = await plateformeService.journal()
  } catch (e) {
    echec.value = getErrorMessage(e, 'Impossible de charger le journal.')
  } finally {
    loading.value = false
  }
}
onMounted(charger)
</script>

<template>
  <AppLayout title="Journal de l'exploitant" subtitle="Les 100 dernières actions menées sur la plateforme">
    <div v-if="echec" class="bg-red-50 border border-red-200 rounded-xl p-4 mb-6 text-sm text-red-700" role="alert">{{ echec }}</div>
    <div class="bg-white rounded-2xl border border-gray-100 overflow-hidden">
      <p v-if="loading" class="p-8 text-center text-sm text-gray-400">Chargement…</p>
      <p v-else-if="!lignes.length && !echec" class="p-8 text-center text-sm text-gray-500">Aucune action enregistrée.</p>
      <ul v-else class="divide-y divide-gray-50">
        <li v-for="l in lignes" :key="l.id" class="px-5 py-3.5 flex flex-col sm:flex-row sm:items-baseline gap-1 sm:gap-4">
          <time class="shrink-0 sm:w-40 text-xs text-gray-500">{{ l.le ? new Date(l.le).toLocaleString('fr-FR') : '—' }}</time>
          <div class="min-w-0">
            <p class="text-sm font-display font-semibold text-gray-800">{{ LIBELLES[l.action] ?? l.action }}</p>
            <p class="text-xs text-gray-500 break-words">{{ l.par ?? 'Système' }}<template v-if="detail(l.donnees)"> — {{ detail(l.donnees) }}</template></p>
          </div>
        </li>
      </ul>
    </div>
  </AppLayout>
</template>
