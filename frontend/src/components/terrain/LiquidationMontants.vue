<script setup lang="ts">
/** Le calcul en clair : ce qui est dû, ce qui est déjà versé, ce qui reste. */
import { montantFr } from '@/utils/mission'

defineProps<{ compte: { indemnites: number; frais: number; total: number; avance: number; solde: number } }>()
</script>

<template>
  <dl class="text-sm font-body divide-y divide-gray-100 [&>div]:flex [&>div]:justify-between [&>div]:gap-4 [&>div]:py-2 [&_dd]:text-right [&_dd]:whitespace-nowrap">
    <div><dt class="text-gray-600">Indemnités</dt><dd>{{ montantFr(compte.indemnites) }}</dd></div>
    <div><dt class="text-gray-600">Frais justifiés</dt><dd>{{ montantFr(compte.frais) }}</dd></div>
    <div class="font-semibold"><dt>Total dû</dt><dd>{{ montantFr(compte.total) }}</dd></div>
    <div><dt class="text-gray-600">Avance versée</dt><dd>− {{ montantFr(compte.avance) }}</dd></div>
    <div class="font-display font-bold text-base" :class="compte.solde < 0 ? 'text-red-700' : 'text-gray-900'"><dt>{{ compte.solde < 0 ? 'Trop-perçu à rendre' : 'Reste à verser' }}</dt><dd>{{ montantFr(Math.abs(compte.solde)) }}</dd></div>
  </dl>
</template>
