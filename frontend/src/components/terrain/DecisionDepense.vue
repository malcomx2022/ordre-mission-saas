<script setup lang="ts">
/** Vérifier une dépense (comptabilité), ou autoriser un dépassement du budget approuvé (direction). */
import { computed, ref } from 'vue'
import AppButton from '@/components/shared/AppButton.vue'
import DialogueMotif from './DialogueMotif.vue'
import { depensesService } from '@/services/terrain'
import { useActions } from '@/composables/useActions'
import { useAuth } from '@/composables/useAuth'
import { CHAMP, ETIQUETTE, montantFr } from '@/utils/mission'
import { enDevise } from '@/composables/usePays'
import type { Depense } from '@/types'

const props = defineProps<{ depense: Depense; ferme?: boolean; bailleur?: string }>()
const emit = defineEmits<{ change: [] }>()
const { can } = useAuth()
const { enCours, erreurs, agir, toast } = useActions()
const aVerifier = computed(() => !props.ferme && props.depense.statut !== 'A_AUTORISER' && can('depenses.verifier'))
const aAutoriser = computed(() => !props.ferme && props.depense.statut === 'A_AUTORISER' && can('liquidations.valider'))

const choix = ref<'RETENIR' | 'REFUSER' | 'ACCORDER' | 'REJETER' | null>(null)
const retenu = ref(0)
const horsBailleur = ref('')
const ecarter = ref(false)
function ouvrir(c: NonNullable<typeof choix.value>) {
  erreurs.value = {}
  retenu.value = props.depense.montant_retenu || props.depense.montant
  horsBailleur.value = ''
  ecarter.value = false
  choix.value = c
}
const TEXTES = {
  RETENIR: { titre: 'Retenir cette dépense', question: 'Motif, si une partie n’est pas retenue', action: 'Retenir' },
  REFUSER: { titre: 'Refuser cette dépense', question: 'Pourquoi elle n’est pas retenue', action: 'Refuser' },
  ACCORDER: { titre: 'Autoriser le dépassement', question: 'Votre motif', action: 'Autoriser' },
  REJETER: { titre: 'Refuser le dépassement', question: 'Votre motif', action: 'Refuser' },
}
async function envoyer(motif: string) {
  const c = choix.value!
  const { id } = props.depense
  const ok = await agir('decision', async () => {
    if (c === 'ACCORDER' || c === 'REJETER') {
      await depensesService.autoriser(id, { accorde: c === 'ACCORDER', motif })
      toast.success('Décision enregistrée.')
      return
    }
    const statut = await depensesService.verifier(id, { accepte: c === 'RETENIR', montant_retenu: c === 'RETENIR' ? retenu.value : null, motif: motif || null, hors_bailleur: c === 'RETENIR' && ecarter.value ? horsBailleur.value.trim() : null })
    if (statut === 'A_AUTORISER') toast.warning('Le budget approuvé est dépassé : la direction doit autoriser cette dépense.')
    else toast.success('Décision enregistrée.')
  })
  if (ok) {
    choix.value = null
    emit('change')
  }
}
</script>

<template>
  <div v-if="aVerifier || aAutoriser" class="mt-3 flex flex-wrap gap-2">
    <template v-if="aVerifier">
      <AppButton type="button" size="sm" :variant="depense.statut === 'SOUMISE' ? 'primary' : 'outline'" @click="ouvrir('RETENIR')">{{ depense.statut === 'SOUMISE' ? 'Retenir' : 'Revoir le montant' }}</AppButton>
      <AppButton v-if="depense.statut !== 'REFUSEE'" type="button" size="sm" variant="outline" @click="ouvrir('REFUSER')">Refuser</AppButton>
    </template>
    <template v-else>
      <AppButton type="button" size="sm" @click="ouvrir('ACCORDER')">Autoriser</AppButton>
      <AppButton type="button" size="sm" variant="outline" @click="ouvrir('REJETER')">Refuser</AppButton>
    </template>
    <DialogueMotif :show="!!choix" v-bind="TEXTES[choix ?? 'RETENIR']" :facultatif="choix === 'RETENIR'" :danger="choix === 'REFUSER' || choix === 'REJETER'" :en-cours="enCours === 'decision'" :erreurs="erreurs" @close="choix = null" @envoyer="envoyer">
      <p class="text-sm font-body text-gray-700 break-words">{{ depense.libelle }} : {{ montantFr(depense.montant) }} déclarés.</p>
      <label v-if="choix === 'RETENIR'" class="block"><span :class="ETIQUETTE">Montant retenu {{ enDevise }} *</span><input v-model.number="retenu" type="number" inputmode="numeric" min="1" :max="depense.montant" step="1" required :class="CHAMP" name="montant_retenu"></label>
      <template v-if="choix === 'RETENIR' && bailleur">
        <label class="min-h-10 flex items-center gap-2 text-sm font-body text-gray-700"><input v-model="ecarter" type="checkbox" name="ecarter" class="w-4 h-4 rounded border-gray-300 text-marque-500"> Ne pas l’imputer à {{ bailleur }}</label>
        <label v-if="ecarter" class="block"><span :class="ETIQUETTE">Pourquoi *</span><input v-model="horsBailleur" required minlength="5" maxlength="500" :class="CHAMP" name="hors_bailleur"></label>
      </template>
    </DialogueMotif>
  </div>
</template>
