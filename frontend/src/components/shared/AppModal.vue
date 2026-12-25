<script setup lang="ts">
import { onUnmounted, useId, watch } from 'vue'

const props = defineProps<{
  show: boolean
  title: string
  size?: 'sm' | 'md' | 'lg'
}>()

const emit = defineEmits<{
  close: []
}>()

const idTitre = `modale-${useId()}`

// Échap ferme la fenêtre, comme le clic sur le fond.
function surTouche(e: KeyboardEvent) {
  if (e.key === 'Escape') emit('close')
}
watch(
  () => props.show,
  (visible) => {
    if (visible) document.addEventListener('keydown', surTouche)
    else document.removeEventListener('keydown', surTouche)
  },
  { immediate: true },
)
onUnmounted(() => document.removeEventListener('keydown', surTouche))
</script>

<template>
  <Teleport to="body">
    <Transition name="modal">
      <div v-if="show" class="fixed inset-0 z-50 flex items-center justify-center p-3 sm:p-4" @click.self="emit('close')">
        <div class="fixed inset-0 bg-black/50" />
        <!-- Hauteur bornée à l'écran : l'en-tête et le pied restent visibles, le corps défile. -->
        <div
          role="dialog"
          aria-modal="true"
          :aria-labelledby="idTitre"
          class="panneau relative bg-white rounded-2xl shadow-2xl w-full flex flex-col"
          :class="size === 'lg' ? 'max-w-2xl' : size === 'sm' ? 'max-w-sm' : 'max-w-md'"
        >
          <div class="shrink-0 flex items-center justify-between gap-3 px-4 py-3 sm:px-6 sm:py-4 border-b border-gray-100">
            <h3 :id="idTitre" class="font-display font-bold text-gray-800">{{ title }}</h3>
            <button type="button" class="shrink-0 -mr-2 w-9 h-9 rounded-lg flex items-center justify-center text-gray-400 hover:text-gray-600 hover:bg-gray-100" aria-label="Fermer" @click="emit('close')">
              <svg class="w-5 h-5" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg>
            </button>
          </div>
          <div class="flex-1 min-h-0 overflow-y-auto overscroll-contain px-4 py-4 sm:px-6">
            <slot />
          </div>
          <div v-if="$slots.footer" class="shrink-0 px-4 py-3 sm:px-6 sm:py-4 border-t border-gray-100 flex flex-wrap justify-end gap-3">
            <slot name="footer" />
          </div>
        </div>
      </div>
    </Transition>
  </Teleport>
</template>

<style scoped>
/* `dvh` suit la barre d'adresse mobile ; `vh` en repli pour les navigateurs anciens. */
.panneau {
  max-height: calc(100vh - 1.5rem);
  max-height: calc(100dvh - 1.5rem);
}
@media (min-width: 640px) {
  .panneau {
    max-height: calc(100vh - 2rem);
    max-height: calc(100dvh - 2rem);
  }
}
.modal-enter-active, .modal-leave-active { transition: opacity .2s ease; }
.modal-enter-from, .modal-leave-to { opacity: 0; }
</style>
