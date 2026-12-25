<script setup lang="ts">
/** Lien d'accueil : affiché une seule fois, à copier ou à envoyer par la messagerie du terminal. */
import AppButton from '@/components/shared/AppButton.vue'
import { useToast } from '@/composables/useToast'
import { CHAMP } from '@/utils/mission'
import { instantFr } from '@/utils/terrain'

const props = defineProps<{ lien: string; expire: string }>()
const toast = useToast()
const partageable = typeof navigator !== 'undefined' && typeof navigator.share === 'function'

async function copier() {
  try {
    await navigator.clipboard.writeText(props.lien)
    toast.success('Lien copié.')
  } catch {
    toast.warning('Copie impossible : sélectionnez le lien puis copiez-le.')
  }
}
// Partage abandonné par la personne : rien à signaler.
const partager = () => navigator.share({ title: 'Attestation de passage', text: 'Merci d’attester le passage de la mission :', url: props.lien }).catch(() => {})
</script>

<template>
  <div class="rounded-xl bg-marque-50 border border-marque-200 p-4" role="status" data-test="lien-accueil">
    <p class="text-sm font-body text-gray-700"><strong class="font-display">Lien prêt.</strong> Remettez-le à la personne qui vous reçoit. Il vaut jusqu’au {{ instantFr(expire) }} et ne s’affichera plus ensuite.</p>
    <input :value="lien" readonly :class="CHAMP" class="mt-3" aria-label="Lien d’accueil" @focus="($event.target as HTMLInputElement).select()">
    <div class="mt-3 flex flex-wrap gap-2">
      <AppButton type="button" size="sm" @click="copier">Copier</AppButton>
      <AppButton v-if="partageable" type="button" size="sm" variant="outline" @click="partager">Envoyer</AppButton>
    </div>
  </div>
</template>
