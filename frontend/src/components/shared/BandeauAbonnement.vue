<script setup lang="ts">
/** Rappel aux administrateurs : l'abonnement de l'organisation attend un règlement. */
import { computed } from 'vue'
import { alerteAbonnement } from '@/composables/useApplication'
import { useAuthStore } from '@/stores/auth'
import { dateFr } from '@/utils/mission'

const auth = useAuthStore()
const alerte = computed(() => (alerteAbonnement.value && auth.can('utilisateurs.gerer') ? alerteAbonnement.value : null))
</script>

<template>
  <div v-if="alerte" role="status" class="mb-5 rounded-xl border p-4 text-sm font-body" :class="alerte.etat === 'ECHU' ? 'bg-red-50 border-red-200 text-red-700' : 'bg-gold-50 border-gold-200 text-gold-700'">
    <template v-if="alerte.etat === 'ECHU'">Abonnement échu depuis le {{ dateFr(alerte.fin) }} : aucun nouveau compte ni nouvelle mission. Les dossiers en cours restent ouverts.</template>
    <template v-else>Abonnement couvert jusqu’au {{ dateFr(alerte.fin) }}. Réglez l’échéance avant le {{ dateFr(alerte.limite_grace) }} pour continuer à créer comptes et missions.</template>
    {{ ' ' }}<router-link to="/admin/abonnement" class="font-display font-semibold underline">Voir l’abonnement</router-link>
  </div>
</template>
