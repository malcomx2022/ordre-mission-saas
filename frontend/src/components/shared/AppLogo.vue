<script setup lang="ts">
import { computed } from 'vue'
import { organisation } from '@/composables/useApplication'

/**
 * Marque affichée : le nom de l'organisation connectée, sinon celui du produit
 * (connexion, portail). Dessinée en SVG à la couleur de l'organisation.
 */
const props = defineProps<{
  size?: 'sm' | 'md' | 'lg' | 'xl'
}>()

const PRODUIT = 'Ordres de mission'

const titre = computed(() => organisation.value?.sigle || organisation.value?.nom || PRODUIT)
const sousTitre = computed(() => (organisation.value ? PRODUIT : 'Missions et paiements'))

const icone = computed(() => ({ sm: 'w-8 h-8', md: 'w-10 h-10', lg: 'w-12 h-12', xl: 'w-16 h-16' }[props.size ?? 'md']))
const texte = computed(() => ({ sm: 'text-sm', md: 'text-sm', lg: 'text-lg', xl: 'text-2xl' }[props.size ?? 'md']))
</script>

<template>
  <div class="flex items-center gap-3 min-w-0 select-none">
    <svg :class="icone" class="shrink-0" viewBox="0 0 64 64" fill="none" aria-hidden="true">
      <rect width="64" height="64" rx="14" fill="rgb(var(--marque-500))"/>
      <path d="M19 13h18l9 9v29H19z" fill="#fff"/>
      <path d="M37 13v9h9" fill="none" stroke="rgb(var(--marque-300))" stroke-width="3" stroke-linejoin="round"/>
      <path d="m25 36 5.5 5.5L41 31" stroke="rgb(var(--marque-500))" stroke-width="4.5" stroke-linecap="round" stroke-linejoin="round"/>
    </svg>
    <div class="min-w-0">
      <p class="font-display font-bold text-gray-900 leading-tight break-words" :class="texte" :title="organisation?.nom">{{ titre }}</p>
      <p class="font-body text-[11px] text-gray-500 leading-tight">{{ sousTitre }}</p>
    </div>
  </div>
</template>
