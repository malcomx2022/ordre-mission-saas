<script setup lang="ts">
import { ref } from 'vue'
import AppButton from '@/components/shared/AppButton.vue'
import { useInstallation } from '@/composables/useInstallation'

const props = defineProps<{ masquable?: boolean }>()
const { installer, ios, proposable } = useInstallation()

const CLE = 'installation_masquee'
const masquee = ref(!!props.masquable && localStorage.getItem(CLE) === '1')
function masquer() {
  masquee.value = true
  localStorage.setItem(CLE, '1')
}
</script>

<template>
  <div v-if="proposable && !masquee" class="bg-marque-50 border border-marque-200 rounded-2xl p-4 flex flex-wrap items-center justify-between gap-3" data-test="installer">
    <p class="flex-1 min-w-[14rem] text-sm font-body text-gray-700">
      <strong class="font-display">Installer l’application.</strong>
      <template v-if="ios"> Dans Safari, touchez Partager, puis « Sur l’écran d’accueil ».</template>
      <template v-else> Votre carnet s’ouvre d’un geste, même sans réseau.</template>
    </p>
    <div class="flex gap-2">
      <AppButton v-if="masquable" size="sm" variant="ghost" @click="masquer">Plus tard</AppButton>
      <AppButton v-if="!ios" size="sm" @click="installer">Installer</AppButton>
    </div>
  </div>
</template>
