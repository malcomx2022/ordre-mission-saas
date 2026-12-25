<script setup lang="ts">
import AppButton from '@/components/shared/AppButton.vue'
import { instantFr } from '@/utils/terrain'
import type { CodeTerrain } from '@/types'

defineProps<{ code: CodeTerrain; retrait?: boolean }>()
const emit = defineEmits<{ retirer: [] }>()
</script>

<template>
  <figure class="bg-white rounded-2xl border border-gray-100 p-4 text-center">
    <img :src="code.qr" :alt="`QR code de passage, ${code.lieu}`" class="w-48 h-48 mx-auto" :class="code.actif ? '' : 'opacity-30'">
    <figcaption class="font-body text-sm">
      <p class="font-mono font-bold text-lg tracking-wider text-gray-900">{{ code.code }}</p>
      <p class="text-gray-800 break-words">{{ code.lieu }}</p>
      <p class="text-xs text-gray-500">{{ code.actif ? `Jusqu’au ${instantFr(code.expire_le)}` : 'Ne sert plus' }}</p>
    </figcaption>
    <AppButton v-if="code.actif" type="button" size="sm" variant="ghost" class="mt-2 !text-red-600" :loading="retrait" @click="emit('retirer')">Retirer</AppButton>
  </figure>
</template>
