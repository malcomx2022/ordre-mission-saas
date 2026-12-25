<script setup lang="ts">
import { operateurLabel, teinteOperateur } from '@/composables/usePays'
import type { Operateur } from '@/types'

defineProps<{ operateur: Operateur }>()
</script>

<template>
  <span class="inline-block px-2.5 py-1 rounded-lg text-[11px] font-body font-semibold" :class="teinteOperateur(operateur)">{{ operateurLabel(operateur) }}</span>
</template>
