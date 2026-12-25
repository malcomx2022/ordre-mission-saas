<script setup lang="ts">
/** Un ordre : ses dépenses, son compte, puis sa liquidation, préparée par une personne et validée par une autre. */
import { computed, onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import AppLayout from '@/components/shared/AppLayout.vue'
import AppAlert from '@/components/shared/AppAlert.vue'
import AppBadge from '@/components/shared/AppBadge.vue'
import AppButton from '@/components/shared/AppButton.vue'
import AppCard from '@/components/shared/AppCard.vue'
import DecisionDepense from '@/components/terrain/DecisionDepense.vue'
import DepenseForm from '@/components/terrain/DepenseForm.vue'
import DepenseLigne from '@/components/terrain/DepenseLigne.vue'
import DialogueMotif from '@/components/terrain/DialogueMotif.vue'
import LiquidationMontants from '@/components/terrain/LiquidationMontants.vue'
import { depensesService, liquidationsService } from '@/services/terrain'
import { getErrorMessage } from '@/composables/useApi'
import { useActions } from '@/composables/useActions'
import { useAuth } from '@/composables/useAuth'
import { CHAMP, ETIQUETTE, montantFr } from '@/utils/mission'
import { STATUTS_LIQUIDATION, instantFr } from '@/utils/terrain'
import type { DepenseSaisie, LiquidationOrdre } from '@/types'

const id = Number(useRoute().params.id)
const { can } = useAuth()
const o = ref<LiquidationOrdre | null>(null)
const echec = ref('')
const jours = ref(0)
const observation = ref('')
async function charger() {
  try {
    o.value = await liquidationsService.ordre(id)
    jours.value = o.value.compte?.jours_proposes ?? 0
  } catch (e) {
    echec.value = getErrorMessage(e, 'Impossible d’ouvrir cet ordre.')
  }
}
onMounted(charger)
const { enCours, erreurs, agir } = useActions()

const ouvert = computed(() => !!o.value && !o.value.mission.close && !o.value.concerne)
/** Une liquidation préparée fige les dépenses : elles ne se revoient qu'après un renvoi. */
const enAttente = computed(() => o.value?.liquidations.find((l) => l.statut === 'A_VALIDER') ?? null)
const validee = computed(() => o.value?.liquidations.find((l) => l.statut === 'VALIDEE') ?? null)
const depensesOuvertes = computed(() => ouvert.value && !enAttente.value && !validee.value)
const peutPreparer = computed(() => depensesOuvertes.value && can('depenses.verifier') && !!o.value?.compte && !o.value.compte.obstacles.length)

const saisie = ref(false)
const envoyerDepense = (d: DepenseSaisie) => depensesService.saisir(id, d)
async function preparer() {
  if (await agir('preparer', () => liquidationsService.preparer(id, { jours_retenus: jours.value, observation: observation.value.trim() || null }), 'Liquidation préparée : une autre personne la valide.')) {
    observation.value = ''
    await charger()
  }
}
async function valider() {
  if (await agir('valider', () => liquidationsService.decider(enAttente.value!.id, { valide: true, commentaire: null }), 'Liquidation validée.')) await charger()
}
const refus = ref<'RENVOYER' | 'ANNULER' | null>(null)
async function envoyerRefus(motif: string) {
  const ok = await agir('refus', () => (refus.value === 'RENVOYER'
    ? liquidationsService.decider(enAttente.value!.id, { valide: false, commentaire: motif })
    : liquidationsService.annuler(validee.value!.id, motif)), refus.value === 'RENVOYER' ? 'Liquidation renvoyée.' : 'Liquidation annulée.')
  if (ok) {
    refus.value = null
    await charger()
  }
}
</script>

<template>
  <AppLayout :title="o ? o.ordre.agent : 'Liquidation'" :subtitle="o?.ordre.reference_om ?? ''">
    <div class="max-w-5xl mx-auto space-y-5">
      <AppAlert v-if="echec" type="error" role="alert">{{ echec }} <router-link to="/liquidations" class="underline font-semibold">Retour aux liquidations</router-link></AppAlert>
      <p v-else-if="!o" class="text-center text-sm text-gray-400 font-body py-10">Chargement…</p>
      <template v-else>
        <router-link :to="`/dossiers/${o.mission.id}`" class="min-h-10 inline-flex items-center text-sm font-display font-semibold text-marque-600 hover:underline break-words">{{ o.mission.objet }}</router-link>
        <AppAlert v-if="o.mission.close" type="info">Dossier clos : ce compte est définitif.</AppAlert>
        <AppAlert v-else-if="o.concerne" type="warning">Vous prenez part à cette mission : ses comptes reviennent à une autre personne.</AppAlert>
        <AppAlert v-if="Object.keys(erreurs).length && !refus" type="error" role="alert"><p v-for="m in Object.values(erreurs).flat()" :key="m">{{ m }}</p></AppAlert>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-5 items-start">
          <AppCard>
            <h2 class="font-display font-bold text-gray-800 mb-2">Dépenses</h2>
            <p v-if="o.compte" class="text-xs text-gray-500 font-body mb-2">Budget de la mission : {{ montantFr(o.compte.frais_mission) }} retenus sur {{ montantFr(o.compte.budget) }} approuvés.</p>
            <ul v-if="o.depenses.length" class="divide-y divide-gray-100">
              <li v-for="d in o.depenses" :key="d.id" class="py-3"><DepenseLigne :depense="d" /><DecisionDepense :depense="d" :bailleur="o.bailleur?.libelle" :ferme="!depensesOuvertes" @change="charger" /></li>
            </ul>
            <p v-else class="text-sm font-body text-gray-500">Aucune dépense déclarée.</p>
            <template v-if="depensesOuvertes && can('depenses.verifier')">
              <DepenseForm v-if="saisie" class="mt-3" :natures="o.natures" :devises="o.devises" :bailleur="o.bailleur" :envoyer="envoyerDepense" @annuler="saisie = false" @enregistree="saisie = false; charger()" />
              <AppButton v-else type="button" size="sm" variant="outline" class="mt-3" @click="saisie = true">Saisir une pièce remise au guichet</AppButton>
            </template>
          </AppCard>

          <div class="space-y-5">
            <AppCard v-if="enAttente || validee">
              <template v-for="l in [enAttente ?? validee!]" :key="l.id">
                <div class="flex flex-wrap items-center justify-between gap-2 mb-2">
                  <h2 class="font-display font-bold text-gray-800">Liquidation</h2>
                  <AppBadge :variant="STATUTS_LIQUIDATION[l.statut].variant">{{ STATUTS_LIQUIDATION[l.statut].label }}</AppBadge>
                </div>
                <p class="text-sm font-body text-gray-700">{{ l.jours_retenus }} jour(s) retenu(s) sur {{ l.jours_prevus }} autorisé(s)</p>
                <LiquidationMontants :compte="l" />
                <p class="text-xs text-gray-500 font-body mt-2 break-words">Préparée par {{ l.preparee_par }}, {{ instantFr(l.preparee_le) }}<template v-if="l.decidee_par">. Validée par {{ l.decidee_par }}, {{ instantFr(l.decidee_le) }}</template>.</p>
                <p v-if="l.observation" class="text-sm text-gray-700 font-body mt-1 break-words">« {{ l.observation }} »</p>
                <p v-if="l.intacte === false" class="text-sm font-semibold text-red-700 mt-1">Contenu altéré depuis la validation.</p>
                <div v-if="ouvert && can('liquidations.valider')" class="mt-4 flex flex-wrap gap-2">
                  <template v-if="enAttente">
                    <AppButton type="button" :loading="enCours === 'valider'" data-test="valider-liquidation" @click="valider">Valider</AppButton>
                    <AppButton type="button" variant="outline" :disabled="!!enCours" @click="erreurs = {}; refus = 'RENVOYER'">Renvoyer</AppButton>
                  </template>
                  <AppButton v-else type="button" size="sm" variant="ghost" class="!text-red-600" :disabled="!!enCours" @click="erreurs = {}; refus = 'ANNULER'">Annuler cette liquidation</AppButton>
                </div>
              </template>
            </AppCard>

            <AppCard v-else-if="o.compte">
              <h2 class="font-display font-bold text-gray-800 mb-2">Compte provisoire</h2>
              <LiquidationMontants :compte="o.compte" />
              <p class="text-xs text-gray-500 font-body mt-2">Calculé pour {{ o.compte.jours_retenus }} jour(s), au taux de l’ordre signé.</p>
              <AppAlert v-if="o.compte.obstacles.length" type="warning" class="mt-3"><p v-for="x in o.compte.obstacles" :key="x">{{ x }}</p></AppAlert>
              <form v-else-if="peutPreparer" class="mt-4 space-y-4" @submit.prevent="preparer">
                <p class="text-sm font-body text-gray-700">Le rapport indique {{ o.compte.jours_realises ?? '—' }} jour(s) de mission pour {{ o.compte.duree_prevue }} prévu(s).</p>
                <label class="block sm:max-w-xs"><span :class="ETIQUETTE">Jours d’indemnité retenus (sur {{ o.compte.jours_prevus }} autorisés) *</span><input v-model.number="jours" type="number" min="0" :max="o.compte.jours_prevus" required :class="CHAMP" name="jours_retenus"></label>
                <label class="block"><span :class="ETIQUETTE">Observation, exigée si vous vous écartez des {{ o.compte.jours_proposes }} jour(s) proposés</span><textarea v-model="observation" rows="2" maxlength="1000" :class="CHAMP" name="observation"></textarea></label>
                <AppButton type="submit" :loading="enCours === 'preparer'" data-test="preparer">Préparer la liquidation</AppButton>
              </form>
            </AppCard>

            <AppCard v-if="o.liquidations.some((l) => l.statut === 'RENVOYEE' || l.statut === 'ANNULEE')">
              <h2 class="font-display font-bold text-gray-800 mb-2">Versions précédentes</h2>
              <ul class="divide-y divide-gray-100 text-sm font-body">
                <li v-for="l in o.liquidations.filter((x) => x.statut === 'RENVOYEE' || x.statut === 'ANNULEE')" :key="l.id" class="py-2 break-words"><AppBadge :variant="STATUTS_LIQUIDATION[l.statut].variant">{{ STATUTS_LIQUIDATION[l.statut].label }}</AppBadge> Solde {{ montantFr(l.solde) }}<template v-if="l.commentaire"> : « {{ l.commentaire }} »</template></li>
              </ul>
            </AppCard>
          </div>
        </div>
      </template>
    </div>
    <DialogueMotif :show="!!refus" :titre="refus === 'ANNULER' ? 'Annuler la liquidation' : 'Renvoyer la liquidation'" :question="refus === 'ANNULER' ? 'Pourquoi l’annuler' : 'Ce qu’il faut corriger'" :action="refus === 'ANNULER' ? 'Annuler la liquidation' : 'Renvoyer'" danger :en-cours="enCours === 'refus'" :erreurs="erreurs" @close="refus = null" @envoyer="envoyerRefus" />
  </AppLayout>
</template>
