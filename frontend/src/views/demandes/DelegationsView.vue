<script setup lang="ts">
import { onMounted, ref } from 'vue'
import AppLayout from '@/components/shared/AppLayout.vue'
import AppCard from '@/components/shared/AppCard.vue'
import AppBadge from '@/components/shared/AppBadge.vue'
import AppButton from '@/components/shared/AppButton.vue'
import { demandesService } from '@/services/demandes'
import { getErrorMessage, getValidationErrors } from '@/composables/useApi'
import { useToast } from '@/composables/useToast'
import { CHAMP, ETIQUETTE, aujourdhui, periodeFr } from '@/utils/mission'
import type { Delegation } from '@/types'

const toast = useToast()
const delegations = ref<Delegation[]>([])
const delegataires = ref<{ id: number; nom: string }[]>([])
const loading = ref(true)
const enCours = ref(false)
const erreurs = ref<Record<string, string[]>>({})
const vierge = () => ({ delegataire_id: '' as number | '', du: aujourdhui(), au: '', motif: '' })
const form = ref(vierge())
const ETATS = {
  EN_COURS: ['En cours', 'success'], A_VENIR: ['À venir', 'info'], TERMINEE: ['Terminée', 'neutral'], REVOQUEE: ['Révoquée', 'neutral'],
} as const

async function charger() {
  try {
    const r = await demandesService.delegations()
    delegations.value = r.delegations
    delegataires.value = r.delegataires
  } catch (e) {
    toast.error(getErrorMessage(e, 'Impossible de charger vos délégations.'))
  } finally {
    loading.value = false
  }
}
onMounted(charger)

async function agir(action: () => Promise<void>, message: string) {
  enCours.value = true
  erreurs.value = {}
  try {
    await action()
    toast.success(message)
    await charger()
    return true
  } catch (e) {
    erreurs.value = getValidationErrors(e)
    if (!Object.keys(erreurs.value).length) toast.error(getErrorMessage(e))
    return false
  } finally {
    enCours.value = false
  }
}
async function deleguer() {
  if (await agir(() => demandesService.deleguer({ ...form.value, delegataire_id: Number(form.value.delegataire_id) }), 'Délégation enregistrée.')) form.value = vierge()
}
</script>

<template>
  <AppLayout title="Mes délégations" subtitle="Confier vos approbations pendant une absence">
    <div class="max-w-4xl mx-auto space-y-5">
      <AppCard>
        <h2 class="font-display font-bold text-gray-800">Déléguer</h2>
        <p class="text-xs font-body text-gray-500 mb-4">La personne décide à votre place pendant cette période, sous son nom et avec la mention « par délégation ». Vous gardez votre pouvoir de décision.</p>
        <form class="grid grid-cols-1 sm:grid-cols-2 gap-4" @submit.prevent="deleguer">
          <label class="sm:col-span-2 block"><span :class="ETIQUETTE">À qui *</span>
            <select v-model="form.delegataire_id" required :class="CHAMP" name="delegataire"><option value="" disabled>Choisir…</option><option v-for="p in delegataires" :key="p.id" :value="p.id">{{ p.nom }}</option></select>
            <span v-if="erreurs.delegataire_id" class="text-[11px] text-red-600">{{ erreurs.delegataire_id[0] }}</span>
          </label>
          <label class="block"><span :class="ETIQUETTE">Du *</span><input v-model="form.du" type="date" required :min="aujourdhui()" :class="CHAMP"><span v-if="erreurs.du" class="text-[11px] text-red-600">{{ erreurs.du[0] }}</span></label>
          <label class="block"><span :class="ETIQUETTE">Au *</span><input v-model="form.au" type="date" required :min="form.du" :class="CHAMP"><span v-if="erreurs.au" class="text-[11px] text-red-600">{{ erreurs.au[0] }}</span></label>
          <label class="sm:col-span-2 block"><span :class="ETIQUETTE">Motif *</span><input v-model="form.motif" required minlength="3" maxlength="250" placeholder="Congés, mission…" :class="CHAMP"></label>
          <div class="sm:col-span-2 flex justify-end"><AppButton type="submit" :loading="enCours">Enregistrer</AppButton></div>
        </form>
      </AppCard>
      <AppCard>
        <h2 class="font-display font-bold text-gray-800 mb-3">Délégations données et reçues</h2>
        <p v-if="loading" class="text-sm text-gray-400 font-body">Chargement…</p>
        <p v-else-if="!delegations.length" class="text-sm text-gray-500 font-body">Aucune délégation.</p>
        <ul v-else class="divide-y divide-gray-100">
          <li v-for="d in delegations" :key="d.id" class="py-3 flex flex-wrap items-center justify-between gap-2 text-sm font-body">
            <div class="min-w-0">
              <p class="text-gray-800 break-words">{{ d.donnee ? `À ${d.a}` : `De ${d.de}` }}, {{ periodeFr(d.du, d.au) }}</p>
              <p class="text-xs text-gray-500 break-words">{{ d.motif }}</p>
            </div>
            <div class="flex items-center gap-2">
              <AppBadge :variant="ETATS[d.etat][1]">{{ ETATS[d.etat][0] }}</AppBadge>
              <button v-if="d.donnee && ['EN_COURS', 'A_VENIR'].includes(d.etat)" type="button" class="min-h-10 px-3 rounded-lg text-sm font-display font-semibold text-red-600 hover:bg-red-50" :disabled="enCours" @click="agir(() => demandesService.revoquerDelegation(d.id), 'Délégation révoquée.')">Révoquer</button>
            </div>
          </li>
        </ul>
      </AppCard>
    </div>
  </AppLayout>
</template>
