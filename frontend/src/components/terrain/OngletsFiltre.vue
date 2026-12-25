<script setup lang="ts" generic="T extends string">
defineProps<{ onglets: readonly (readonly [T, string])[]; label: string }>()
const actif = defineModel<T>({ required: true })
</script>

<template>
  <div class="flex flex-wrap gap-2 mb-5" role="group" :aria-label="label">
    <button v-for="[code, texte] in onglets" :key="code" type="button" :aria-pressed="actif === code" class="min-h-10 px-4 rounded-xl text-sm font-display font-semibold" :class="actif === code ? 'bg-marque-500 text-white' : 'bg-white border border-gray-200 text-gray-700 hover:bg-gray-50'" @click="actif = code">{{ texte }}</button>
  </div>
</template>
