<script setup lang="ts">
/** Prévu contre réalisé, délais, et points à regarder. Un signalement pose une question ; il ne bloque rien. */
import { computed, onMounted, ref } from 'vue'
import AppLayout from '@/components/shared/AppLayout.vue'
import AppBadge from '@/components/shared/AppBadge.vue'
import AppButton from '@/components/shared/AppButton.vue'
import AppCard from '@/components/shared/AppCard.vue'
import DialogueMotif from '@/components/terrain/DialogueMotif.vue'
import EcranListe from '@/components/terrain/EcranListe.vue'
import { analysesService } from '@/services/analyses'
import { getErrorMessage } from '@/composables/useApi'
import { useActions } from '@/composables/useActions'
import { useAuth } from '@/composables/useAuth'
import { CHAMP, ETIQUETTE, dateFr, montantFr, periodeFr } from '@/utils/mission'
import type { Analyse, Signalement } from '@/types'

const { can } = useAuth()
const { enCours, erreurs, agir } = useActions()
const a = ref<Analyse | null>(null)
const points = ref<Signalement[]>([])
const du = ref('')
const au = ref('')
const loading = ref(true)
const echec = ref('')

let derniere = 0
async function charger() {
  const moi = ++derniere
  echec.value = ''
  try {
    const p = { du: du.value, au: au.value }
    const [analyse, signalements] = await Promise.all([analysesService.lire(p), analysesService.signalements(p)])
    if (moi !== derniere) return
    a.value = analyse
    points.value = signalements
    du.value = analyse.du
    au.value = analyse.au
  } catch (e) {
    if (moi === derniere) echec.value = getErrorMessage(e, 'Impossible de charger les analyses.')
  } finally {
    if (moi === derniere) loading.value = false
  }
}
onMounted(charger)

const TYPES: Record<Signalement['type'], string> = { DOUBLON: 'Doublon possible', MONTANT: 'Montant inhabituel', DATES: 'Hors des dates', RAPPORT: 'Rapport à recouper' }
const ouverts = computed(() => points.value.filter((p) => !p.examen).length)
const jours = (n: number | null) => (n == null ? '—' : `${n.toLocaleString('fr-FR')} j`)
const ecart = computed(() => (a.value?.prevu ? Math.round(((a.value.realise - a.value.prevu) / a.value.prevu) * 100) : null))
const chiffres = computed(() => a.value === null ? [] : [
  ['Prévu', montantFr(a.value.prevu)], ['Réalisé', `${montantFr(a.value.realise)}${ecart.value === null ? '' : ` (${ecart.value > 0 ? '+' : ''}${ecart.value} %)`}`],
  ['Frais prévus', montantFr(a.value.frais_prevus)], ['Frais retenus', montantFr(a.value.frais)],
  ['Demande → approbation', jours(a.value.delais.approbation)], ['Retour → rapport', jours(a.value.delais.rapport)], ['Retour → liquidation', jours(a.value.delais.liquidation)],
])

const aExaminer = ref<Signalement | null>(null)
async function examiner(motif: string) {
  if (await agir('examiner', () => analysesService.examiner(aExaminer.value!.cle, motif, { du: du.value, au: au.value }), 'Examen enregistré.')) {
    aExaminer.value = null
    await charger()
  }
}
</script>

<template>
  <AppLayout title="Prévu et réalisé" subtitle="Missions parties dans la période">
    <div class="max-w-5xl mx-auto space-y-5">
      <EcranListe :echec="echec" :loading="loading" :vide="!a" texte-vide="Rien à afficher." @recharger="charger">
        <template v-if="a">
          <AppCard>
            <form class="grid grid-cols-1 sm:grid-cols-3 gap-4 items-end" @submit.prevent="charger">
              <label class="block"><span :class="ETIQUETTE">Départs du</span><input v-model="du" type="date" required :max="au" name="du" :class="CHAMP"></label>
              <label class="block"><span :class="ETIQUETTE">au</span><input v-model="au" type="date" required :min="du" name="au" :class="CHAMP"></label>
              <AppButton type="submit" variant="outline">Afficher</AppButton>
            </form>
            <p class="mt-3 text-sm font-body text-gray-600">{{ a.missions }} mission(s), dont {{ a.arretees }} entièrement liquidée(s). Seules celles-ci comptent dans la comparaison ; les délais sont des médianes.</p>
            <dl class="mt-3 grid grid-cols-1 sm:grid-cols-2 gap-x-6 text-sm font-body">
              <div v-for="[l, v] in chiffres" :key="l" class="flex justify-between gap-3 py-1.5 border-b border-gray-50"><dt class="text-gray-500">{{ l }}</dt><dd class="font-display font-semibold text-gray-800 text-right">{{ v }}</dd></div>
            </dl>
          </AppCard>

          <AppCard>
            <h2 class="font-display font-bold text-gray-800">Points à regarder <span class="font-normal text-gray-500">({{ ouverts }})</span></h2>
            <p class="mt-1 text-sm font-body text-gray-600">Des règles simples repèrent ce qui mérite une question. Rien n’est bloqué, et un signalement n’est pas une faute.</p>
            <p v-if="!points.length" class="mt-3 text-sm font-body text-gray-500">Rien à signaler sur cette période.</p>
            <ul v-else class="mt-2 divide-y divide-gray-100">
              <li v-for="p in points" :key="p.cle" class="py-3 text-sm font-body" :data-test="p.type">
                <div class="flex flex-wrap items-center gap-2"><AppBadge :variant="p.examen ? 'neutral' : 'warning'">{{ TYPES[p.type] }}</AppBadge><span class="font-display font-semibold text-gray-800 min-w-0 break-words">{{ p.agent }}, {{ p.objet }}</span></div>
                <p class="mt-1 text-gray-700 break-words">{{ p.detail }}</p>
                <p v-if="p.examen" class="mt-1 text-gray-500 break-words">Examiné par {{ p.examen.par }}, le {{ dateFr(p.examen.le) }} : « {{ p.examen.motif }} »</p>
                <div class="mt-1 flex flex-wrap items-center gap-2">
                  <router-link v-if="can('liquidations.consulter')" :to="`/dossiers/${p.mission_id}`" class="min-h-10 inline-flex items-center pr-3 font-display font-semibold text-marque-600 hover:underline">Ouvrir le dossier</router-link>
                  <AppButton v-if="can('depenses.verifier')" size="sm" variant="outline" @click="erreurs = {}; aExaminer = p">{{ p.examen ? 'Revoir la conclusion' : 'Consigner l’examen' }}</AppButton>
                </div>
              </li>
            </ul>
          </AppCard>

          <AppCard v-if="a.natures.length">
            <h2 class="font-display font-bold text-gray-800 mb-2">Dépenses retenues par nature</h2>
            <ul class="text-sm font-body"><li v-for="n in a.natures" :key="n.nature" class="flex justify-between gap-3 py-1.5 border-b border-gray-50"><span class="text-gray-600">{{ n.nature }} ({{ n.nombre }})</span><span class="text-gray-800 text-right">{{ montantFr(n.total) }}</span></li></ul>
          </AppCard>

          <AppCard v-if="a.lignes.length">
            <h2 class="font-display font-bold text-gray-800 mb-2">Mission par mission</h2>
            <ul class="divide-y divide-gray-100 text-sm font-body">
              <li v-for="l in a.lignes" :key="l.mission_id" class="py-3 min-w-0 break-words">
                <p class="font-display font-semibold text-gray-800">{{ l.objet }}</p>
                <p class="text-xs text-gray-500">{{ l.destination }}, {{ periodeFr(l.date_depart, l.date_retour) }}</p>
                <p class="mt-1 text-gray-700">Prévu {{ montantFr(l.prevu) }}, {{ l.realise == null ? 'liquidation en cours' : `réalisé ${montantFr(l.realise)}` }} · {{ l.jours_prevus }} jour(s) prévu(s)<template v-if="l.jours_realises != null">, {{ l.jours_realises }} réalisé(s)</template></p>
              </li>
            </ul>
          </AppCard>
        </template>
      </EcranListe>
    </div>
    <DialogueMotif :show="!!aExaminer" titre="Consigner l’examen" question="Ce que vous avez vérifié et conclu" action="Enregistrer" :en-cours="enCours === 'examiner'" :erreurs="erreurs" @close="aExaminer = null" @envoyer="examiner">
      <p class="text-sm font-body text-gray-700 break-words">{{ aExaminer?.detail }}</p>
    </DialogueMotif>
  </AppLayout>
</template>
