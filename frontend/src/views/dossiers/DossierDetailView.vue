<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import AppLayout from '@/components/shared/AppLayout.vue'
import AppAlert from '@/components/shared/AppAlert.vue'
import AppBadge from '@/components/shared/AppBadge.vue'
import AppButton from '@/components/shared/AppButton.vue'
import AppCard from '@/components/shared/AppCard.vue'
import AppModal from '@/components/shared/AppModal.vue'
import { dossiersService } from '@/services/terrain'
import { getErrorMessage } from '@/composables/useApi'
import { useActions } from '@/composables/useActions'
import { useAuth } from '@/composables/useAuth'
import { STATUTS_RAPPORT, dateFr, montantFr, periodeFr } from '@/utils/mission'
import { METHODES, RESULTATS, SENS, STATUTS_DEPENSE, STATUTS_LIQUIDATION, instantFr } from '@/utils/terrain'
import type { Dossier, StatutRapport } from '@/types'

const id = Number(useRoute().params.id)
const { can } = useAuth()
const d = ref<Dossier | null>(null)
const echec = ref('')
onMounted(async () => {
  try { d.value = await dossiersService.get(id) } catch (e) { echec.value = getErrorMessage(e, 'Impossible d’ouvrir ce dossier.') }
})
const { enCours, erreurs, agir } = useActions()
const confirme = ref(false)
async function clore() {
  await agir('clore', async () => { d.value = await dossiersService.clore(id) }, 'Dossier clos.')
  confirme.value = false
}
const telecharger = () => agir('pdf', () => dossiersService.pdf(id))

const PREUVES: Record<string, string> = { SOUMISE: 'à examiner', ACCEPTEE: 'acceptée', REFUSEE: 'refusée' }
const VERSEMENTS: Record<string, string> = { EN_ATTENTE: 'en attente', GENERE: 'fichier généré', CONFIRME: 'réglé', ANNULE: 'annulé', A_RECOUVRER: 'à recouvrer', RECOUVRE: 'recouvré' }
const synthese = computed(() => {
  const s = d.value!.synthese
  return [
    ['Budget approuvé', montantFr(s.budget_prevu)], ['Indemnités', montantFr(s.indemnites)], ['Frais justifiés', montantFr(s.frais)],
    ['Réglé', montantFr(s.regle)], ...(s.recouvre ? [['Recouvré', montantFr(s.recouvre)]] : []),
    ['Durée', `${s.jours_realises ?? '—'} jour(s) sur ${s.jours_prevus} prévu(s)`],
  ]
})
</script>

<template>
  <AppLayout :title="d?.mission.objet ?? 'Dossier'" :subtitle="d ? `${d.mission.destination} · ${periodeFr(d.mission.date_depart, d.mission.date_retour)}` : ''">
    <template v-if="d" #header-actions><AppButton variant="outline" :loading="enCours === 'pdf'" @click="telecharger">Synthèse PDF</AppButton></template>
    <div class="max-w-5xl mx-auto space-y-5">
      <AppAlert v-if="echec" type="error" role="alert">{{ echec }} <router-link to="/dossiers" class="underline font-semibold">Retour aux dossiers</router-link></AppAlert>
      <p v-else-if="!d" class="text-center text-sm text-gray-400 font-body py-10">Chargement…</p>
      <template v-else>
        <AppAlert v-if="d.cloture" :type="d.cloture.intacte ? 'success' : 'error'" role="status">
          <p class="font-display font-bold">Clos par {{ d.cloture.par }}, {{ instantFr(d.cloture.le) }}</p>
          <p>{{ d.cloture.intacte ? 'Le dossier ne reçoit plus aucune écriture.' : 'Le contenu a été altéré depuis la clôture : alertez l’administrateur.' }}</p>
        </AppAlert>
        <AppCard v-else>
          <h2 class="font-display font-bold text-gray-800">{{ d.restes.length ? 'Ce qu’il reste à régler' : 'Prêt à clore' }}</h2>
          <ul v-if="d.restes.length" class="mt-2 list-disc pl-5 text-sm font-body text-gray-700 space-y-1"><li v-for="r in d.restes" :key="r" class="break-words">{{ r }}</li></ul>
          <p v-else class="mt-1 text-sm font-body text-gray-700">Présences constatées, rapport validé, comptes liquidés et soldés.</p>
          <AppAlert v-if="Object.keys(erreurs).length" type="error" role="alert" class="mt-3"><p v-for="m in Object.values(erreurs).flat()" :key="m">{{ m }}</p></AppAlert>
          <AppButton v-if="!d.restes.length && can('liquidations.valider')" type="button" class="mt-4" data-test="clore" @click="confirme = true">Clore le dossier</AppButton>
        </AppCard>

        <AppCard>
          <h2 class="font-display font-bold text-gray-800 mb-3">Prévu et réalisé</h2>
          <dl class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3 text-sm font-body [&_dt]:text-[11px] [&_dt]:text-gray-500 [&_dd]:font-semibold [&_dd]:text-gray-800">
            <div v-for="[titre, valeur] in synthese" :key="titre"><dt>{{ titre }}</dt><dd>{{ valeur }}</dd></div>
            <div v-if="d.mission.projet"><dt>Projet</dt><dd class="break-words">{{ d.mission.projet }}</dd></div>
            <div v-if="d.mission.centre_cout"><dt>Centre de coûts</dt><dd class="break-words">{{ d.mission.centre_cout }}</dd></div>
          </dl>
        </AppCard>

        <AppCard>
          <h2 class="font-display font-bold text-gray-800 mb-3">Autorisation et travail rendu</h2>
          <ul class="space-y-3 text-sm font-body">
            <li v-for="a in d.autorisations" :key="a.id" class="break-words">
              <span class="font-semibold">{{ a.type === 'AVENANT' ? 'Avenant' : 'Demande' }} {{ a.numero }}</span>, approuvée le {{ dateFr(a.decidee_le) }}
              <ul class="text-xs text-gray-600"><li v-for="(v, i) in a.visas" :key="i">✓ {{ v.libelle }} : {{ v.nom }}, {{ instantFr(v.le) }}</li></ul>
            </li>
            <li class="break-words"><span class="font-semibold">Rapport</span> :
              <template v-if="d.rapport">{{ STATUTS_RAPPORT[d.rapport.statut as StatutRapport].label.toLowerCase() }}, rédigé par {{ d.rapport.auteur }}<template v-if="d.rapport.decide_par">, examiné par {{ d.rapport.decide_par }}</template></template><template v-else>non rendu</template>
            </li>
            <li v-for="l in d.livrables" :key="`l${l.id}`" class="break-words"><span class="font-semibold">Livrable</span> : {{ l.intitule }}, {{ l.fichier ? 'remis' : 'non remis' }}<template v-if="l.exige_par"> (exigé par {{ l.exige_par }})</template></li>
          </ul>
        </AppCard>

        <AppCard v-for="o in d.ordres" :key="o.id">
          <div class="flex flex-wrap items-start justify-between gap-2 mb-2">
            <h2 class="min-w-0 font-display font-bold text-gray-800 break-words">{{ o.beneficiaire }} <span class="font-body font-normal text-xs text-gray-500">{{ o.reference }}<template v-if="o.version"> · version {{ o.version }}</template></span></h2>
            <router-link :to="`/liquidations/ordres/${o.id}`" class="min-h-10 inline-flex items-center text-sm font-display font-semibold text-marque-600 hover:underline">Dépenses et compte</router-link>
          </div>
          <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-sm font-body [&_h3]:text-[11px] [&_h3]:text-gray-500 [&_li]:break-words">
            <section><h3>Présence</h3>
              <ul v-if="o.passages.length" class="space-y-1"><li v-for="p in o.passages" :key="p.id">{{ SENS[p.sens] }} le {{ dateFr(p.date) }}, {{ METHODES[p.methode].toLowerCase() }} <AppBadge :variant="RESULTATS[p.resultat].variant">{{ RESULTATS[p.resultat].label }}</AppBadge></li></ul>
              <p v-else class="text-gray-500">Aucun passage</p>
              <router-link v-if="can('presences.valider')" :to="`/presences/missions/${d.mission.id}`" class="min-h-10 inline-flex items-center font-semibold text-marque-600 hover:underline">Voir les présences</router-link>
            </section>
            <section><h3>Preuves de paiement</h3>
              <ul v-if="o.preuves.length"><li v-for="p in o.preuves" :key="p.id">{{ p.nom ?? 'Pièce' }}, {{ PREUVES[p.statut] ?? p.statut }}</li></ul><p v-else class="text-gray-500">Aucune preuve</p>
            </section>
            <section><h3>Dépenses</h3>
              <ul v-if="o.depenses.length" class="space-y-1"><li v-for="x in o.depenses" :key="x.id">{{ x.libelle }}, {{ montantFr(x.statut === 'ACCEPTEE' ? x.montant_retenu : x.montant) }} <AppBadge :variant="STATUTS_DEPENSE[x.statut].variant">{{ STATUTS_DEPENSE[x.statut].label }}</AppBadge><template v-if="x.charge"> · {{ x.charge === 'BAILLEUR' ? 'bailleur' : 'organisation' }}</template></li></ul><p v-else class="text-gray-500">Aucune dépense</p>
            </section>
            <section><h3>Compte et règlements</h3>
              <p v-if="o.liquidation">{{ montantFr(o.liquidation.total) }} dus pour {{ o.liquidation.jours_retenus }} jour(s) <AppBadge :variant="STATUTS_LIQUIDATION[o.liquidation.statut].variant">{{ STATUTS_LIQUIDATION[o.liquidation.statut].label }}</AppBadge></p>
              <p v-else class="text-gray-500">Pas encore liquidé</p>
              <ul><li v-for="(v, i) in o.versements" :key="i">{{ v.type === 'AVANCE' ? 'Avance' : 'Reliquat' }} : {{ montantFr(Math.abs(v.montant)) }}, {{ VERSEMENTS[v.statut] ?? v.statut }}<template v-if="v.reference_operateur"> ({{ v.reference_operateur }})</template></li></ul>
            </section>
          </div>
        </AppCard>
      </template>
    </div>
    <AppModal :show="confirme" title="Clore ce dossier ?" size="sm" @close="confirme = false">
      <p class="text-sm font-body text-gray-700">Plus aucun passage, dépense, liquidation ou règlement ne pourra y être ajouté. La clôture ne se défait pas.</p>
      <template #footer>
        <AppButton variant="ghost" @click="confirme = false">Annuler</AppButton>
        <AppButton :loading="enCours === 'clore'" data-test="confirmer-cloture" @click="clore">Clore définitivement</AppButton>
      </template>
    </AppModal>
  </AppLayout>
</template>
