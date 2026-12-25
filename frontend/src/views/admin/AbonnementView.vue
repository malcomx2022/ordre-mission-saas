<script setup lang="ts">
import { onMounted, ref } from 'vue'
import AppLayout from '@/components/shared/AppLayout.vue'
import AppBadge from '@/components/shared/AppBadge.vue'
import AppCard from '@/components/shared/AppCard.vue'
import EcheancesListe from '@/components/finance/EcheancesListe.vue'
import EcranListe from '@/components/terrain/EcranListe.vue'
import { abonnementsService } from '@/services/finance'
import { getErrorMessage } from '@/composables/useApi'
import { ETATS_ABONNEMENT, cadence, limite, prixFr } from '@/utils/finance'
import { dateFr } from '@/utils/mission'
import type { MonAbonnement } from '@/types'

const etat = ref<MonAbonnement | null>(null)
const loading = ref(true)
const echec = ref('')
const MODULES = [['PAIEMENT_PRESTATAIRE', 'Paiement par un prestataire'], ['EXPORT_COMPTABLE', 'Export comptable']] as const
async function charger() {
  echec.value = ''
  try {
    etat.value = await abonnementsService.mien()
  } catch (e) {
    echec.value = getErrorMessage(e, 'Impossible de charger l’abonnement.')
  } finally {
    loading.value = false
  }
}
onMounted(charger)
</script>

<template>
  <AppLayout title="Abonnement" subtitle="Offre de votre organisation">
    <div class="max-w-4xl mx-auto space-y-5">
      <EcranListe :echec="echec" :loading="loading" :vide="!etat?.abonnement" texte-vide="Aucun abonnement enregistré : votre organisation utilise la plateforme sans limite d’offre." @recharger="charger">
        <template v-if="etat?.abonnement">
          <AppCard>
            <div class="flex flex-wrap items-start justify-between gap-3">
              <div><h2 class="text-lg font-display font-bold text-gray-800">{{ etat.abonnement.offre }}</h2><p class="text-sm font-body text-gray-600">{{ prixFr(etat.abonnement.prix, etat.abonnement.devise) }} {{ cadence(etat.abonnement.periodicite) }}<template v-if="etat.abonnement.statut === 'ESSAI'"> · période d’essai</template></p></div>
              <AppBadge :variant="ETATS_ABONNEMENT[etat.abonnement.etat].variant">{{ ETATS_ABONNEMENT[etat.abonnement.etat].label }}</AppBadge>
            </div>
            <dl class="mt-5 grid grid-cols-1 sm:grid-cols-3 gap-4 text-sm font-body">
              <div><dt class="text-xs text-gray-500">Couvert jusqu’au</dt><dd class="font-display font-semibold text-gray-800">{{ dateFr(etat.abonnement.fin) }}</dd></div>
              <div><dt class="text-xs text-gray-500">Comptes actifs</dt><dd class="font-display font-semibold text-gray-800">{{ etat.usage.utilisateurs }} / {{ limite(etat.abonnement.max_utilisateurs) }}</dd></div>
              <div><dt class="text-xs text-gray-500">Missions créées ce mois-ci</dt><dd class="font-display font-semibold text-gray-800">{{ etat.usage.missions }} / {{ limite(etat.abonnement.max_missions) }}</dd></div>
            </dl>
            <ul class="mt-5 space-y-1 text-sm font-body text-gray-700"><li v-for="[code, nom] in MODULES" :key="code">{{ nom }} : {{ etat.abonnement.modules.includes(code) ? 'compris' : 'non compris' }}</li></ul>
          </AppCard>
          <AppCard>
            <h2 class="font-display font-bold text-gray-800">Échéances</h2>
            <p class="text-sm font-body text-gray-600 mt-1">Réglez auprès de l’exploitant de la plateforme, qui enregistre votre règlement ici. Ce suivi n’est pas une facture.</p>
            <EcheancesListe class="mt-2" :echeances="etat.abonnement.echeances" :devise="etat.abonnement.devise" />
          </AppCard>
        </template>
      </EcranListe>
    </div>
  </AppLayout>
</template>
