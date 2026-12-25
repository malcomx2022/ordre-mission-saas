<script setup lang="ts">
import { onMounted } from 'vue'
import AppLayout from '@/components/shared/AppLayout.vue'
import AppCard from '@/components/shared/AppCard.vue'
import OperateurBadge from '@/components/paiements/OperateurBadge.vue'
import EcranListe from '@/components/terrain/EcranListe.vue'
import { paiementsService } from '@/services/paiements'
import { useAuth } from '@/composables/useAuth'
import { useListe } from '@/composables/useListe'
import { dateFr, montantFr } from '@/utils/mission'
import type { LotPaiement } from '@/types'

const { canConfirmerPaiements } = useAuth()
const { lignes: lots, loading, echec, charger } = useListe<LotPaiement>(async () => (await paiementsService.lots({ statut: 'GENERE', per_page: 100 })).items, 'Impossible de charger les lots.')
onMounted(charger)
</script>

<template>
  <AppLayout title="Rapprochement" subtitle="Le relevé de l’opérateur face aux lots déposés">
    <div class="max-w-5xl mx-auto space-y-5">
      <AppCard>
        <ol class="list-decimal pl-5 space-y-1 text-sm font-body text-gray-700">
          <li>Générez le fichier du lot et déposez-le sur la plateforme de MTN ou de Moov.</li>
          <li>Téléchargez le relevé que l’opérateur rend, puis importez-le ici.</li>
          <li>L’application propose payé ou échec ; vous décidez de chaque versement.</li>
        </ol>
        <p class="text-xs text-gray-500 font-body mt-3">Un lot transmis à un prestataire de paiement n’a pas besoin de relevé : il se suit dans <router-link to="/paiements/transmissions" class="underline">Transmissions</router-link>. Sans relevé, un lot se confirme toujours à la main.</p>
      </AppCard>
      <EcranListe :echec="echec" :loading="loading" :vide="!lots.length" texte-vide="Aucun lot n’attend de confirmation." @recharger="charger">
        <ul class="space-y-3">
          <li v-for="l in lots" :key="l.id" class="bg-white rounded-2xl border border-gray-100 p-4 flex flex-wrap items-center justify-between gap-3">
            <div class="min-w-0 text-sm font-body">
              <p class="font-display font-bold text-gray-800 break-words">{{ l.mission?.objet ?? `Lot ${l.id}` }}</p>
              <p class="text-xs text-gray-500 mt-1 break-words"><OperateurBadge :operateur="l.operateur" /> {{ l.tranche === 'AVANCE' ? 'Avance' : 'Reliquat' }} · {{ l.nb_lignes }} versement(s) · {{ montantFr(l.montant_total) }} · généré le {{ dateFr(l.genere_le) }}</p>
            </div>
            <router-link v-if="canConfirmerPaiements()" :to="`/paiements/lots/${l.id}/rapprochement`" class="min-h-10 inline-flex items-center px-4 rounded-xl bg-marque-500 text-white text-sm font-display font-semibold hover:bg-marque-600">Importer le relevé</router-link>
          </li>
        </ul>
      </EcranListe>
    </div>
  </AppLayout>
</template>
