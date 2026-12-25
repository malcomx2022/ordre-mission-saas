<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import AppLayout from '@/components/shared/AppLayout.vue'
import AppBadge from '@/components/shared/AppBadge.vue'
import AppButton from '@/components/shared/AppButton.vue'
import AppModal from '@/components/shared/AppModal.vue'
import { organisationService, type ListeReference } from '@/services/organisation'
import { getErrorMessage, getValidationErrors } from '@/composables/useApi'
import { chargerReferentiels, type Reference } from '@/composables/useReferentiels'
import { referentiels } from '@/utils/referentiels'
import { useToast } from '@/composables/useToast'
import { enDevise } from '@/composables/usePays'
import { CHAMP, ETIQUETTE } from '@/utils/mission'

interface Champ { cle: string; label: string; type?: 'number' | 'date' | 'mots' | 'lignes' | 'choix' | 'cases' | 'oui'; pas?: string; min?: number; max?: number; choix?: Record<string, string>; requis?: boolean; defaut?: boolean; aide?: string }

const PORTEES = { INTERIEUR: 'Dans le pays', EXTERIEUR: 'À l’étranger' }
const RANG: Champ = { cle: 'rang', label: 'Ordre d’affichage', type: 'number' }
const COURT: Champ = { cle: 'libelle_court', label: 'Libellé court' }

/** Mêmes natures que Depense::NATURES. */
const NATURES = { TRANSPORT: 'Transport', CARBURANT: 'Carburant et péage', HEBERGEMENT: 'Hébergement', RESTAURATION: 'Restauration', COMMUNICATION: 'Communication', FOURNITURES: 'Fournitures', AUTRE: 'Autre' }
const LISTES = computed<Record<ListeReference, { titre: string; aide: string; code: string; champs: Champ[] }>>(() => ({
  categories: { titre: 'Catégories', aide: 'Elles déterminent, avec la zone, le taux des indemnités.', code: 'ex. CADRE', champs: [COURT, RANG,
    { cle: 'indice_min', label: 'Indice minimal', type: 'number', aide: 'Avec des seuils, la catégorie d’un agent se déduit de son indice ou de son salaire. Laissez vide pour la choisir vous-même.' },
    { cle: 'salaire_min', label: `Salaire brut minimal ${enDevise.value}`, type: 'number' }] },
  zones: { titre: 'Zones', aide: 'Chaque zone a sa propre grille de taux.', code: 'ex. NATIONAL', champs: [COURT, RANG,
    { cle: 'portee', label: 'Portée', type: 'choix', choix: PORTEES, requis: true },
    { cle: 'mots_cles', label: 'Villes ou pays reconnus', type: 'mots', aide: 'Séparés par des virgules : ils servent à reconnaître la zone d’une destination.' }] },
  types: { titre: 'Prises en charge', aide: 'Ce que couvre l’indemnité journalière.', code: 'ex. NUITEE', champs: [RANG,
    { cle: 'portee', label: 'S’applique', type: 'choix', choix: { ...PORTEES, TOUTES: 'Partout' }, requis: true }] },
  centres: { titre: 'Centres de coûts', aide: 'Imputation budgétaire des missions.', code: 'ex. DAF-2027', champs: [] },
  projets: { titre: 'Projets', aide: 'Le circuit d’approbation peut dépendre du projet.', code: 'ex. EAU-2', champs: [
    { cle: 'bailleur_id', label: 'Bailleur', type: 'choix', choix: Object.fromEntries(referentiels.value.bailleurs.map((b) => [b.id, b.libelle])) },
    { cle: 'budget', label: `Budget accordé ${enDevise.value}`, type: 'number', aide: 'Il sert à suivre la consommation ; il ne bloque aucune dépense.' }, { cle: 'date_debut', label: 'Début', type: 'date' }, { cle: 'date_fin', label: 'Fin', type: 'date' }] },
  bailleurs: { titre: 'Bailleurs', aide: 'Chaque financeur a ses règles : ce qu’il prend en charge et les pièces qu’il exige.', code: 'ex. FONDS-EAU', champs: [
    { cle: 'natures', label: 'Dépenses prises en charge', type: 'cases', choix: NATURES, aide: 'Aucune case : toutes les natures. Le reste revient à votre organisation.' },
    { cle: 'indemnites', label: 'Finance aussi les indemnités de mission', type: 'oui', defaut: true },
    { cle: 'justificatif_obligatoire', label: 'Refuse toute dépense sans justificatif', type: 'oui' },
    { cle: 'pieces', label: 'Pièces exigées pour chaque mission', type: 'lignes', aide: 'Une par ligne. La mission ne se clôt pas tant qu’elles manquent.' },
    { cle: 'consignes', label: 'Consignes affichées aux personnes en mission', type: 'lignes' }] },
  sites: { titre: 'Sites', aide: 'Lieux fréquents : leur contact est repris dans l’itinéraire.', code: 'ex. ANT-PKO', champs: [
    { cle: 'adresse', label: 'Adresse' }, { cle: 'contact_nom', label: 'Contact' }, { cle: 'contact_telephone', label: 'Téléphone du contact' },
    { cle: 'latitude', label: 'Latitude', type: 'number', pas: 'any', min: -90, max: 90, aide: 'Avec la longitude, elle permet de rapprocher la position que la personne accepte de joindre. Sans elles, codes et attestations suffisent.' },
    { cle: 'longitude', label: 'Longitude', type: 'number', pas: 'any', min: -180, max: 180 },
    { cle: 'rayon', label: 'Périmètre admis (mètres)', type: 'number', min: 20, max: 50000, aide: 'Vide : le périmètre réglé dans les paramètres.' }] },
  vehicules: { titre: 'Véhicules', aide: 'Le code est l’immatriculation.', code: 'Immatriculation', champs: [{ cle: 'places', label: 'Places', type: 'number' }] },
}))

const toast = useToast()
const liste = ref<ListeReference>('categories')
const def = computed(() => LISTES.value[liste.value])
const entrees = ref<Reference[]>([])
const loading = ref(true)
const echec = ref('')

async function charger() {
  const demandee = liste.value
  echec.value = ''
  loading.value = true
  try {
    const r = await organisationService.liste(demandee)
    if (demandee === liste.value) entrees.value = r
  } catch (e) {
    echec.value = getErrorMessage(e, 'Impossible de charger cette liste.')
  } finally {
    if (demandee === liste.value) loading.value = false
  }
}
watch(liste, () => { entrees.value = []; void charger() }, { immediate: true })

// ── Saisie ──
const editee = ref<Reference | null>(null)
const ouverte = ref(false)
const form = ref<Record<string, string>>({})
const cases = ref<string[]>([])
const oui = ref<Record<string, boolean>>({})
const actif = ref(true)
const erreurs = ref<Record<string, string[]>>({})
const enCours = ref(false)
const technique = computed(() => ['categories', 'zones', 'types'].includes(liste.value))

function ouvrir(e: Reference | null) {
  editee.value = e
  erreurs.value = {}
  actif.value = e?.actif ?? true
  const source = (e ?? {}) as unknown as Record<string, unknown>
  const texte = (v: unknown) => (Array.isArray(v) ? v.join(liste.value === 'bailleurs' ? '\n' : ', ') : v == null ? '' : String(v))
  form.value = Object.fromEntries(['code', 'libelle', ...def.value.champs.map((c) => c.cle)].map((c) => [c, texte(source[c])]))
  for (const c of def.value.champs) if (c.type === 'date') form.value[c.cle] = (form.value[c.cle] ?? '').slice(0, 10)
  cases.value = [...((source.natures as string[] | undefined) ?? [])]
  oui.value = Object.fromEntries(def.value.champs.filter((c) => c.type === 'oui').map((c) => [c.cle, e ? !!source[c.cle] : !!c.defaut]))
  ouverte.value = true
}

function valeurs(): Record<string, unknown> {
  const v: Record<string, unknown> = { libelle: form.value.libelle?.trim(), actif: actif.value }
  if (!editee.value) v.code = technique.value ? form.value.code?.trim().toUpperCase() : form.value.code?.trim()
  for (const c of def.value.champs) {
    const brut = String(form.value[c.cle] ?? '').trim()
    if (c.type === 'mots') v[c.cle] = brut.split(/[,\n]/).map((m) => m.trim()).filter(Boolean)
    else if (c.type === 'cases') v[c.cle] = cases.value
    else if (c.type === 'oui') v[c.cle] = !!oui.value[c.cle]
    else if (c.cle === 'pieces') v.pieces = brut.split('\n').map((l) => l.trim()).filter(Boolean)
    else if (c.cle === 'bailleur_id') v.bailleur_id = brut === '' ? null : Number(brut)
    // Sans ordre saisi, l'entrée se range en fin de liste.
    else if (c.cle === 'rang') v.rang = brut === '' ? Math.min(999, entrees.value.length + 1) : Number(brut)
    else if (c.type === 'number') v[c.cle] = brut === '' ? null : Number(brut)
    else v[c.cle] = brut === '' ? null : brut
  }
  return v
}

async function agir(action: () => Promise<void>, message: string) {
  enCours.value = true
  erreurs.value = {}
  try {
    await action()
    toast.success(message)
    ouverte.value = false
    // Les formulaires ouverts ensuite doivent proposer la liste à jour.
    await Promise.all([charger(), chargerReferentiels(true)])
  } catch (e) {
    erreurs.value = getValidationErrors(e)
    if (!Object.keys(erreurs.value).length) toast.error(getErrorMessage(e))
  } finally {
    enCours.value = false
  }
}
const enregistrer = () => agir(() => organisationService.ecrireReference(liste.value, editee.value?.id ?? null, valeurs()), editee.value ? 'Entrée mise à jour.' : 'Entrée ajoutée.')
const supprimer = () => agir(() => organisationService.supprimerReference(liste.value, editee.value!.id), 'Entrée supprimée.')
</script>

<template>
  <AppLayout title="Référentiels" subtitle="Les listes propres à votre organisation">
    <template #header-actions><AppButton @click="ouvrir(null)">+ Ajouter</AppButton></template>
    <div class="max-w-5xl mx-auto">
      <div class="flex flex-wrap gap-2 mb-4" role="group" aria-label="Choisir une liste">
        <button v-for="(l, cle) in LISTES" :key="cle" type="button" :aria-pressed="liste === cle" class="min-h-10 px-4 rounded-xl text-sm font-display font-semibold" :class="liste === cle ? 'bg-marque-500 text-white' : 'bg-white border border-gray-200 text-gray-700 hover:bg-gray-50'" @click="liste = cle">{{ l.titre }}</button>
      </div>
      <p class="text-sm font-body text-gray-500 mb-4">{{ def.aide }}</p>
      <div v-if="echec" class="bg-red-50 border border-red-200 rounded-xl p-4 text-sm text-red-700" role="alert">{{ echec }} <button type="button" class="ml-2 min-h-10 px-2 font-semibold underline" @click="charger">Réessayer</button></div>
      <div v-else class="bg-white rounded-2xl border border-gray-100">
        <p v-if="loading" class="text-center text-sm text-gray-400 font-body py-10">Chargement…</p>
        <p v-else-if="!entrees.length" class="text-center text-sm text-gray-500 font-body py-10 px-4">Liste vide. Ajoutez une première entrée.</p>
        <ul v-else class="divide-y divide-gray-100">
          <li v-for="e in entrees" :key="e.id" class="flex items-center justify-between gap-3 px-4 sm:px-5 py-3">
            <div class="min-w-0">
              <p class="text-sm font-display font-semibold break-words" :class="e.actif === false ? 'text-gray-400' : 'text-gray-800'">{{ e.libelle }} <AppBadge v-if="e.actif === false" variant="neutral">Désactivée</AppBadge></p>
              <p class="text-xs font-mono text-gray-500 break-all">{{ e.code }}</p>
            </div>
            <button type="button" class="shrink-0 min-h-10 px-3 rounded-lg text-sm font-display font-semibold text-marque-600 hover:bg-marque-50" :aria-label="`Modifier ${e.libelle}`" @click="ouvrir(e)">Modifier</button>
          </li>
        </ul>
      </div>
    </div>

    <AppModal :show="ouverte" :title="`${def.titre} : ${editee ? 'modifier' : 'ajouter'}`" @close="ouverte = false">
      <form id="form-reference" class="space-y-4" @submit.prevent="enregistrer">
        <label class="block"><span :class="ETIQUETTE">Code *</span>
          <input v-model="form.code" required maxlength="40" name="code" :disabled="!!editee" :placeholder="def.code" :class="[CHAMP, technique ? 'uppercase' : '']">
          <span v-if="erreurs.code" class="text-[11px] text-red-600">{{ erreurs.code[0] }}</span>
          <span v-else-if="!editee" class="text-[11px] text-gray-500">Il ne pourra plus changer{{ technique ? ' : majuscules, chiffres et tirets bas' : '' }}.</span>
        </label>
        <label class="block"><span :class="ETIQUETTE">Libellé *</span>
          <input v-model="form.libelle" required maxlength="120" name="libelle" :class="CHAMP">
          <span v-if="erreurs.libelle" class="text-[11px] text-red-600">{{ erreurs.libelle[0] }}</span>
        </label>
        <template v-for="c in def.champs" :key="c.cle">
        <fieldset v-if="c.type === 'cases'"><legend :class="ETIQUETTE">{{ c.label }}</legend>
          <div class="grid grid-cols-1 sm:grid-cols-2 gap-x-4"><label v-for="(l, code) in c.choix" :key="code" class="min-h-10 flex items-center gap-2 text-sm font-body text-gray-700"><input v-model="cases" type="checkbox" :value="code" :name="c.cle" class="w-4 h-4 rounded border-gray-300 text-marque-500"> {{ l }}</label></div>
          <span class="text-[11px] text-gray-500">{{ c.aide }}</span>
        </fieldset>
        <label v-else-if="c.type === 'oui'" class="min-h-10 flex items-center gap-2 text-sm font-body text-gray-700"><input v-model="oui[c.cle]" type="checkbox" :name="c.cle" class="w-4 h-4 rounded border-gray-300 text-marque-500"> {{ c.label }}</label>
        <label v-else class="block"><span :class="ETIQUETTE">{{ c.label }}{{ c.requis ? ' *' : '' }}</span>
          <select v-if="c.type === 'choix'" v-model="form[c.cle]" :required="c.requis" :name="c.cle" :class="CHAMP"><option value="" :disabled="c.requis">{{ c.requis ? 'Choisir…' : 'Aucun' }}</option><option v-for="(l, code) in c.choix" :key="code" :value="code">{{ l }}</option></select>
          <textarea v-else-if="c.type === 'mots' || c.type === 'lignes'" v-model="form[c.cle]" rows="3" :name="c.cle" :class="CHAMP"></textarea>
          <input v-else v-model="form[c.cle]" :type="c.type ?? 'text'" :min="c.type === 'number' ? (c.min ?? 0) : undefined" :max="c.max" :step="c.pas" :name="c.cle" :class="CHAMP">
          <span v-if="erreurs[c.cle]" class="text-[11px] text-red-600">{{ erreurs[c.cle]![0] }}</span>
          <span v-else-if="c.aide" class="text-[11px] text-gray-500">{{ c.aide }}</span>
        </label>
        </template>
        <label class="min-h-10 flex items-center gap-2 text-sm font-body text-gray-700"><input v-model="actif" type="checkbox" class="w-4 h-4 rounded border-gray-300 text-marque-500"> Proposée dans les formulaires</label>
      </form>
      <template #footer>
        <AppButton v-if="editee" variant="ghost" class="!text-red-600 mr-auto" :disabled="enCours" @click="supprimer">Supprimer</AppButton>
        <AppButton variant="ghost" @click="ouverte = false">Annuler</AppButton>
        <AppButton type="submit" form="form-reference" :loading="enCours">Enregistrer</AppButton>
      </template>
    </AppModal>
  </AppLayout>
</template>
