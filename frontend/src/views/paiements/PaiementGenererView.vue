<script setup lang="ts">
import { computed } from 'vue'
import { useRoute } from 'vue-router'
import AppLayout from '@/components/shared/AppLayout.vue'
import PaiementGeneration from '@/components/paiements/PaiementGeneration.vue'

const route = useRoute()
const operateur = computed(() => (typeof route.query.operateur === 'string' ? route.query.operateur : undefined))
</script>

<template>
  <AppLayout title="Fichier de paiement" subtitle="Sélection → aperçu → génération → confirmation">
    <div class="max-w-4xl mx-auto">
      <PaiementGeneration :key="operateur" :operateur-initial="operateur" />
    </div>
  </AppLayout>
</template>
