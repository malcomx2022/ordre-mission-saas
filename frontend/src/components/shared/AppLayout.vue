<script setup lang="ts">
import AppSidebar from './AppSidebar.vue'
import AppTopBar from './AppTopBar.vue'
import BandeauAbonnement from './BandeauAbonnement.vue'

defineProps<{
  title: string
  subtitle?: string
}>()
</script>

<template>
  <div class="min-h-screen bg-gray-50">
    <!-- Filet à la couleur de l'organisation -->
    <div class="fixed top-0 left-0 right-0 h-1 z-[60] bg-marque-500" aria-hidden="true"></div>

    <AppSidebar />
    <!-- Sous `lg` le menu est un tiroir : le contenu prend toute la largeur. -->
    <main class="lg:ml-64 pt-1 min-h-screen min-w-0">
      <AppTopBar :title="title" :subtitle="subtitle">
        <template #actions>
          <slot name="header-actions" />
        </template>
      </AppTopBar>
      <div class="p-4 sm:p-6">
        <BandeauAbonnement />
        <slot />
      </div>
    </main>
  </div>
</template>
