<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import AppLayout from '@/components/shared/AppLayout.vue'
import AppCard from '@/components/shared/AppCard.vue'
import AppAlert from '@/components/shared/AppAlert.vue'
import AppBadge from '@/components/shared/AppBadge.vue'
import AppButton from '@/components/shared/AppButton.vue'
import RapportLecture from '@/components/demandes/RapportLecture.vue'
import { carnetService } from '@/services/carnet'
import { getErrorMessage } from '@/composables/useApi'
import { useToast } from '@/composables/useToast'
import { CHAMP, ETIQUETTE, STATUTS_RAPPORT, dateFr, periodeFr } from '@/utils/mission'
import type { CompteRendu } from '@/types'

const id = Number(useRoute().params.id)
const toast = useToast()
const r = ref<CompteRendu | null>(null)
const echec = ref('')
const commentaire = ref('')
const enCours = ref(false)

onMounted(async () => {
  try {
    r.value = await carnetService.compteRendu(id)
  } catch (e) {
    echec.value = getErrorMessage(e, 'Impossible d’ouvrir ce rapport.')
  }
})

async function decider(decision: 'VALIDE' | 'A_COMPLETER') {
  if (decision === 'A_COMPLETER' && !commentaire.value.trim()) { toast.warning('Indiquez ce qu’il faut compléter.'); return }
  enCours.value = true
  try {
    r.value = await carnetService.decider(id, decision, commentaire.value.trim() || null)
    toast.success(decision === 'VALIDE' ? 'Rapport validé.' : 'Rapport renvoyé pour complément.')
  } catch (e) {
    toast.error(getErrorMessage(e))
  } finally {
    enCours.value = false
  }
}
async function telecharger(livrable: number, nom: string) {
  try { await carnetService.livrable(livrable, nom) } catch (e) { toast.error(getErrorMessage(e, 'Téléchargement impossible.')) }
}
</script>

<template>
  <AppLayout :title="r?.mission.objet ?? 'Rapport de mission'" :subtitle="r ? `${r.mission.destination}, ${periodeFr(r.mission.date_depart, r.mission.date_retour)}` : ''">
    <div class="max-w-4xl mx-auto space-y-5">
      <AppAlert v-if="echec" type="error" role="alert">{{ echec }}</AppAlert>
      <p v-else-if="!r" class="text-center text-sm text-gray-400 font-body py-10">Chargement…</p>
      <template v-else>
        <AppCard>
          <div class="flex flex-wrap items-center justify-between gap-2 mb-4">
            <p class="text-sm font-body text-gray-600 min-w-0 break-words">Rendu par <strong>{{ r.rapport.auteur }}</strong> le {{ dateFr(r.rapport.soumis_le) }}. Équipe : {{ r.mission.participants.map((p) => p.nom).join(', ') }}</p>
            <AppBadge :variant="STATUTS_RAPPORT[r.rapport.statut].variant">{{ STATUTS_RAPPORT[r.rapport.statut].label }}</AppBadge>
          </div>
          <RapportLecture :rapport="r.rapport" />
          <p v-if="r.rapport.decide_par" class="mt-4 text-xs font-body text-gray-600 break-words">Décision de {{ r.rapport.decide_par }}, le {{ dateFr(r.rapport.decide_le) }}<template v-if="r.rapport.commentaire"> : « {{ r.rapport.commentaire }} »</template></p>
        </AppCard>
        <AppCard>
          <h2 class="font-display font-bold text-gray-800 mb-3">Livrables</h2>
          <ul class="divide-y divide-gray-100 text-sm font-body">
            <li v-for="l in r.livrables" :key="l.id" class="py-2 break-words">
              {{ l.intitule }} :
              <button v-if="l.fichier" type="button" class="min-h-10 text-left font-semibold text-marque-600 underline break-all" @click="telecharger(l.id, l.fichier)">{{ l.fichier }}</button>
              <span v-else class="text-gold-600">non remis</span>
            </li>
            <li v-if="!r.livrables.length" class="text-gray-500">Aucun livrable.</li>
          </ul>
        </AppCard>
        <AppCard v-if="r.peut_decider" data-test="decision">
          <h2 class="font-display font-bold text-gray-800 mb-1">Votre décision</h2>
          <p class="text-xs font-body text-gray-500 mb-3">Valider clôt la mission et fige le rapport.</p>
          <label class="block mb-4"><span :class="ETIQUETTE">Commentaire (obligatoire pour demander un complément)</span><textarea v-model="commentaire" rows="3" maxlength="2000" :class="CHAMP" name="commentaire"></textarea></label>
          <div class="flex flex-wrap justify-end gap-3">
            <AppButton variant="outline" :disabled="enCours" @click="decider('A_COMPLETER')">Demander un complément</AppButton>
            <AppButton :loading="enCours" @click="decider('VALIDE')">Valider le rapport</AppButton>
          </div>
        </AppCard>
        <AppAlert v-else-if="r.rapport.statut === 'SOUMIS'" type="info">Vous avez rédigé ce rapport ou pris part à la mission : sa validation revient à une autre personne.</AppAlert>
      </template>
    </div>
  </AppLayout>
</template>
