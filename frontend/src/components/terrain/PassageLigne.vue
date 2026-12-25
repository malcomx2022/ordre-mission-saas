<script setup lang="ts">
/** Un passage et sa justification, lus de la même façon par la personne et par qui constate. */
import AppBadge from '@/components/shared/AppBadge.vue'
import { passagesService } from '@/services/terrain'
import { getErrorMessage } from '@/composables/useApi'
import { enLigne } from '@/composables/useConnexion'
import { useToast } from '@/composables/useToast'
import { dateFr } from '@/utils/mission'
import { METHODES, RESULTATS, SENS, instantFr } from '@/utils/terrain'
import type { Passage } from '@/types'

defineProps<{ passage: Passage }>()
const toast = useToast()
async function ouvrir(p: Passage) {
  try { await passagesService.piece(p.id, p.piece!) } catch (e) { toast.error(getErrorMessage(e, 'Téléchargement impossible.')) }
}
</script>

<template>
  <div class="min-w-0 text-sm font-body">
    <div class="flex flex-wrap items-center gap-2">
      <p class="font-display font-semibold text-gray-800">{{ SENS[passage.sens] }} le {{ dateFr(passage.date) }}</p>
      <AppBadge :variant="RESULTATS[passage.resultat].variant">{{ RESULTATS[passage.resultat].label }}</AppBadge>
    </div>
    <p class="text-xs text-gray-500 mt-1 break-words">{{ METHODES[passage.methode] }}<template v-if="passage.lieu"> · {{ passage.lieu }}</template> · enregistré par {{ passage.enregistre_par }}<template v-if="passage.enregistre_le.slice(0, 10) !== passage.date"> le {{ dateFr(passage.enregistre_le) }}</template></p>
    <p v-if="passage.hors_connexion" class="text-xs text-gold-600 mt-1" data-test="declare-hors-connexion">Déclaré hors connexion le {{ instantFr(passage.declare_le) }}, reçu le {{ instantFr(passage.enregistre_le) }}</p>
    <p class="text-gray-700 mt-1 break-words">{{ passage.explication }}</p>
    <p v-if="passage.note" class="text-gray-600 mt-1 break-words">Note : {{ passage.note }}</p>
    <p v-if="passage.contestation" class="text-gray-600 mt-1 break-words">Contestation : « {{ passage.contestation }} »</p>
    <p v-if="passage.decide_par" class="text-gray-600 mt-1 break-words">{{ passage.decide_par }}<template v-if="passage.motif"> : « {{ passage.motif }} »</template></p>
    <button v-if="passage.piece && enLigne" type="button" class="min-h-10 text-left text-sm font-semibold text-marque-600 underline break-all" @click="ouvrir(passage)">{{ passage.piece }}</button>
  </div>
</template>
