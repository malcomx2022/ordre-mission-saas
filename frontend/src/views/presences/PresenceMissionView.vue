<script setup lang="ts">
/** Une mission vue par qui constate les présences : personnes, attestations de l'hôte, codes. */
import { onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import AppLayout from '@/components/shared/AppLayout.vue'
import AppAlert from '@/components/shared/AppAlert.vue'
import AppBadge from '@/components/shared/AppBadge.vue'
import AppButton from '@/components/shared/AppButton.vue'
import AppCard from '@/components/shared/AppCard.vue'
import CodeCarte from '@/components/terrain/CodeCarte.vue'
import DialogueMotif from '@/components/terrain/DialogueMotif.vue'
import LienAPartager from '@/components/terrain/LienAPartager.vue'
import PassageLigne from '@/components/terrain/PassageLigne.vue'
import { presencesService } from '@/services/terrain'
import { getErrorMessage } from '@/composables/useApi'
import { useActions } from '@/composables/useActions'
import { CHAMP, ETIQUETTE, aujourdhui, dateFr, periodeFr } from '@/utils/mission'
import { STATUTS_VISA, instantFr } from '@/utils/terrain'
import type { Passage, PresenceMission, SensPassage, VisaAccueil } from '@/types'

const id = Number(useRoute().params.id)
const m = ref<PresenceMission | null>(null)
const echec = ref('')
async function charger() {
  try { m.value = await presencesService.mission(id) } catch (e) { echec.value = getErrorMessage(e, 'Impossible d’ouvrir cette mission.') }
}
onMounted(charger)
const { enCours, erreurs, agir } = useActions()
async function faire(cle: string, action: () => Promise<unknown>, message: string) {
  const ok = await agir(cle, action, message)
  if (ok) await charger()
  return ok
}

// ── Validation exceptionnelle ──
const ordre = ref<PresenceMission['ordres'][number] | null>(null)
const exception = ref({ sens: 'ARRIVEE' as SensPassage, date: '', etape_id: null as number | null })
function ouvrirException(o: PresenceMission['ordres'][number]) {
  erreurs.value = {}
  exception.value = { sens: 'ARRIVEE', date: m.value!.date_depart, etape_id: m.value!.etapes[0]?.id ?? null }
  ordre.value = o
}
async function valider(motif: string) {
  if (await faire('valider', () => presencesService.valider(ordre.value!.id, { ...exception.value, motif }), 'Validation enregistrée.')) ordre.value = null
}

// ── Décision sur un passage signalé ──
const choix = ref<{ passage: Passage; confirme: boolean } | null>(null)
async function decider(motif: string) {
  const { passage, confirme } = choix.value!
  if (await faire('decider', () => presencesService.decider(passage.id, confirme, motif), 'Décision enregistrée.')) choix.value = null
}
const aExaminer = (p: Passage) => p.resultat === 'A_VERIFIER' || p.resultat === 'JUSTIFICATIF_REQUIS'
const arrive = (o: PresenceMission['ordres'][number]) => o.passages.some((p) => p.sens === 'ARRIVEE' && p.resultat === 'CORROBORE')

// ── Lien d'accueil, code de la mission ──
const visa = ref({ etape_id: null as number | null, contact_nom: '', contact_fonction: '' })
const nouveau = ref<VisaAccueil | null>(null)
const creerVisa = () => faire('visa', async () => {
  nouveau.value = await presencesService.creerVisa(id, { etape_id: visa.value.etape_id, contact_nom: visa.value.contact_nom.trim() || null, contact_fonction: visa.value.contact_fonction.trim() || null })
}, 'Lien prêt.')
const heures = ref(8)
const creerCode = () => faire('code', () => presencesService.creerCode({ mission_id: id, heures: heures.value }), 'Code prêt à afficher.')
</script>

<template>
  <AppLayout :title="m?.objet ?? 'Présences'" :subtitle="m ? `${m.destination} · ${periodeFr(m.date_depart, m.date_retour)}` : ''">
    <div class="max-w-5xl mx-auto space-y-5">
      <AppAlert v-if="echec" type="error" role="alert">{{ echec }} <router-link to="/presences" class="underline font-semibold">Retour aux présences</router-link></AppAlert>
      <p v-else-if="!m" class="text-center text-sm text-gray-400 font-body py-10">Chargement…</p>
      <template v-else>
        <AppAlert v-if="m.close" type="info">Dossier clos : plus aucun passage ne s’enregistre.</AppAlert>
        <AppAlert v-else-if="m.concerne" type="warning">Vous prenez part à cette mission : une autre personne constate les présences.</AppAlert>

        <AppCard v-for="o in m.ordres" :key="o.id">
          <div class="flex flex-wrap items-start justify-between gap-2">
            <h2 class="min-w-0 font-display font-bold text-gray-800 break-words">{{ o.agent }} <span class="font-body font-normal text-xs text-gray-500">{{ o.reference }}</span></h2>
            <AppBadge :variant="arrive(o) ? 'success' : 'warning'">{{ arrive(o) ? 'Arrivée constatée' : 'Arrivée à constater' }}</AppBadge>
          </div>
          <ul v-if="o.passages.length" class="divide-y divide-gray-100 mt-2">
            <li v-for="p in o.passages" :key="p.id" class="py-3">
              <PassageLigne :passage="p" />
              <div v-if="aExaminer(p) && !m.close && !m.concerne" class="mt-2 flex flex-wrap gap-2">
                <AppButton type="button" size="sm" @click="erreurs = {}; choix = { passage: p, confirme: true }">Constater</AppButton>
                <AppButton type="button" size="sm" variant="outline" @click="erreurs = {}; choix = { passage: p, confirme: false }">Écarter</AppButton>
              </div>
            </li>
          </ul>
          <p v-else class="text-sm font-body text-gray-500 mt-2">Aucun passage signalé.</p>
          <div v-if="!m.close && !m.concerne" class="mt-3 flex flex-wrap items-center gap-2">
            <AppButton type="button" size="sm" variant="outline" data-test="exception" @click="ouvrirException(o)">Valider sans autre preuve</AppButton>
            <AppButton v-if="arrive(o) && !o.attestation_versee" type="button" size="sm" variant="outline" :loading="enCours === `attestation-${o.id}`" @click="faire(`attestation-${o.id}`, () => presencesService.verserAttestation(o.id), 'Attestation versée : la comptabilité l’examinera.')">Verser l’attestation aux preuves</AppButton>
            <p v-if="o.attestation_versee" class="text-xs text-gray-500 font-body">Attestation versée aux preuves de paiement.</p>
          </div>
        </AppCard>
        <AppAlert v-if="Object.keys(erreurs).length && !ordre && !choix" type="error" role="alert"><p v-for="x in Object.values(erreurs).flat()" :key="x">{{ x }}</p></AppAlert>

        <AppCard>
          <h2 class="font-display font-bold text-gray-800">Attestations de l’hôte</h2>
          <p class="text-xs text-gray-500 font-body mt-1 mb-3">Un lien sans compte : la personne qui reçoit la mission confirme qui est venu, et quand.</p>
          <LienAPartager v-if="nouveau?.lien" :lien="nouveau.lien" :expire="nouveau.expire_le" class="mb-3" />
          <ul v-if="m.visas.length" class="divide-y divide-gray-100 text-sm font-body mb-3">
            <li v-for="v in m.visas" :key="v.id" class="py-3 flex flex-wrap items-center justify-between gap-2">
              <div class="min-w-0">
                <p class="text-gray-800 break-words">{{ v.lieu }}<template v-if="v.contact"> · {{ v.contact }}</template> <AppBadge :variant="STATUTS_VISA[v.etat].variant">{{ STATUTS_VISA[v.etat].label }}</AppBadge></p>
                <p v-if="v.etat === 'SIGNE'" class="text-xs text-gray-500 break-words">{{ v.signataire }}, {{ v.signataire_fonction }} : arrivée le {{ dateFr(v.arrivee) }}<template v-if="v.depart">, départ le {{ dateFr(v.depart) }}</template></p>
                <p v-else class="text-xs text-gray-500">Remis par {{ v.emis_par }}, valable jusqu’au {{ instantFr(v.expire_le) }}</p>
                <p v-if="v.observation" class="text-xs text-gray-600 break-words">« {{ v.observation }} »</p>
                <p v-if="v.intact === false" class="text-xs font-semibold text-red-700">Contenu altéré depuis la signature.</p>
              </div>
              <button v-if="v.etat === 'EN_ATTENTE' && !m.close" type="button" class="min-h-10 px-3 rounded-lg text-sm font-display font-semibold text-red-600 hover:bg-red-50" :disabled="!!enCours" @click="faire(`visa-${v.id}`, () => presencesService.retirerVisa(v.id), 'Lien retiré.')">Retirer</button>
            </li>
          </ul>
          <form v-if="!m.close && !m.concerne" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 items-end" @submit.prevent="creerVisa">
            <label v-if="m.etapes.length" class="block min-w-0"><span :class="ETIQUETTE">Étape</span><select v-model="visa.etape_id" :class="CHAMP" name="etape"><option :value="null">Toute la mission</option><option v-for="e in m.etapes" :key="e.id" :value="e.id">{{ e.lieu }}</option></select></label>
            <label class="block"><span :class="ETIQUETTE">Contact</span><input v-model="visa.contact_nom" maxlength="150" :class="CHAMP" name="contact_nom"></label>
            <label class="block"><span :class="ETIQUETTE">Fonction</span><input v-model="visa.contact_fonction" maxlength="150" :class="CHAMP" name="contact_fonction"></label>
            <AppButton type="submit" variant="outline" :loading="enCours === 'visa'">Créer un lien</AppButton>
          </form>
        </AppCard>

        <AppCard>
          <h2 class="font-display font-bold text-gray-800 mb-3">Codes de cette mission</h2>
          <ul v-if="m.qr.length" class="grid grid-cols-1 sm:grid-cols-2 gap-4 mb-4"><li v-for="c in m.qr" :key="c.id"><CodeCarte :code="c" :retrait="enCours === `code-${c.id}`" @retirer="faire(`code-${c.id}`, () => presencesService.retirerCode(c.id), 'Code retiré.')" /></li></ul>
          <form v-if="!m.close && !m.concerne" class="flex flex-wrap items-end gap-3" @submit.prevent="creerCode">
            <label class="block w-40"><span :class="ETIQUETTE">Durée (heures)</span><input v-model.number="heures" type="number" min="1" max="72" required :class="CHAMP" name="heures"></label>
            <AppButton type="submit" variant="outline" :loading="enCours === 'code'">Créer un code</AppButton>
          </form>
        </AppCard>
      </template>
    </div>

    <DialogueMotif :show="!!ordre" titre="Validation exceptionnelle" question="Sur quoi vous fondez-vous ? (10 caractères au moins)" :min="10" action="Valider" :en-cours="enCours === 'valider'" :erreurs="erreurs" @close="ordre = null" @envoyer="valider">
      <p class="text-sm font-body text-gray-600">Vous répondez par écrit du passage de {{ ordre?.agent }}. Réservez-la aux cas où ni code, ni lien, ni attestation n’étaient possibles.</p>
      <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
        <label class="block"><span :class="ETIQUETTE">Passage *</span><select v-model="exception.sens" :class="CHAMP" name="sens"><option value="ARRIVEE">Arrivée</option><option value="DEPART">Départ</option></select></label>
        <label class="block"><span :class="ETIQUETTE">Date *</span><input v-model="exception.date" type="date" required :max="aujourdhui()" :class="CHAMP" name="date"></label>
      </div>
      <label v-if="m && m.etapes.length > 1" class="block"><span :class="ETIQUETTE">Étape</span><select v-model="exception.etape_id" :class="CHAMP"><option v-for="e in m.etapes" :key="e.id" :value="e.id">{{ e.lieu }}</option></select></label>
    </DialogueMotif>
    <DialogueMotif :show="!!choix" :titre="choix?.confirme ? 'Constater cette présence' : 'Écarter ce passage'" question="Votre motif" :action="choix?.confirme ? 'Constater' : 'Écarter'" :danger="!choix?.confirme" :en-cours="enCours === 'decider'" :erreurs="erreurs" @close="choix = null" @envoyer="decider" />
  </AppLayout>
</template>
