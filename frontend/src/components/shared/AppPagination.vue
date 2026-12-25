<script setup lang="ts">
import { computed } from 'vue'

const props = defineProps<{
  currentPage: number
  lastPage: number
  total: number
}>()

const emit = defineEmits<{
  'page-change': [page: number]
}>()

const pages = computed(() => {
  const p: number[] = []
  const start = Math.max(1, props.currentPage - 2)
  const end = Math.min(props.lastPage, props.currentPage + 2)
  for (let i = start; i <= end; i++) p.push(i)
  return p
})
</script>

<template>
  <!-- Mobile : « Préc. · page x / y · Suiv. » ; numéros de page dès `sm`. -->
  <nav
    class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 px-4 py-3 sm:px-6 sm:py-4 border-t border-gray-100"
    aria-label="Pagination"
  >
    <p class="text-sm text-gray-500 font-body">{{ total }} résultat(s)</p>
    <div class="flex items-center gap-1">
      <button
        type="button"
        :disabled="currentPage <= 1"
        class="px-3 h-10 lg:h-9 rounded-lg text-sm font-display disabled:opacity-40"
        @click="emit('page-change', currentPage - 1)"
      >
        Préc.
      </button>
      <span class="sm:hidden px-2 text-sm font-display text-gray-600" data-test="page-courante">
        {{ currentPage }} / {{ Math.max(lastPage, 1) }}
      </span>
      <button
        v-for="page in pages"
        :key="page"
        type="button"
        class="hidden sm:inline-flex items-center justify-center w-10 h-10 lg:w-9 lg:h-9 rounded-lg text-sm font-display"
        :class="page === currentPage ? 'bg-marque-500 text-white' : 'text-gray-600 hover:bg-gray-100'"
        :aria-current="page === currentPage ? 'page' : undefined"
        @click="emit('page-change', page)"
      >
        {{ page }}
      </button>
      <button
        type="button"
        :disabled="currentPage >= lastPage"
        class="px-3 h-10 lg:h-9 rounded-lg text-sm font-display disabled:opacity-40"
        @click="emit('page-change', currentPage + 1)"
      >
        Suiv.
      </button>
    </div>
  </nav>
</template>
