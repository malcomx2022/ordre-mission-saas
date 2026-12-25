<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import AppLayout from '@/components/shared/AppLayout.vue'
import AppModal from '@/components/shared/AppModal.vue'
import { plateformeService, type OrganisationCliente, type OrganisationCreee } from '@/services/plateforme'
import { inscriptionService, modelesPour, type ModeleOrganisation, type PaysOuvert } from '@/services/inscription'
import { getErrorMessage, getValidationErrors } from '@/composables/useApi'
import { useToast } from '@/composables/useToast'

const { success, error: toastError } = useToast()

const organisations = ref<OrganisationCliente[]>([])
const loading = ref(true)
const echec = ref('')

async function charger() {
  echec.value = ''
  try {
    organisations.value = await plateformeService.organisations()
  } catch (e) {
    echec.value = getErrorMessage(e, 'Impossible de charger les organisations.')
  } finally {
    loading.value = false
  }
}
onMounted(charger)

const stats = computed(() => [
  { label: 'Organisations', valeur: organisations.value.length },
  { label: 'Actives', valeur: organisations.value.filter((o) => o.actif).length },
  { label: 'Comptes utilisateurs', valeur: organisations.value.reduce((n, o) => n + (o.nb_comptes ?? 0), 0) },
])

// ── Création ──
const creation = ref(false)
const enCours = ref(false)
const erreurs = ref<Record<string, string[]>>({})
const pays = ref<PaysOuvert[]>([])
const paysDefaut = ref('')
const vierge = () => ({ nom: '', sigle: '', code: '', admin_name: '', admin_email: '', pays: paysDefaut.value, modele: 'ADMINISTRATION_BJ', bareme_modele: true })
const modeles = ref<ModeleOrganisation[]>([])
const form = ref(vierge())
const proposes = computed(() => modelesPour(modeles.value, form.value.pays))
watch(proposes, (l) => { if (l.length && !l.some((m) => m.code === form.value.modele)) form.value.modele = l[0]!.code })
const codeModifie = ref(false)
const creee = ref<OrganisationCreee | null>(null)

/** Code proposé depuis le sigle ou le nom : les agents le saisissent sur le portail. */
function proposerCode(texte: string): string {
  return texte.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase()
    .replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '').slice(0, 40).replace(/-+$/, '')
}
watch(() => [form.value.nom, form.value.sigle], () => {
  if (!codeModifie.value) form.value.code = proposerCode(form.value.sigle || form.value.nom)
})

function ouvrir() {
  form.value = vierge()
  codeModifie.value = false
  erreurs.value = {}
  creation.value = true
  if (!modeles.value.length) {
    inscriptionService.modeles().then((r) => {
      pays.value = r.pays
      paysDefaut.value = form.value.pays = r.pays_defaut
      modeles.value = r.modeles
    }).catch(() => toastError('Impossible de charger les modèles d’organisation.'))
  }
}

async function creer() {
  enCours.value = true
  erreurs.value = {}
  try {
    creee.value = await plateformeService.creer({ ...form.value, sigle: form.value.sigle.trim() || null })
    creation.value = false
    await charger()
  } catch (e) {
    erreurs.value = getValidationErrors(e)
    if (!Object.keys(erreurs.value).length) toastError(getErrorMessage(e))
  } finally {
    enCours.value = false
  }
}

async function copier(texte: string) {
  await navigator.clipboard?.writeText(texte)
  success('Copié dans le presse-papiers.')
}

// ── Suspension / réactivation ──
const aBasculer = ref<OrganisationCliente | null>(null)

async function basculer() {
  const o = aBasculer.value
  if (!o) return
  enCours.value = true
  try {
    await (o.actif ? plateformeService.suspendre(o.id) : plateformeService.reactiver(o.id))
    success(o.actif ? 'Organisation suspendue.' : 'Organisation réactivée.')
    aBasculer.value = null
    await charger()
  } catch (e) {
    toastError(getErrorMessage(e))
  } finally {
    enCours.value = false
  }
}

const date = (iso: string | null) => (iso ? new Date(iso).toLocaleDateString('fr-FR') : '—')
const CHAMP = 'w-full px-4 py-2.5 border border-gray-200 rounded-xl text-sm font-body outline-none focus:ring-2 focus:ring-marque-500/30 focus:border-marque-500'
</script>

<template>
  <AppLayout title="Organisations" subtitle="Clients de la plateforme">
    <template #header-actions>
      <button type="button" class="px-4 py-2.5 bg-marque-500 text-white rounded-xl text-sm font-display font-semibold hover:bg-marque-600" @click="ouvrir">Nouvelle organisation</button>
    </template>

    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 sm:gap-4 mb-6">
      <div v-for="s in stats" :key="s.label" class="bg-white rounded-2xl border border-gray-100 p-5">
        <p class="text-2xl font-display font-bold text-gray-900">{{ s.valeur }}</p>
        <p class="text-xs text-gray-500 font-body">{{ s.label }}</p>
      </div>
    </div>

    <div v-if="echec" class="bg-red-50 border border-red-200 rounded-xl p-4 mb-6 text-sm text-red-700" role="alert">
      {{ echec }} <button type="button" class="ml-2 font-semibold underline" @click="charger">Réessayer</button>
    </div>

    <div class="bg-white rounded-2xl border border-gray-100 overflow-hidden">
      <div class="overflow-x-auto">
        <table class="w-full">
          <thead class="bg-gray-50 border-b border-gray-100">
            <tr>
              <th v-for="t in ['Organisation', 'Code', 'Comptes', 'Créée le', 'Statut', '']" :key="t" class="px-5 py-3 text-left text-xs font-display font-semibold text-gray-500 uppercase whitespace-nowrap">{{ t }}</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-gray-50">
            <tr v-if="loading"><td colspan="6" class="px-5 py-10 text-center text-sm text-gray-400">Chargement…</td></tr>
            <tr v-else-if="!organisations.length && !echec"><td colspan="6" class="px-5 py-10 text-center text-sm text-gray-500">Aucune organisation. Créez la première pour ouvrir le service.</td></tr>
            <tr v-for="o in organisations" :key="o.id">
              <td class="px-5 py-4 min-w-[14rem]">
                <p class="text-sm font-display font-semibold text-gray-800">{{ o.nom }}</p>
                <p v-if="o.sigle || o.pays" class="text-xs text-gray-500">{{ [o.sigle, o.pays].filter(Boolean).join(' · ') }}</p>
              </td>
              <td class="px-5 py-4 font-mono text-xs text-gray-700 whitespace-nowrap">{{ o.code }}</td>
              <td class="px-5 py-4 text-sm text-gray-700">{{ o.nb_comptes ?? 0 }}</td>
              <td class="px-5 py-4 text-sm text-gray-600 whitespace-nowrap">{{ date(o.created_at) }}</td>
              <td class="px-5 py-4 whitespace-nowrap">
                <span v-if="o.actif" class="px-2.5 py-1 text-xs font-display font-semibold rounded-lg bg-green-50 text-green-700">Active</span>
                <span v-else class="px-2.5 py-1 text-xs font-display font-semibold rounded-lg bg-red-50 text-red-700">Suspendue le {{ date(o.suspendue_le) }}</span>
              </td>
              <td class="px-5 py-4 text-right">
                <button type="button" class="min-h-10 px-3 rounded-lg text-sm font-display font-semibold whitespace-nowrap" :class="o.actif ? 'text-red-600 hover:bg-red-50' : 'text-marque-600 hover:bg-marque-50'" @click="aBasculer = o">
                  {{ o.actif ? 'Suspendre' : 'Réactiver' }}
                </button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <AppModal :show="creation" title="Nouvelle organisation" size="lg" @close="creation = false">
      <form id="form-organisation" class="space-y-4" @submit.prevent="creer">
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
          <label class="sm:col-span-2 block text-xs font-medium text-gray-600">Nom
            <input v-model="form.nom" required maxlength="150" name="nom" :class="CHAMP" class="mt-1.5">
            <span v-if="erreurs.nom" class="text-red-600">{{ erreurs.nom[0] }}</span>
          </label>
          <label class="block text-xs font-medium text-gray-600">Sigle
            <input v-model="form.sigle" maxlength="30" name="sigle" :class="CHAMP" class="mt-1.5">
          </label>
        </div>
        <label class="block text-xs font-medium text-gray-600">Code
          <input v-model="form.code" required minlength="2" maxlength="40" name="code" :class="CHAMP" class="mt-1.5 font-mono" @input="codeModifie = true">
          <span v-if="erreurs.code" class="block text-red-600">{{ erreurs.code[0] }}</span>
          <span class="block mt-1 text-[11px] text-gray-500">Saisi par les agents sur le portail des preuves. Il ne pourra plus changer.</span>
        </label>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
          <label class="block text-xs font-medium text-gray-600">Nom de l’administrateur
            <input v-model="form.admin_name" required maxlength="255" name="admin_name" :class="CHAMP" class="mt-1.5">
            <span v-if="erreurs.admin_name" class="text-red-600">{{ erreurs.admin_name[0] }}</span>
          </label>
          <label class="block text-xs font-medium text-gray-600">Son adresse e-mail
            <input v-model="form.admin_email" required type="email" maxlength="255" name="admin_email" :class="CHAMP" class="mt-1.5">
            <span v-if="erreurs.admin_email" class="text-red-600">{{ erreurs.admin_email[0] }}</span>
          </label>
        </div>
        <label class="block text-xs font-medium text-gray-600">Pays
          <select v-model="form.pays" required name="pays" :class="CHAMP" class="mt-1.5 bg-white"><option v-for="p in pays" :key="p.code" :value="p.code">{{ p.nom }} ({{ p.devise }})</option></select>
          <span v-if="erreurs.pays" class="text-red-600">{{ erreurs.pays[0] }}</span>
          <span v-else class="block mt-1 text-[11px] text-gray-500">Pays ouverts dans « Pays ». Le choix est définitif.</span>
        </label>
        <label class="block text-xs font-medium text-gray-600">Modèle de départ
          <select v-model="form.modele" required name="modele" :class="CHAMP" class="mt-1.5 bg-white"><option v-for="m in proposes" :key="m.code" :value="m.code">{{ m.libelle }}</option></select>
          <span class="block mt-1 text-[11px] text-gray-500">{{ modeles.find((m) => m.code === form.modele)?.description }}</span>
        </label>
        <label v-if="form.modele === 'ADMINISTRATION_BJ'" class="flex items-start gap-2 text-sm text-gray-700">
          <input v-model="form.bareme_modele" type="checkbox" class="mt-0.5 w-4 h-4 rounded border-gray-300">
          Partir du barème modèle (l’organisation l’ajustera ensuite)
        </label>
      </form>
      <template #footer>
        <button type="button" class="px-4 py-2.5 text-sm font-display text-gray-600" @click="creation = false">Annuler</button>
        <button type="submit" form="form-organisation" :disabled="enCours" class="px-4 py-2.5 bg-marque-500 text-white rounded-xl text-sm font-display font-semibold hover:bg-marque-600 disabled:opacity-60">{{ enCours ? 'Création…' : 'Créer' }}</button>
      </template>
    </AppModal>

    <AppModal :show="!!creee" title="Organisation créée" @close="creee = null">
      <div v-if="creee" class="space-y-3 text-sm text-gray-700">
        <p>Transmettez ces accès à <strong>{{ creee.admin.name }}</strong>. Le mot de passe n’est affiché qu’ici et devra être changé à la première connexion.</p>
        <dl class="bg-gray-50 rounded-xl p-4 space-y-2">
          <div><dt class="text-xs text-gray-500">Adresse e-mail</dt><dd class="font-mono text-xs break-all">{{ creee.admin.email }}</dd></div>
          <div><dt class="text-xs text-gray-500">Mot de passe provisoire</dt><dd class="font-mono text-sm break-all select-all" data-test="mot-de-passe">{{ creee.mot_de_passe }}</dd></div>
        </dl>
        <button type="button" class="min-h-10 text-sm font-display font-semibold text-marque-600" @click="copier(creee.mot_de_passe)">Copier le mot de passe</button>
      </div>
    </AppModal>

    <AppModal :show="!!aBasculer" :title="aBasculer?.actif ? 'Suspendre l’organisation' : 'Réactiver l’organisation'" @close="aBasculer = null">
      <p v-if="aBasculer?.actif" class="text-sm text-gray-700"><strong>{{ aBasculer.nom }}</strong> : ses comptes et son portail des preuves ne répondront plus. Ses données sont conservées.</p>
      <p v-else class="text-sm text-gray-700">Les comptes de <strong>{{ aBasculer?.nom }}</strong> pourront de nouveau se connecter.</p>
      <template #footer>
        <button type="button" class="px-4 py-2.5 text-sm font-display text-gray-600" @click="aBasculer = null">Annuler</button>
        <button type="button" :disabled="enCours" class="px-4 py-2.5 text-white rounded-xl text-sm font-display font-semibold disabled:opacity-60" :class="aBasculer?.actif ? 'bg-red-600 hover:bg-red-700' : 'bg-marque-500 hover:bg-marque-600'" @click="basculer">{{ aBasculer?.actif ? 'Suspendre' : 'Réactiver' }}</button>
      </template>
    </AppModal>
  </AppLayout>
</template>
