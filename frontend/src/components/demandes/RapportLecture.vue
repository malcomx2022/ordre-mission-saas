<script setup lang="ts">
import { periodeFr } from '@/utils/mission'
import { instantFr } from '@/utils/terrain'
import { RUBRIQUES_RAPPORT, type RapportMission } from '@/types'

defineProps<{ rapport: RapportMission }>()
</script>

<template>
  <dl class="space-y-4 text-sm font-body">
    <div v-if="rapport.hors_connexion"><dt class="text-[11px] text-gray-500">Saisie</dt><dd class="text-gray-800">Écrit hors connexion : heure déclarée {{ instantFr(rapport.declare_le) }}</dd></div>
    <div v-if="rapport.depart_reel && rapport.retour_reel"><dt class="text-[11px] text-gray-500">Dates réelles</dt><dd class="text-gray-800">{{ periodeFr(rapport.depart_reel, rapport.retour_reel) }}</dd></div>
    <div v-for="(titre, champ) in RUBRIQUES_RAPPORT" :key="champ">
      <dt class="text-[11px] text-gray-500">{{ titre }}</dt>
      <dd class="text-gray-800 whitespace-pre-line break-words">{{ rapport[champ] || '—' }}</dd>
    </div>
  </dl>
</template>
