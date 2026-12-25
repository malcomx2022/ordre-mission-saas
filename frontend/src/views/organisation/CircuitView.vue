<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import AppLayout from '@/components/shared/AppLayout.vue'
import AppCard from '@/components/shared/AppCard.vue'
import AppAlert from '@/components/shared/AppAlert.vue'
import AppBadge from '@/components/shared/AppBadge.vue'
import AppButton from '@/components/shared/AppButton.vue'
import AppCombobox from '@/components/shared/AppCombobox.vue'
import { organisationService } from '@/services/organisation'
import { demandesService } from '@/services/demandes'
import { getErrorMessage, getValidationErrors } from '@/composables/useApi'
import { useReferentiels, zoneLabel, zoneParDefaut } from '@/composables/useReferentiels'
import { useToast } from '@/composables/useToast'
import { CHAMP, ETIQUETTE, dateFr, montantFr } from '@/utils/mission'
import { enDevise } from '@/composables/usePays'
import type { CircuitEtape, EtatCircuit, Simulation } from '@/types'

const toast = useToast()
const { zones, projets } = useReferentiels()

const etat = ref<EtatCircuit | null>(null)
const etapes = ref<CircuitEtape[]>([])
const edition = ref(false)
const enCours = ref(false)
const erreurs = ref<string[]>([])
const echec = ref('')
const essai = ref<Simulation | null>(null)
const cas = ref({ montant: 100000, zone_code: zoneParDefaut(), projet_id: null as number | null, agent_id: null as number | null })
/** Saisie non encore enregistrée : l'essai et la publication portent sur le brouillon du serveur. */
const modifie = ref(false)

const copie = (e: CircuitEtape[]) => JSON.parse(JSON.stringify(e)) as CircuitEtape[]

async function charger() {
  echec.value = ''
  try {
    etat.value = await organisationService.circuit()
    edition.value = !!etat.value.brouillon || !etat.value.publie
    etapes.value = copie((etat.value.brouillon ?? etat.value.publie)?.etapes ?? [])
    modifie.value = false
  } catch (e) {
    echec.value = getErrorMessage(e, 'Impossible de charger le circuit.')
  }
}
onMounted(charger)

async function agir(action: () => Promise<unknown>, message?: string) {
  enCours.value = true
  erreurs.value = []
  try {
    await action()
    if (message) { toast.success(message); await charger() }
  } catch (e) {
    erreurs.value = [...new Set(Object.values(getValidationErrors(e)).flat())]
    if (!erreurs.value.length) toast.error(getErrorMessage(e))
  } finally {
    enCours.value = false
  }
}
function envoi(): CircuitEtape[] {
  return etapes.value.map((e) => ({
    libelle: e.libelle, approbateur: e.approbateur,
    role: e.approbateur === 'ROLE' ? e.role : null, utilisateur_id: e.approbateur === 'UTILISATEUR' ? e.utilisateur_id : null,
    montant_min: Number(e.montant_min) || null, zones: e.zones ?? [], projets: e.projets ?? [], sur_projet: !!e.sur_projet,
  }))
}
const enregistrer = () => agir(() => organisationService.enregistrerCircuit(envoi()), 'Brouillon enregistré.')
const publier = () => agir(async () => {
  if (modifie.value || !etat.value?.brouillon) await organisationService.enregistrerCircuit(envoi())
  await organisationService.publierCircuit()
}, 'Circuit publié : il s’applique aux prochaines demandes.')
const abandonner = () => agir(() => organisationService.abandonnerCircuit(), 'Modifications abandonnées.')
const essayer = () => agir(async () => {
  if (edition.value && modifie.value) {
    etat.value!.brouillon = await organisationService.enregistrerCircuit(envoi())
    modifie.value = false
  }
  essai.value = await organisationService.simulerCircuit({ ...cas.value, montant: Number(cas.value.montant) || 0 })
})

function ajouter() {
  etapes.value.push({ libelle: '', approbateur: 'RESPONSABLE', role: null, utilisateur_id: null, montant_min: null, zones: [], projets: [], sur_projet: false })
  modifie.value = true
}
function deplacer(i: number, sens: -1 | 1) {
  const [e] = etapes.value.splice(i, 1)
  etapes.value.splice(i + sens, 0, e!)
  modifie.value = true
}
const anomalies = computed(() => (modifie.value ? [] : (etat.value?.brouillon ?? etat.value?.publie)?.anomalies ?? []))

function qui(e: CircuitEtape): string {
  if (e.approbateur === 'RESPONSABLE') return 'Le responsable hiérarchique du demandeur'
  if (e.approbateur === 'ROLE') return etat.value?.profils.find((p) => p.code === e.role)?.libelle ?? e.role ?? '—'
  return etat.value?.comptes.find((c) => c.id === e.utilisateur_id)?.nom ?? 'Compte introuvable'
}
function quand(e: CircuitEtape): string {
  const c: string[] = []
  if (e.montant_min) c.push(`à partir de ${montantFr(e.montant_min)}`)
  if (e.zones?.length) c.push(`zones ${e.zones.map(zoneLabel).join(', ')}`)
  if (e.projets?.length) c.push(`projets ${e.projets.map((id) => projets.value.find((p) => p.id === id)?.libelle ?? id).join(', ')}`)
  else if (e.sur_projet) c.push('missions rattachées à un projet')
  return c.length ? `Seulement : ${c.join(' ; ')}` : 'Toutes les demandes'
}
const chercher = async (q: string) => (await demandesService.agents(q)).map((a) => ({ value: a.id, label: a.nom, hint: a.matricule }))
const ICONE = 'w-10 h-10 rounded-lg text-gray-500 hover:bg-gray-100 disabled:opacity-30'
</script>

<template>
  <AppLayout title="Circuit d’approbation" subtitle="Qui autorise une mission, et dans quel ordre">
    <div class="max-w-5xl mx-auto space-y-5">
      <AppAlert v-if="echec" type="error" role="alert">{{ echec }}</AppAlert>
      <p v-else-if="!etat" class="text-center text-sm text-gray-400 font-body py-10">Chargement…</p>
      <template v-else>
        <AppAlert v-if="erreurs.length" type="error" role="alert"><p v-for="m in erreurs" :key="m">{{ m }}</p></AppAlert>
        <AppAlert v-if="anomalies.length" type="warning"><p v-for="a in anomalies" :key="a">{{ a }}</p></AppAlert>

        <AppCard>
          <div class="flex flex-wrap items-start justify-between gap-3 mb-4">
            <div class="min-w-0">
              <h2 class="font-display font-bold text-gray-800">Étapes <AppBadge :variant="edition ? 'warning' : 'success'">{{ edition ? 'Brouillon' : `Version ${etat.publie?.version} en vigueur` }}</AppBadge></h2>
              <p class="text-xs font-body text-gray-500 mt-1">
                <template v-if="etat.publie">Version {{ etat.publie.version }} publiée le {{ dateFr(etat.publie.publie_le) }}<template v-if="etat.publie.publie_par"> par {{ etat.publie.publie_par }}</template>.</template>
                Les demandes déjà envoyées gardent le circuit de leur envoi.
              </p>
            </div>
            <AppButton v-if="!edition" size="sm" @click="edition = true">Modifier le circuit</AppButton>
          </div>

          <ol v-if="!edition" class="space-y-3">
            <li v-for="(e, i) in etapes" :key="i" class="border border-gray-200 rounded-xl p-4 text-sm font-body">
              <p class="font-display font-semibold text-gray-800 break-words">{{ i + 1 }}. {{ e.libelle }}</p>
              <p class="text-gray-700 break-words">{{ qui(e) }}</p><p class="text-xs text-gray-500 break-words">{{ quand(e) }}</p>
            </li>
          </ol>
          <form v-else id="form-circuit" @submit.prevent="enregistrer" @input="modifie = true" @change="modifie = true">
            <ol class="space-y-4">
              <li v-for="(e, i) in etapes" :key="i" class="border border-gray-200 rounded-xl p-4">
                <div class="flex items-center justify-between mb-2">
                  <p class="font-display font-semibold text-sm text-gray-800">Étape {{ i + 1 }}</p>
                  <div class="flex -mr-2">
                    <button type="button" :class="ICONE" :disabled="i === 0" :aria-label="`Monter l’étape ${i + 1}`" @click="deplacer(i, -1)">↑</button>
                    <button type="button" :class="ICONE" :disabled="i === etapes.length - 1" :aria-label="`Descendre l’étape ${i + 1}`" @click="deplacer(i, 1)">↓</button>
                    <button type="button" :class="ICONE" class="hover:!text-red-600" :disabled="etapes.length === 1" :aria-label="`Retirer l’étape ${i + 1}`" @click="etapes.splice(i, 1); modifie = true">✕</button>
                  </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                  <label class="sm:col-span-2 block"><span :class="ETIQUETTE">Intitulé, repris sur l’ordre *</span><input v-model="e.libelle" required maxlength="120" placeholder="ex. Accord du responsable" :class="CHAMP"></label>
                  <label class="block"><span :class="ETIQUETTE">Qui décide *</span>
                    <select v-model="e.approbateur" :class="CHAMP"><option value="RESPONSABLE">Le responsable hiérarchique</option><option value="ROLE">Un profil</option><option value="UTILISATEUR">Une personne précise</option></select>
                  </label>
                  <label v-if="e.approbateur === 'ROLE'" class="block"><span :class="ETIQUETTE">Profil *</span>
                    <select v-model="e.role" required :class="CHAMP"><option :value="null" disabled>Choisir…</option><option v-for="p in etat.profils" :key="p.code" :value="p.code">{{ p.libelle }}</option></select>
                  </label>
                  <label v-else-if="e.approbateur === 'UTILISATEUR'" class="block"><span :class="ETIQUETTE">Personne *</span>
                    <select v-model="e.utilisateur_id" required :class="CHAMP"><option :value="null" disabled>Choisir…</option><option v-for="c in etat.comptes" :key="c.id" :value="c.id">{{ c.nom }} ({{ c.profil }})</option></select>
                  </label>
                </div>
                <fieldset class="mt-4 pt-3 border-t border-gray-100">
                  <legend class="sr-only">Conditions de l’étape {{ i + 1 }}</legend>
                  <p class="text-xs font-body text-gray-500 mb-3">Conditions (sans condition, l’étape s’applique à toutes les demandes)</p>
                  <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <label class="block"><span :class="ETIQUETTE">À partir d’un montant estimé de {{ enDevise }}</span><input v-model.number="e.montant_min" type="number" min="0" placeholder="Tout montant" :class="CHAMP"></label>
                    <label class="min-h-10 flex items-center gap-2 text-sm font-body text-gray-700 sm:pt-5"><input v-model="e.sur_projet" type="checkbox" class="w-4 h-4 rounded border-gray-300 text-marque-500"> Missions rattachées à un projet</label>
                    <div class="sm:col-span-2"><p :class="ETIQUETTE">Zones</p>
                      <div class="flex flex-wrap gap-x-4"><label v-for="z in zones" :key="z.code" class="min-h-10 inline-flex items-center gap-2 text-sm font-body text-gray-700"><input v-model="e.zones" type="checkbox" :value="z.code" class="w-4 h-4 rounded border-gray-300 text-marque-500"> {{ z.libelle_court || z.libelle }}</label></div>
                    </div>
                    <div v-if="projets.length" class="sm:col-span-2"><p :class="ETIQUETTE">Projets précis</p>
                      <div class="flex flex-wrap gap-x-4"><label v-for="p in projets" :key="p.id" class="min-h-10 inline-flex items-center gap-2 text-sm font-body text-gray-700"><input v-model="e.projets" type="checkbox" :value="p.id" class="w-4 h-4 rounded border-gray-300 text-marque-500"> {{ p.libelle }}</label></div>
                    </div>
                  </div>
                </fieldset>
              </li>
            </ol>
            <button v-if="etapes.length < 10" type="button" class="min-h-10 mt-3 px-3 -ml-3 rounded-lg text-sm font-display font-semibold text-marque-600 hover:bg-marque-50" @click="ajouter">+ Ajouter une étape</button>
            <div class="mt-4 flex flex-wrap justify-end gap-3">
              <AppButton v-if="etat.publie" variant="ghost" type="button" :disabled="enCours" @click="abandonner">Abandonner</AppButton>
              <AppButton variant="outline" type="submit" :disabled="enCours || !etapes.length">Enregistrer le brouillon</AppButton>
              <AppButton type="button" :loading="enCours" :disabled="!etapes.length" data-test="publier" @click="($event.currentTarget as HTMLButtonElement).form!.reportValidity() && publier()">Publier</AppButton>
            </div>
          </form>
        </AppCard>

        <AppCard class="!overflow-visible">
          <h2 class="font-display font-bold text-gray-800">Essayer le circuit</h2>
          <p class="text-xs font-body text-gray-500 mb-4">Décrivez une demande : vous verrez qui devra l’approuver{{ edition ? ', selon le brouillon' : '' }}.</p>
          <form class="grid grid-cols-1 sm:grid-cols-2 gap-4" @submit.prevent="essayer">
            <label class="block"><span :class="ETIQUETTE">Montant estimé {{ enDevise }}</span><input v-model.number="cas.montant" type="number" min="0" required :class="CHAMP" name="montant"></label>
            <label class="block"><span :class="ETIQUETTE">Zone</span><select v-model="cas.zone_code" required :class="CHAMP"><option v-for="z in zones" :key="z.code" :value="z.code">{{ z.libelle_court || z.libelle }}</option></select></label>
            <label v-if="projets.length" class="block"><span :class="ETIQUETTE">Projet</span><select v-model="cas.projet_id" :class="CHAMP"><option :value="null">Aucun</option><option v-for="p in projets" :key="p.id" :value="p.id">{{ p.libelle }}</option></select></label>
            <div><span :class="ETIQUETTE">Demandeur (pour trouver son responsable)</span><AppCombobox v-model="(cas.agent_id as number | null)" :fetcher="chercher" placeholder="Nom ou matricule…" /></div>
            <div class="sm:col-span-2 flex justify-end"><AppButton type="submit" variant="outline" :loading="enCours" data-test="essayer">Essayer</AppButton></div>
          </form>
          <ol v-if="essai" class="mt-4 space-y-2 text-sm font-body" data-test="resultat-essai">
            <li v-for="e in essai.etapes" :key="e.rang" class="border-l-4 pl-3" :class="!e.requise ? 'border-gray-200 text-gray-400' : e.approbateurs.length ? 'border-green-400' : 'border-red-400'">
              <strong class="break-words">{{ e.libelle }}</strong> :
              <template v-if="!e.requise">non requise</template>
              <template v-else-if="e.approbateurs.length">{{ e.approbateurs.join(', ') }}</template>
              <span v-else class="text-red-600">personne ne peut décider</span>
            </li>
          </ol>
        </AppCard>
      </template>
    </div>
  </AppLayout>
</template>
