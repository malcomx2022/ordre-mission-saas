<script setup lang="ts">
import AppBadge from '@/components/shared/AppBadge.vue'
import { prixFr } from '@/utils/finance'
import { dateFr } from '@/utils/mission'
import type { EcheanceAbonnement } from '@/types'

defineProps<{ echeances: EcheanceAbonnement[]; devise: string }>()
const STATUTS = { A_REGLER: { variant: 'warning', label: 'À régler' }, REGLEE: { variant: 'success', label: 'Réglée' }, ANNULEE: { variant: 'neutral', label: 'Annulée' } } as const
</script>

<template>
  <ul class="divide-y divide-gray-100">
    <li v-for="e in echeances" :key="e.id" class="py-3 flex flex-wrap items-center justify-between gap-3 text-sm font-body">
      <div class="min-w-0"><p class="text-gray-800">Du {{ dateFr(e.du) }} au {{ dateFr(e.au) }} · {{ prixFr(e.montant, devise) }}</p><p v-if="e.reglee_le" class="text-xs text-gray-500 break-words">Réglée le {{ dateFr(e.reglee_le) }} · {{ e.reference }}</p></div>
      <div class="flex items-center gap-2"><AppBadge :variant="STATUTS[e.statut].variant">{{ STATUTS[e.statut].label }}</AppBadge><slot v-if="e.statut === 'A_REGLER'" :echeance="e" /></div>
    </li>
  </ul>
</template>
