<script setup lang="ts">
import AppAlert from '@/components/shared/AppAlert.vue'
import { periodeFr } from '@/utils/mission'
import type { Chevauchement } from '@/types'

defineProps<{ alertes: Chevauchement[] }>()
</script>

<template>
  <AppAlert v-if="alertes.length" type="warning" data-test="chevauchement">
    <p class="font-semibold mb-1">{{ alertes.length > 1 ? 'Des personnes sont déjà prises à ces dates' : 'Une personne est déjà prise à ces dates' }}</p>
    <ul class="space-y-1">
      <li v-for="(a, i) in alertes" :key="i" class="break-words">
        <strong>{{ a.agent }}</strong> : {{ a.nature === 'MISSION' ? 'en mission' : 'demande en cours' }} {{ periodeFr(a.du, a.au) }}
        <template v-if="a.destination"> à {{ a.destination }}</template><template v-if="a.reference"> ({{ a.reference }})</template>,
        {{ a.jours_communs }} jour{{ a.jours_communs > 1 ? 's' : '' }} en commun.
      </li>
    </ul>
    <p class="mt-1">Ce rappel ne bloque pas l’envoi.</p>
  </AppAlert>
</template>
