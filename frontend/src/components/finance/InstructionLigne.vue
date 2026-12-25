<script setup lang="ts">
/** Un paiement confié au prestataire : son état, son journal, et ce qu'une personne peut encore faire. */
import { ref } from 'vue'
import AppBadge from '@/components/shared/AppBadge.vue'
import AppButton from '@/components/shared/AppButton.vue'
import DialogueMotif from '@/components/terrain/DialogueMotif.vue'
import OperateurBadge from '@/components/paiements/OperateurBadge.vue'
import { prestatairesService } from '@/services/finance'
import { useActions } from '@/composables/useActions'
import { useAuth } from '@/composables/useAuth'
import { STATUTS_INSTRUCTION, enSuspens, heureFr } from '@/utils/finance'
import { montantFr } from '@/utils/mission'
import type { InstructionPaiement } from '@/types'

const props = defineProps<{ i: InstructionPaiement; lien?: boolean }>()
const emit = defineEmits<{ change: [] }>()
const { can } = useAuth()
const { enCours, erreurs, agir, toast } = useActions()
const abandon = ref(false)
const SOURCES = { ENVOI: 'Envoi', CONSULTATION: 'Consultation', NOTIFICATION: 'Notification du prestataire', DECISION: 'Décision' }

async function actualiser() {
  if (await agir('actualiser', () => prestatairesService.actualiser(props.i.id), 'État relu chez le prestataire.')) emit('change')
}
async function abandonner(motif: string) {
  let message = ''
  if (await agir('abandonner', async () => { message = await prestatairesService.abandonner(props.i.id, motif) })) {
    abandon.value = false
    toast.success(message)
    emit('change')
  }
}
</script>

<template>
  <li class="bg-white rounded-2xl border border-gray-100 p-4 text-sm font-body">
    <div class="flex flex-wrap items-start justify-between gap-3">
      <div class="min-w-0">
        <p class="font-display font-bold text-gray-800 break-words">{{ i.beneficiaire }} · {{ montantFr(i.montant) }}</p>
        <p class="text-xs text-gray-500 mt-1 break-words"><OperateurBadge :operateur="i.operateur" /> {{ i.telephone }} · {{ i.reference_om }}<template v-if="lien && i.mission"> · {{ i.mission }}</template></p>
      </div>
      <AppBadge :variant="STATUTS_INSTRUCTION[i.statut].variant">{{ STATUTS_INSTRUCTION[i.statut].label }}</AppBadge>
    </div>
    <p v-if="i.alerte" class="mt-3 rounded-xl bg-red-50 border border-red-200 text-red-700 p-3" role="alert">{{ i.alerte }}</p>
    <p v-if="i.motif" class="mt-2 text-gray-600 break-words">{{ i.motif }}</p>
    <p v-if="i.reference_operateur" class="mt-2 text-xs text-gray-500 break-all">Référence de l’opérateur : {{ i.reference_operateur }}</p>
    <div class="flex flex-wrap items-center gap-2 mt-3">
      <template v-if="can('paiements.transmettre') && enSuspens(i.statut)">
        <AppButton size="sm" variant="outline" type="button" :loading="enCours === 'actualiser'" @click="actualiser">Relire l’état</AppButton>
        <AppButton v-if="i.abandon_possible" size="sm" variant="ghost" type="button" @click="abandon = true">Abandonner</AppButton>
      </template>
      <router-link v-if="lien" :to="`/paiements/lots/${i.lot_id}/transmission`" class="min-h-10 inline-flex items-center px-3 text-xs font-display font-semibold text-marque-600 hover:underline">Voir le lot</router-link>
    </div>
    <details class="mt-2">
      <summary class="min-h-10 flex items-center cursor-pointer text-xs font-display font-semibold text-gray-600">Journal ({{ i.journal.length }})</summary>
      <ol class="space-y-2 border-l-2 border-gray-100 pl-4">
        <li v-for="(e, n) in i.journal" :key="n" class="text-xs text-gray-600 break-words">
          <span class="text-gray-500">{{ heureFr(e.le) }}</span> · {{ SOURCES[e.source] }}<template v-if="e.par"> · {{ e.par }}</template>
          <template v-if="e.statut"> → {{ STATUTS_INSTRUCTION[e.statut].label }}</template>
          <span v-if="e.detail" class="block text-gray-500">{{ e.detail }}</span>
        </li>
      </ol>
      <p class="mt-2 text-[11px] text-gray-500 break-all">Référence envoyée : {{ i.reference }}</p>
    </details>
    <DialogueMotif :show="abandon" titre="Abandonner ce paiement" question="Pourquoi l’abandonner ?" action="Abandonner" danger :en-cours="enCours === 'abandonner'" :erreurs="erreurs" @close="abandon = false" @envoyer="abandonner">
      <p class="text-sm font-body text-gray-700">L’application interroge d’abord le prestataire. Si l’argent est parti, le paiement est enregistré comme payé ; sinon il redevient à payer.</p>
    </DialogueMotif>
  </li>
</template>
