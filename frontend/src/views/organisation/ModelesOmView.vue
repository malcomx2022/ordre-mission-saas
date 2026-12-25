<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import AppLayout from '@/components/shared/AppLayout.vue'
import AppCard from '@/components/shared/AppCard.vue'
import AppAlert from '@/components/shared/AppAlert.vue'
import AppBadge from '@/components/shared/AppBadge.vue'
import AppButton from '@/components/shared/AppButton.vue'
import AppModal from '@/components/shared/AppModal.vue'
import { organisationService } from '@/services/organisation'
import { saveBlob } from '@/services/http'
import { getErrorMessage, getValidationErrors } from '@/composables/useApi'
import { chargerReferentiels } from '@/composables/useReferentiels'
import { useToast } from '@/composables/useToast'
import { CHAMP, ETIQUETTE, dateFr } from '@/utils/mission'
import type { ContenuModele, EtatModeles, ModeleOm } from '@/types'

const toast = useToast()
const etat = ref<EtatModeles | null>(null)
const choisi = ref<number | null>(null)
const nom = ref('')
const contenu = ref<ContenuModele>({ titre: '', numerotation: '', blocs: [], champs_obligatoires: [], mentions: '' })
const modifie = ref(false)
const enCours = ref('')
const erreurs = ref<string[]>([])
const echec = ref('')
const creation = ref(false)
const nouveauNom = ref('')

const modele = computed(() => etat.value?.modeles.find((m) => m.id === choisi.value) ?? null)

function choisir(m: ModeleOm) {
  choisi.value = m.id
  nom.value = m.nom
  const c = (m.brouillon ?? m.publiee)?.contenu
  if (c) contenu.value = { langue: 'fr', ...c, blocs: [...c.blocs], champs_obligatoires: [...c.champs_obligatoires] }
  modifie.value = false
  erreurs.value = []
}
async function charger(garder: number | null = choisi.value) {
  try {
    etat.value = await organisationService.modeles()
    const m = etat.value.modeles.find((x) => x.id === garder) ?? etat.value.modeles[0]
    if (m) choisir(m)
  } catch (e) {
    echec.value = getErrorMessage(e, 'Impossible de charger les modèles.')
  }
}
onMounted(() => charger())

async function agir(cle: string, action: () => Promise<number | void>, message?: string) {
  enCours.value = cle
  erreurs.value = []
  try {
    const id = await action()
    if (message) {
      toast.success(message)
      await Promise.all([charger(id ?? choisi.value), chargerReferentiels(true)])
    }
  } catch (e) {
    erreurs.value = [...new Set(Object.values(getValidationErrors(e)).flat())]
    if (!erreurs.value.length) toast.error(getErrorMessage(e))
  } finally {
    enCours.value = ''
  }
}
const enregistrer = () => agir('enregistrer', async () => { await organisationService.enregistrerModele(choisi.value!, nom.value.trim(), contenu.value) }, 'Brouillon enregistré.')
const publier = () => agir('publier', async () => {
  if (modifie.value || !modele.value?.brouillon) await organisationService.enregistrerModele(choisi.value!, nom.value.trim(), contenu.value)
  await organisationService.publierModele(choisi.value!)
}, 'Version publiée : elle s’applique aux prochains ordres.')
const apercu = () => agir('apercu', async () => saveBlob(await organisationService.apercuModele(contenu.value), 'apercu-ordre.pdf'))
const regler = (parDefaut: boolean, actif: boolean) => agir('regler', () => organisationService.reglerModele(choisi.value!, parDefaut, actif), 'Modèle mis à jour.')
const creer = () => agir('creer', async () => {
  const m = await organisationService.creerModele(nouveauNom.value.trim())
  creation.value = false
  nouveauNom.value = ''
  return m.id
}, 'Modèle créé.')

function deplacer(i: number, sens: -1 | 1) {
  const [b] = contenu.value.blocs.splice(i, 1)
  contenu.value.blocs.splice(i + sens, 0, b!)
  modifie.value = true
}
const libelleBloc = (code: string) => etat.value?.blocs.find((b) => b.code === code)?.libelle ?? code
const blocsAbsents = computed(() => etat.value?.blocs.filter((b) => !contenu.value.blocs.includes(b.code)) ?? [])
const ICONE = 'w-10 h-10 rounded-lg text-gray-500 hover:bg-gray-100 disabled:opacity-30'
</script>

<template>
  <AppLayout title="Modèles d’ordre de mission" subtitle="Le document que vos agents emportent">
    <template #header-actions><AppButton variant="outline" @click="creation = true">+ Nouveau modèle</AppButton></template>
    <div class="max-w-5xl mx-auto space-y-5">
      <AppAlert v-if="echec" type="error" role="alert">{{ echec }}</AppAlert>
      <p v-else-if="!etat" class="text-center text-sm text-gray-400 font-body py-10">Chargement…</p>
      <template v-else>
        <div v-if="etat.modeles.length > 1" class="flex flex-wrap gap-2" role="group" aria-label="Choisir un modèle">
          <button v-for="m in etat.modeles" :key="m.id" type="button" :aria-pressed="m.id === choisi" class="min-h-10 px-4 rounded-xl text-sm font-display font-semibold" :class="m.id === choisi ? 'bg-marque-500 text-white' : 'bg-white border border-gray-200 text-gray-700 hover:bg-gray-50'" @click="choisir(m)">{{ m.nom }}</button>
        </div>
        <AppCard v-if="modele">
          <div class="flex flex-wrap items-center gap-2 mb-1">
            <AppBadge v-if="modele.publiee" variant="success">Version {{ modele.publiee.version }} en vigueur</AppBadge><AppBadge v-else variant="neutral">Jamais publié</AppBadge>
            <AppBadge v-if="modele.brouillon" variant="warning">Brouillon en cours</AppBadge>
            <AppBadge v-if="modele.par_defaut" variant="info">Par défaut</AppBadge>
            <AppBadge v-if="!modele.actif" variant="neutral">Désactivé</AppBadge>
          </div>
          <p class="text-xs font-body text-gray-500 mb-4"><template v-if="modele.publiee">Publiée le {{ dateFr(modele.publiee.publie_le) }}<template v-if="modele.publiee.publie_par"> par {{ modele.publiee.publie_par }}</template>. </template>Un ordre déjà émis garde la version de son émission.</p>
          <AppAlert v-if="erreurs.length" type="error" class="mb-4" role="alert"><p v-for="m in erreurs" :key="m">{{ m }}</p></AppAlert>

          <form class="space-y-5" @submit.prevent="enregistrer" @input="modifie = true" @change="modifie = true">
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <label class="block"><span :class="ETIQUETTE">Nom du modèle *</span><input v-model="nom" required maxlength="120" :class="CHAMP"></label>
              <label class="block"><span :class="ETIQUETTE">Titre du document *</span><input v-model="contenu.titre" required maxlength="120" :class="CHAMP" name="titre"></label>
              <label class="block"><span :class="ETIQUETTE">Langue du document</span><select v-model="contenu.langue" :class="CHAMP" name="langue"><option value="fr">Français</option><option value="en">English</option><option value="pt">Português</option></select></label>
              <label class="block"><span :class="ETIQUETTE">Numérotation *</span><input v-model="contenu.numerotation" required maxlength="60" :class="CHAMP" class="font-mono" name="numerotation">
                <span class="text-[11px] text-gray-500 break-words">{NUMERO} est obligatoire. Au choix : {SIGLE}, {ANNEE}, {MOIS}.</span></label>
            </div>
            <div>
              <p class="text-sm font-display font-semibold text-gray-800 mb-2">Rubriques, dans l’ordre du document</p>
              <ol class="space-y-1">
                <li v-for="(b, i) in contenu.blocs" :key="b" class="flex items-center justify-between gap-2 border border-gray-200 rounded-xl pl-4 pr-1 text-sm font-body text-gray-800">
                  <span class="min-w-0 break-words">{{ libelleBloc(b) }}</span>
                  <span class="shrink-0 flex">
                    <button type="button" :class="ICONE" :disabled="i === 0" :aria-label="`Monter ${libelleBloc(b)}`" @click="deplacer(i, -1)">↑</button>
                    <button type="button" :class="ICONE" :disabled="i === contenu.blocs.length - 1" :aria-label="`Descendre ${libelleBloc(b)}`" @click="deplacer(i, 1)">↓</button>
                    <button type="button" :class="ICONE" :disabled="contenu.blocs.length === 1" :aria-label="`Retirer ${libelleBloc(b)}`" @click="contenu.blocs.splice(i, 1); modifie = true">✕</button>
                  </span>
                </li>
              </ol>
              <div v-if="blocsAbsents.length" class="flex flex-wrap gap-2 mt-2"><button v-for="b in blocsAbsents" :key="b.code" type="button" class="min-h-10 px-3 rounded-lg text-sm font-display font-semibold text-marque-600 hover:bg-marque-50" @click="contenu.blocs.push(b.code); modifie = true">+ {{ b.libelle }}</button></div>
            </div>
            <fieldset>
              <legend class="text-sm font-display font-semibold text-gray-800">Informations exigées avant l’envoi d’une demande</legend>
              <div class="grid grid-cols-1 sm:grid-cols-2 mt-1"><label v-for="c in etat.champs" :key="c.code" class="min-h-10 flex items-center gap-2 text-sm font-body text-gray-700"><input v-model="contenu.champs_obligatoires" type="checkbox" :value="c.code" class="w-4 h-4 rounded border-gray-300 text-marque-500"> {{ c.libelle }}</label></div>
            </fieldset>
            <label class="block"><span :class="ETIQUETTE">Mentions en bas de document</span><textarea v-model="contenu.mentions" rows="3" maxlength="3000" :class="CHAMP"></textarea></label>
            <div class="flex flex-wrap justify-end gap-3">
              <AppButton type="button" variant="ghost" :loading="enCours === 'apercu'" :disabled="!!enCours" @click="apercu">Aperçu PDF</AppButton>
              <AppButton type="submit" variant="outline" :loading="enCours === 'enregistrer'" :disabled="!!enCours">Enregistrer le brouillon</AppButton>
              <AppButton type="button" :loading="enCours === 'publier'" :disabled="!!enCours" data-test="publier" @click="($event.currentTarget as HTMLButtonElement).form!.reportValidity() && publier()">Publier</AppButton>
            </div>
          </form>
          <div v-if="modele.publiee && !modele.par_defaut" class="mt-5 pt-4 border-t border-gray-100 flex flex-wrap gap-3">
            <AppButton v-if="modele.actif" size="sm" variant="ghost" :disabled="!!enCours" @click="regler(true, true)">Utiliser par défaut</AppButton>
            <AppButton size="sm" variant="ghost" :disabled="!!enCours" @click="regler(false, !modele.actif)">{{ modele.actif ? 'Désactiver' : 'Réactiver' }}</AppButton>
          </div>
        </AppCard>
      </template>
    </div>
    <AppModal :show="creation" title="Nouveau modèle" size="sm" @close="creation = false">
      <form id="form-modele" @submit.prevent="creer"><label class="block"><span :class="ETIQUETTE">Nom *</span><input v-model="nouveauNom" required maxlength="120" placeholder="ex. Mission à l’étranger" :class="CHAMP"></label>
        <p v-for="m in erreurs" :key="m" class="text-[11px] text-red-600 mt-1">{{ m }}</p></form>
      <template #footer><AppButton variant="ghost" @click="creation = false">Annuler</AppButton><AppButton type="submit" form="form-modele" :loading="enCours === 'creer'">Créer</AppButton></template>
    </AppModal>
  </AppLayout>
</template>
