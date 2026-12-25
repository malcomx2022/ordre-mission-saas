<script setup lang="ts">
import { onUnmounted } from 'vue'
import { LANGUES, langue, suivreLangue, t } from '@/utils/langue'

onUnmounted(suivreLangue())
</script>

<template>
  <label class="mb-4 flex items-center justify-end gap-2 text-xs font-body text-gray-500">{{ t('Langue') }}
    <select v-model="langue" name="langue" class="min-h-10 px-3 rounded-lg border border-gray-200 bg-white text-sm text-gray-800"><option v-for="(nom, code) in LANGUES" :key="code" :value="code" :lang="code">{{ nom }}</option></select>
  </label>
</template>
