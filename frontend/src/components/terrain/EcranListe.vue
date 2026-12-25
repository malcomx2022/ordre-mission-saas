<script setup lang="ts">
/** États communs d'une liste : échec, chargement, vide. */
defineProps<{ echec: string; loading: boolean; vide: boolean; texteVide: string }>()
const emit = defineEmits<{ recharger: [] }>()
</script>

<template>
  <div v-if="echec" class="bg-red-50 border border-red-200 rounded-xl p-4 text-sm text-red-700" role="alert">{{ echec }} <button type="button" class="ml-2 min-h-10 px-2 font-semibold underline" @click="emit('recharger')">Réessayer</button></div>
  <p v-else-if="loading" class="text-center text-sm text-gray-400 font-body py-10">Chargement…</p>
  <p v-else-if="vide" class="bg-white rounded-2xl border border-gray-100 text-center text-sm text-gray-500 font-body py-12 px-4">{{ texteVide }}</p>
  <slot v-else />
</template>
