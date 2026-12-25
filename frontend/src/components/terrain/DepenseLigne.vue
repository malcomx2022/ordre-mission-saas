<script setup lang="ts">
import AppBadge from '@/components/shared/AppBadge.vue'
import { depensesService } from '@/services/terrain'
import { getErrorMessage } from '@/composables/useApi'
import { useToast } from '@/composables/useToast'
import { origineFr, tauxFr } from '@/utils/devise'
import { dateFr, montantFr } from '@/utils/mission'
import { STATUTS_DEPENSE } from '@/utils/terrain'
import type { Depense } from '@/types'

defineProps<{ depense: Depense }>()
const toast = useToast()
async function ouvrir(d: Depense) {
  try { await depensesService.piece(d.id, d.piece!) } catch (e) { toast.error(getErrorMessage(e, 'Téléchargement impossible.')) }
}
</script>

<template>
  <div class="min-w-0 text-sm font-body">
    <div class="flex flex-wrap items-center gap-2">
      <p class="font-display font-semibold text-gray-800 break-words">{{ depense.libelle }}</p>
      <AppBadge :variant="STATUTS_DEPENSE[depense.statut].variant">{{ STATUTS_DEPENSE[depense.statut].label }}</AppBadge>
    </div>
    <p class="text-xs text-gray-500 mt-1 break-words">{{ depense.nature_libelle }} · {{ dateFr(depense.date_depense) }} · saisie par {{ depense.saisie_par }}</p>
    <p class="text-gray-800 mt-1">{{ montantFr(depense.montant) }}<template v-if="depense.statut !== 'SOUMISE' && depense.montant_retenu !== depense.montant">, retenu {{ montantFr(depense.montant_retenu) }}</template></p>
    <p v-if="depense.devise_origine" class="text-xs text-gray-500 mt-1 break-words">{{ origineFr(depense.montant_origine!, depense.devise_origine) }} au cours de {{ tauxFr(depense.taux!) }}<template v-if="depense.taux_date"> du {{ dateFr(depense.taux_date) }}</template> ({{ depense.taux_source }})</p>
    <p v-if="depense.charge" class="text-xs text-gray-600 mt-1 break-words">{{ depense.charge === 'BAILLEUR' ? 'À la charge du bailleur' : 'À la charge de l’organisation' }}<template v-if="depense.charge_motif"> : {{ depense.charge_motif }}</template></p>
    <p v-if="depense.sans_justificatif" class="text-gray-600 mt-1 break-words">Sans pièce : {{ depense.sans_justificatif }}</p>
    <p v-if="depense.motif" class="text-gray-600 mt-1 break-words">{{ depense.verifiee_par }} : « {{ depense.motif }} »</p>
    <p v-if="depense.motif_autorisation" class="text-gray-600 mt-1 break-words">{{ depense.autorisee_par }} : « {{ depense.motif_autorisation }} »</p>
    <button v-if="depense.piece" type="button" class="min-h-10 text-left font-semibold text-marque-600 underline break-all" @click="ouvrir(depense)">{{ depense.piece }}</button>
  </div>
</template>
