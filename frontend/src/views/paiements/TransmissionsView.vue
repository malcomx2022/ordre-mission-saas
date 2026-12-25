<script setup lang="ts">
/** Paiements confiés à un prestataire qui attendent une réponse ou une personne, tous lots confondus. */
import { onMounted } from 'vue'
import AppLayout from '@/components/shared/AppLayout.vue'
import AppCard from '@/components/shared/AppCard.vue'
import EcranListe from '@/components/terrain/EcranListe.vue'
import InstructionLigne from '@/components/finance/InstructionLigne.vue'
import { prestatairesService } from '@/services/finance'
import { useListe } from '@/composables/useListe'
import type { InstructionPaiement } from '@/types'

const { lignes, loading, echec, charger } = useListe<InstructionPaiement>(() => prestatairesService.aSuivre(), 'Impossible de charger les paiements transmis.')
onMounted(charger)
</script>

<template>
  <AppLayout title="Transmissions" subtitle="Paiements en attente chez un prestataire">
    <div class="max-w-4xl mx-auto space-y-5">
      <AppCard>
        <p class="text-sm font-body text-gray-700">Un paiement sans réponse n’est ni payé ni refusé : l’application relit son état chez le prestataire, sans jamais le renvoyer. Pour transmettre un lot, ouvrez-le depuis <router-link to="/paiements" class="underline text-marque-600">Paiements</router-link>.</p>
      </AppCard>
      <EcranListe :echec="echec" :loading="loading && !lignes.length" :vide="!lignes.length" texte-vide="Aucun paiement en attente chez un prestataire." @recharger="charger">
        <ul class="space-y-3"><InstructionLigne v-for="i in lignes" :key="i.id" :i="i" lien @change="charger" /></ul>
      </EcranListe>
    </div>
  </AppLayout>
</template>
