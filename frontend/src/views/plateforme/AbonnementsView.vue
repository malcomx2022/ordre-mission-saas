<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import AppLayout from '@/components/shared/AppLayout.vue'
import AppBadge from '@/components/shared/AppBadge.vue'
import AppButton from '@/components/shared/AppButton.vue'
import AppCard from '@/components/shared/AppCard.vue'
import AppModal from '@/components/shared/AppModal.vue'
import DialogueMotif from '@/components/terrain/DialogueMotif.vue'
import EcheancesListe from '@/components/finance/EcheancesListe.vue'
import EcranListe from '@/components/terrain/EcranListe.vue'
import { abonnementsService } from '@/services/finance'
import { getErrorMessage } from '@/composables/useApi'
import { useActions } from '@/composables/useActions'
import { ETATS_ABONNEMENT, cadence, limite, prixFr } from '@/utils/finance'
import { CHAMP, ETIQUETTE, aujourdhui, dateFr } from '@/utils/mission'
import type { EcheanceAbonnement, EtatAbonnements, Offre, OrganisationAbonnee, Periodicite, SaisieOffre } from '@/types'

const { enCours, erreurs, agir } = useActions()
const etat = ref<EtatAbonnements | null>(null)
const loading = ref(true)
const echec = ref('')
async function charger() {
  echec.value = ''
  try {
    etat.value = await abonnementsService.tous()
  } catch (e) {
    echec.value = getErrorMessage(e, 'Impossible de charger les abonnements.')
  } finally {
    loading.value = false
  }
}
onMounted(charger)
const refus = computed(() => Object.values(erreurs.value).flat())

// ── Offres ──
type FormulaireOffre = Omit<SaisieOffre, 'max_utilisateurs' | 'max_missions'> & { id: number | null; code: string; max_utilisateurs: number | '' | null; max_missions: number | '' | null }
const offre = ref<FormulaireOffre | null>(null)
function ouvrirOffre(o?: Offre) {
  erreurs.value = {}
  offre.value = o ? { ...o, modules: [...o.modules] } : { id: null, code: '', nom: '', description: '', prix_mensuel: 0, prix_annuel: 0, max_utilisateurs: null, max_missions: null, modules: [], actif: true }
}
async function enregistrerOffre() {
  const o = offre.value!
  const saisie: SaisieOffre = {
    code: o.code, nom: o.nom, description: o.description || null, prix_mensuel: o.prix_mensuel, prix_annuel: o.prix_annuel,
    max_utilisateurs: o.max_utilisateurs || null, max_missions: o.max_missions || null, modules: o.modules, actif: o.actif,
  }
  if (await agir('offre', () => abonnementsService.ecrireOffre(o.id, saisie), 'Offre enregistrée.')) {
    offre.value = null
    await charger()
  }
}

// ── Abonnement d'une organisation ──
const cible = ref<OrganisationAbonnee | null>(null)
const souscription = ref({ offre_id: 0, periodicite: 'MENSUEL' as Periodicite, essai_jours: 0 })
const offresOuvertes = computed(() => etat.value?.offres.filter((o) => o.actif) ?? [])
function ouvrirSouscription(o: OrganisationAbonnee) {
  erreurs.value = {}
  cible.value = o
  souscription.value = { offre_id: offresOuvertes.value.find((f) => f.id === o.abonnement?.offre_id)?.id ?? offresOuvertes.value[0]?.id ?? 0, periodicite: o.abonnement?.periodicite ?? 'MENSUEL', essai_jours: 0 }
}
async function souscrire() {
  if (await agir('souscrire', () => abonnementsService.souscrire(cible.value!.id, souscription.value), 'Abonnement enregistré.')) {
    cible.value = null
    await charger()
  }
}

const aResilier = ref<OrganisationAbonnee | null>(null)
async function resilier(motif: string) {
  if (await agir('resilier', () => abonnementsService.resilier(aResilier.value!.id, motif), 'Abonnement résilié.')) {
    aResilier.value = null
    await charger()
  }
}

const aRegler = ref<EcheanceAbonnement | null>(null)
const reglement = ref({ reglee_le: '', reference: '' })
function ouvrirReglement(e: EcheanceAbonnement) {
  erreurs.value = {}
  reglement.value = { reglee_le: aujourdhui(), reference: '' }
  aRegler.value = e
}
async function regler() {
  if (await agir('regler', () => abonnementsService.regler(aRegler.value!.id, reglement.value), 'Règlement enregistré : l’abonnement est prolongé.')) {
    aRegler.value = null
    await charger()
  }
}
</script>

<template>
  <AppLayout title="Offres et abonnements" subtitle="Ce que chaque organisation a souscrit">
    <template #header-actions><AppButton type="button" size="sm" @click="ouvrirOffre()">Nouvelle offre</AppButton></template>
    <EcranListe :echec="echec" :loading="loading" :vide="!etat" texte-vide="Rien à afficher." @recharger="charger">
      <div v-if="etat" class="space-y-6">
        <AppCard>
          <p class="text-2xl font-display font-bold text-gray-900" data-test="revenu">{{ prixFr(etat.revenu_mensuel, etat.devise) }}</p>
          <p class="text-xs text-gray-500 font-body">Revenu mensuel récurrent : abonnements réglés ou en délai de grâce, l’année comptée au douzième. Les essais n’y sont pas.</p>
        </AppCard>

        <section>
          <h2 class="font-display font-bold text-gray-800 mb-3">Offres</h2>
          <p v-if="!etat.offres.length" class="bg-white rounded-2xl border border-gray-100 p-6 text-sm text-gray-500 font-body">Aucune offre. Sans abonnement, une organisation n’a aucune limite.</p>
          <ul v-else class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
            <li v-for="o in etat.offres" :key="o.id" class="bg-white rounded-2xl border border-gray-100 p-5 text-sm font-body min-w-0">
              <div class="flex items-start justify-between gap-2"><h3 class="font-display font-bold text-gray-800 break-words min-w-0">{{ o.nom }}</h3><AppBadge v-if="!o.actif" variant="neutral">Retirée</AppBadge></div>
              <p class="text-gray-600 mt-1 break-words">{{ o.description }}</p>
              <p class="mt-3 text-gray-800">{{ prixFr(o.prix_mensuel, etat.devise) }} par mois · {{ prixFr(o.prix_annuel, etat.devise) }} par an</p>
              <p class="text-xs text-gray-500 mt-1">Comptes : {{ limite(o.max_utilisateurs) }} · Missions par mois : {{ limite(o.max_missions) }}</p>
              <p class="text-xs text-gray-500 mt-1">{{ o.modules.map((m) => etat!.modules[m]).join(', ') || 'Sans module' }}</p>
              <button type="button" class="mt-2 min-h-10 min-w-10 font-display font-semibold text-marque-600" @click="ouvrirOffre(o)">Modifier</button>
            </li>
          </ul>
        </section>

        <section>
          <h2 class="font-display font-bold text-gray-800 mb-3">Organisations</h2>
          <ul class="space-y-3">
            <li v-for="o in etat.organisations" :key="o.id" class="bg-white rounded-2xl border border-gray-100 p-5 text-sm font-body" :data-test="`organisation-${o.id}`">
              <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0">
                  <h3 class="font-display font-bold text-gray-800 break-words">{{ o.nom }}</h3>
                  <p v-if="o.abonnement" class="text-gray-600">{{ o.abonnement.offre }} · {{ prixFr(o.abonnement.prix, o.abonnement.devise) }} {{ cadence(o.abonnement.periodicite) }} · {{ o.abonnement.statut === 'ESSAI' ? 'essai' : 'couvert' }} jusqu’au {{ dateFr(o.abonnement.fin) }}</p>
                  <p v-else class="text-gray-500">Sans abonnement : aucune limite.</p>
                  <p class="text-xs text-gray-500 mt-1">Comptes actifs : {{ o.usage.utilisateurs }}<template v-if="o.abonnement"> / {{ limite(o.abonnement.max_utilisateurs) }}</template> · Missions ce mois-ci : {{ o.usage.missions }}<template v-if="o.abonnement"> / {{ limite(o.abonnement.max_missions) }}</template></p>
                </div>
                <AppBadge v-if="o.abonnement" :variant="ETATS_ABONNEMENT[o.abonnement.etat].variant">{{ ETATS_ABONNEMENT[o.abonnement.etat].label }}</AppBadge>
              </div>
              <div class="flex flex-wrap gap-2 mt-3">
                <AppButton size="sm" variant="outline" type="button" :disabled="!offresOuvertes.length" @click="ouvrirSouscription(o)">{{ o.abonnement ? 'Changer d’offre' : 'Abonner' }}</AppButton>
                <AppButton v-if="o.abonnement" size="sm" variant="ghost" type="button" @click="aResilier = o">Résilier</AppButton>
              </div>
              <EcheancesListe v-if="o.abonnement?.echeances.length" class="mt-3 border-t border-gray-100" :echeances="o.abonnement.echeances.slice(0, 3)" :devise="o.abonnement.devise">
                <template #default="{ echeance }"><AppButton size="sm" type="button" @click="ouvrirReglement(echeance)">Enregistrer le règlement</AppButton></template>
              </EcheancesListe>
            </li>
          </ul>
        </section>
      </div>
    </EcranListe>

    <AppModal :show="!!offre" :title="offre?.id ? 'Modifier l’offre' : 'Nouvelle offre'" size="lg" @close="offre = null">
      <form v-if="offre && etat" id="form-offre" class="space-y-4" @submit.prevent="enregistrerOffre">
        <p v-if="offre.id" class="text-sm font-body text-gray-600">Les abonnements en cours gardent leurs prix et leurs limites.</p>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
          <label class="block"><span :class="ETIQUETTE">Nom *</span><input v-model="offre.nom" required maxlength="100" :class="CHAMP" name="nom"></label>
          <label class="block"><span :class="ETIQUETTE">Code *</span><input v-model="offre.code" required maxlength="40" pattern="[A-Za-z0-9_\-]+" :disabled="!!offre.id" :class="CHAMP" name="code"></label>
          <label class="block"><span :class="ETIQUETTE">Prix par mois ({{ etat.devise }}) *</span><input v-model.number="offre.prix_mensuel" type="number" required min="0" step="1" :class="CHAMP" name="prix_mensuel"></label>
          <label class="block"><span :class="ETIQUETTE">Prix par an ({{ etat.devise }}) *</span><input v-model.number="offre.prix_annuel" type="number" required min="0" step="1" :class="CHAMP" name="prix_annuel"></label>
          <label class="block"><span :class="ETIQUETTE">Comptes actifs (vide : sans limite)</span><input v-model.number="offre.max_utilisateurs" type="number" min="1" :class="CHAMP" name="max_utilisateurs"></label>
          <label class="block"><span :class="ETIQUETTE">Missions par mois (vide : sans limite)</span><input v-model.number="offre.max_missions" type="number" min="1" :class="CHAMP" name="max_missions"></label>
        </div>
        <label class="block"><span :class="ETIQUETTE">Description</span><textarea v-model="offre.description" maxlength="500" rows="2" :class="CHAMP" name="description"></textarea></label>
        <fieldset><legend :class="ETIQUETTE">Modules compris</legend><label v-for="(nom, code) in etat.modules" :key="code" class="flex items-center gap-2 min-h-10 text-sm font-body text-gray-700"><input v-model="offre.modules" type="checkbox" :value="code" class="w-4 h-4 rounded border-gray-300"> {{ nom }}</label></fieldset>
        <label class="flex items-center gap-2 min-h-10 text-sm font-body text-gray-700"><input v-model="offre.actif" type="checkbox" class="w-4 h-4 rounded border-gray-300"> Proposée aux organisations</label>
        <div v-if="refus.length" class="text-sm text-red-700 font-body" role="alert"><p v-for="m in refus" :key="m">{{ m }}</p></div>
      </form>
      <template #footer><AppButton type="button" variant="ghost" @click="offre = null">Annuler</AppButton><AppButton type="submit" form="form-offre" :loading="enCours === 'offre'">Enregistrer</AppButton></template>
    </AppModal>

    <AppModal :show="!!cible" :title="cible?.abonnement ? 'Changer d’offre' : 'Abonner l’organisation'" size="sm" @close="cible = null">
      <form v-if="cible && etat" id="form-souscrire" class="space-y-4" @submit.prevent="souscrire">
        <p class="text-sm font-body text-gray-700"><strong>{{ cible.nom }}</strong><template v-if="cible.abonnement"> : la période déjà couverte ne change pas, l’échéance en attente est refaite au nouveau prix.</template></p>
        <label class="block"><span :class="ETIQUETTE">Offre</span><select v-model="souscription.offre_id" required :class="CHAMP" name="offre_id"><option v-for="o in offresOuvertes" :key="o.id" :value="o.id">{{ o.nom }}</option></select></label>
        <label class="block"><span :class="ETIQUETTE">Règlement</span><select v-model="souscription.periodicite" :class="CHAMP" name="periodicite"><option value="MENSUEL">Tous les mois</option><option value="ANNUEL">Tous les ans</option></select></label>
        <label v-if="!cible.abonnement" class="block"><span :class="ETIQUETTE">Jours d’essai</span><input v-model.number="souscription.essai_jours" type="number" required min="0" max="180" :class="CHAMP" name="essai_jours"></label>
        <div v-if="refus.length" class="text-sm text-red-700 font-body" role="alert"><p v-for="m in refus" :key="m">{{ m }}</p></div>
      </form>
      <template #footer><AppButton type="button" variant="ghost" @click="cible = null">Annuler</AppButton><AppButton type="submit" form="form-souscrire" :loading="enCours === 'souscrire'">Enregistrer</AppButton></template>
    </AppModal>

    <AppModal :show="!!aRegler" title="Enregistrer le règlement" size="sm" @close="aRegler = null">
      <form v-if="aRegler && etat" id="form-regler" class="space-y-4" @submit.prevent="regler">
        <p class="text-sm font-body text-gray-700">{{ prixFr(aRegler.montant, etat.devise) }}, du {{ dateFr(aRegler.du) }} au {{ dateFr(aRegler.au) }}. Enregistrez-le seulement une fois l’argent reçu : il ne se modifie plus.</p>
        <label class="block"><span :class="ETIQUETTE">Reçu le</span><input v-model="reglement.reglee_le" type="date" required :max="aujourdhui()" :class="CHAMP" name="reglee_le"></label>
        <label class="block"><span :class="ETIQUETTE">Référence du virement ou du reçu</span><input v-model="reglement.reference" required maxlength="100" :class="CHAMP" name="reference"></label>
        <div v-if="refus.length" class="text-sm text-red-700 font-body" role="alert"><p v-for="m in refus" :key="m">{{ m }}</p></div>
      </form>
      <template #footer><AppButton type="button" variant="ghost" @click="aRegler = null">Annuler</AppButton><AppButton type="submit" form="form-regler" :loading="enCours === 'regler'">Enregistrer</AppButton></template>
    </AppModal>

    <DialogueMotif :show="!!aResilier" titre="Résilier l’abonnement" question="Pourquoi le résilier ?" action="Résilier" danger :en-cours="enCours === 'resilier'" :erreurs="erreurs" @close="aResilier = null" @envoyer="resilier">
      <p class="text-sm font-body text-gray-700"><strong>{{ aResilier?.nom }}</strong> garde son accès, sans limite d’offre. Pour le fermer, suspendez l’organisation.</p>
    </DialogueMotif>
  </AppLayout>
</template>
