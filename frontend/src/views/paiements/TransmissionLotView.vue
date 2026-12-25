<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import AppLayout from '@/components/shared/AppLayout.vue'
import AppAlert from '@/components/shared/AppAlert.vue'
import AppButton from '@/components/shared/AppButton.vue'
import AppCard from '@/components/shared/AppCard.vue'
import AppModal from '@/components/shared/AppModal.vue'
import EcranListe from '@/components/terrain/EcranListe.vue'
import InstructionLigne from '@/components/finance/InstructionLigne.vue'
import OperateurBadge from '@/components/paiements/OperateurBadge.vue'
import PaiementStatusBadge from '@/components/paiements/PaiementStatusBadge.vue'
import { prestatairesService } from '@/services/finance'
import { getErrorMessage } from '@/composables/useApi'
import { useActions } from '@/composables/useActions'
import { useAuth } from '@/composables/useAuth'
import { enSuspens, heureFr } from '@/utils/finance'
import { montantFr } from '@/utils/mission'
import type { PrestataireActif, SuiviLot } from '@/types'

const id = Number(useRoute().params.id)
const { can } = useAuth()
const { enCours, erreurs, agir } = useActions()
const suivi = ref<SuiviLot | null>(null)
const actifs = ref<PrestataireActif[]>([])
const loading = ref(true)
const echec = ref('')
const confirmation = ref(false)
const depose = ref(false)

const lot = computed(() => suivi.value?.lot)
const prestataire = computed(() => actifs.value.find((c) => lot.value && c.operateurs.includes(lot.value.operateur)))
const attente = computed(() => suivi.value?.instructions.filter((i) => enSuspens(i.statut)).length ?? 0)
const payes = computed(() => suivi.value?.instructions.filter((i) => i.statut === 'REUSSIE') ?? [])

async function charger() {
  echec.value = ''
  try {
    suivi.value = await prestatairesService.suivi(id)
    if (lot.value?.statut === 'GENERE' && can('paiements.transmettre')) actifs.value = await prestatairesService.actifs()
  } catch (e) {
    echec.value = getErrorMessage(e, 'Impossible de charger ce lot.')
  } finally {
    loading.value = false
  }
}

// Le serveur relit seul l'état des paiements : l'écran se met à jour tant qu'il en reste en attente.
const minuteur = setInterval(() => { if (attente.value && !document.hidden) void charger() }, 10_000)
onMounted(charger)
onBeforeUnmount(() => clearInterval(minuteur))

function ouvrir() {
  depose.value = false
  erreurs.value = {}
  confirmation.value = true
}
async function transmettre() {
  if (await agir('transmettre', async () => { suivi.value = await prestatairesService.transmettre(id) }, 'Lot transmis au prestataire.')) confirmation.value = false
}
</script>

<template>
  <AppLayout title="Transmission du lot" subtitle="Paiement par un prestataire">
    <div class="max-w-4xl mx-auto space-y-5">
      <EcranListe :echec="echec" :loading="loading" :vide="!suivi" texte-vide="Lot introuvable." @recharger="charger">
        <template v-if="lot && suivi">
          <AppCard>
            <div class="flex flex-wrap items-start justify-between gap-3">
              <div class="min-w-0 text-sm font-body">
                <h2 class="font-display font-bold text-gray-800 break-words">{{ lot.mission?.objet ?? `Lot ${lot.id}` }}</h2>
                <p class="text-gray-600 mt-1"><OperateurBadge :operateur="lot.operateur" /> {{ lot.tranche === 'AVANCE' ? 'Avance' : 'Reliquat' }} · {{ lot.nb_lignes }} versement(s) · {{ montantFr(lot.montant_total) }}</p>
                <p v-if="lot.transmis_le" class="text-xs text-gray-500 mt-1">Transmis le {{ heureFr(lot.transmis_le) }} par {{ lot.transmis_par }}</p>
              </div>
              <PaiementStatusBadge :statut="lot.statut" />
            </div>
            <p v-if="suivi.instructions.length" class="mt-4 text-sm font-body text-gray-700" role="status">{{ payes.length }} payé(s) sur {{ suivi.instructions.length }} · {{ montantFr(payes.reduce((s, i) => s + i.montant, 0)) }}<template v-if="attente"> · {{ attente }} en attente</template></p>
            <template v-if="lot.statut === 'GENERE' && can('paiements.transmettre')">
              <AppButton v-if="prestataire" class="mt-4" type="button" @click="ouvrir">Transmettre à {{ prestataire.libelle }}</AppButton>
              <p v-else class="mt-4 text-sm font-body text-gray-600">Aucun prestataire actif pour {{ lot.operateur }} : le fichier de ce lot se dépose chez l’opérateur.</p>
            </template>
          </AppCard>
          <AppAlert v-if="suivi.instructions.some((i) => i.environnement === 'TEST')" type="warning">Environnement d’essai : aucun argent n’est versé, même quand un paiement est marqué « Payé ».</AppAlert>
          <ul class="space-y-3"><InstructionLigne v-for="i in suivi.instructions" :key="i.id" :i="i" @change="charger" /></ul>
        </template>
      </EcranListe>
    </div>

    <AppModal :show="confirmation" title="Transmettre le lot" size="sm" @close="confirmation = false">
      <form v-if="lot && prestataire" id="form-transmettre" class="space-y-3 text-sm font-body text-gray-700" @submit.prevent="transmettre">
        <p><strong>{{ lot.nb_lignes }} versement(s), {{ montantFr(lot.montant_total) }}</strong>, seront ordonnés à {{ prestataire.libelle }}. Un ordre parti ne se rappelle pas.</p>
        <p v-if="prestataire.environnement === 'TEST'" class="text-gold-700">Environnement d’essai : aucun argent ne sera versé.</p>
        <p v-if="prestataire.double_controle" class="text-xs text-gray-500">La personne qui a généré ce lot ne peut pas le transmettre.</p>
        <label class="flex items-start gap-3 min-h-10"><input v-model="depose" type="checkbox" required name="depose" class="mt-0.5 w-4 h-4 shrink-0 rounded border-gray-300"> Le fichier de ce lot n’a pas été déposé chez {{ lot.operateur }}.</label>
        <div v-if="Object.keys(erreurs).length" class="text-red-700" role="alert"><p v-for="m in Object.values(erreurs).flat()" :key="m">{{ m }}</p></div>
      </form>
      <template #footer>
        <AppButton type="button" variant="ghost" @click="confirmation = false">Annuler</AppButton>
        <AppButton type="submit" form="form-transmettre" :disabled="!depose" :loading="enCours === 'transmettre'">Transmettre</AppButton>
      </template>
    </AppModal>
  </AppLayout>
</template>
