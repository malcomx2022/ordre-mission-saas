<script setup lang="ts">
import AppLogo from '@/components/shared/AppLogo.vue'

defineProps<{ titre: string; large?: boolean }>()
</script>

<template>
  <div class="font-body min-h-screen bg-marque-800 bg-pattern flex items-center justify-center p-4">
    <div class="fixed top-0 left-0 right-0 h-1.5 z-50 bg-marque-400"></div>
    <main class="w-full py-6" :class="large ? 'max-w-2xl' : 'max-w-md'">
      <div class="flex justify-center mb-6"><div class="bg-white rounded-2xl shadow-xl px-8 py-5"><AppLogo size="lg" /></div></div>
      <div class="bg-white rounded-2xl shadow-2xl p-6 sm:p-8">
        <h1 class="text-lg font-display font-bold text-gray-800 mb-4 break-words">{{ titre }}</h1>
        <slot />
      </div>
    </main>
  </div>
</template>
