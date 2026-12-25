<script setup lang="ts">
import { ref, computed, onMounted } from 'vue'
import { useRouter } from 'vue-router'
import AppLayout from '@/components/shared/AppLayout.vue'
import AppButton from '@/components/shared/AppButton.vue'
import { useApi, getValidationErrors } from '@/composables/useApi'
import { useAuth } from '@/composables/useAuth'
import { PROFILS } from '@/utils/roles'
import AppCombobox from '@/components/shared/AppCombobox.vue'
import type { ComboOption } from '@/components/shared/combobox'
import { rolesService, agentsService } from '@/services'

/** Option de rôle présentée dans le formulaire (profil système OU personnalisé). */
interface OptionRole {
  value: string
  label: string
  desc: string
  perms: string[]
  puce: string
}

const router = useRouter()
const api = useApi()
const { isSuperAdmin } = useAuth()
const loading = ref(false)
const errors = ref<Record<string, string[]>>({})
const showSuccess = ref(false)
/** Fiche agent de la personne (facultative) : règle « signataire non bénéficiaire ». */
const agentId = ref<number | null>(null)

async function chercherAgents(q: string): Promise<ComboOption[]> {
  const agents = await agentsService.search(q)
  return agents.map((a) => ({ value: a.id, label: `${a.nom} ${a.prenoms} — ${a.matricule}` }))
}

const formVide = () => ({
  nom: '',
  prenom: '',
  email: '',
  telephone: '',
  fonction: '',
  role: '',
  password: '',
  activateNow: true,
})
const form = ref(formVide())

// Rôles personnalisés (RBAC niveau 3), chargés depuis l'API et présentés en fin de liste.
const rolesPersonnalises = ref<OptionRole[]>([])

onMounted(async () => {
  try {
    const { profils } = await rolesService.matrice()
    rolesPersonnalises.value = profils
      .filter((p) => !p.systeme)
      .map((p) => ({
        value: p.cle,
        label: p.libelle,
        desc: 'Rôle personnalisé',
        perms: ['Personnalisé'],
        puce: 'bg-gray-100 text-gray-600',
      }))
  } catch {
    rolesPersonnalises.value = []
  }
})

// Le profil SUPER_ADMIN n'est proposé que si l'utilisateur courant est SUPER_ADMIN.
const availableRoles = computed<OptionRole[]>(() => [
  ...PROFILS.filter((r) => r.value !== 'SUPER_ADMIN' || isSuperAdmin()),
  ...rolesPersonnalises.value,
])


// Mêmes exigences que le serveur (Password::defaults : 12 caractères, majuscules et minuscules, chiffres, symboles).
const passwordStrength = computed(() => {
  const p = form.value.password
  let s = 0
  if (p.length >= 12) s++
  if (/[A-Z]/.test(p) && /[a-z]/.test(p)) s++
  if (/[0-9]/.test(p)) s++
  if (/[^A-Za-z0-9]/.test(p)) s++
  return s
})

const strengthLabel = computed(() => ['', 'Faible', 'Moyen', 'Bon', 'Fort'][passwordStrength.value] || '')
const strengthColor = computed(() => ['', 'bg-red-500', 'bg-orange-500', 'bg-yellow-500', 'bg-green-500'][passwordStrength.value] || 'bg-gray-200')

/** 14 caractères tirés au hasard, dont au moins un de chaque classe exigée par le serveur. */
function generatePassword() {
  const classes = ['ABCDEFGHJKLMNPQRSTUVWXYZ', 'abcdefghjkmnpqrstuvwxyz', '23456789', '@#$!%&']
  const alea = (n: number) => (crypto.getRandomValues(new Uint32Array(1))[0] ?? 0) % n
  const tirer = (s: string) => s.charAt(alea(s.length))
  const car = classes.map(tirer)
  while (car.length < 14) car.push(tirer(classes.join('')))
  // Mélange : les caractères imposés ne restent pas en tête.
  const melange: string[] = []
  while (car.length) melange.push(...car.splice(alea(car.length), 1))
  form.value.password = melange.join('')
}

async function handleSubmit() {
  loading.value = true
  errors.value = {}
  try {
    await api.post('/api/admin/users', {
      name: `${form.value.prenom} ${form.value.nom}`.trim(),
      email: form.value.email,
      telephone: form.value.telephone || null,
      fonction: form.value.fonction.trim() || null,
      password: form.value.password,
      role: form.value.role,
      actif: form.value.activateNow,
      agent_id: agentId.value,
    })
    showSuccess.value = true
  } catch (e) {
    errors.value = getValidationErrors(e)
  } finally {
    loading.value = false
  }
}
</script>

<template>
  <AppLayout title="Nouvel Utilisateur" subtitle="Créer un nouveau compte d'accès au système">
    <template #header-actions>
      <AppButton variant="outline" @click="router.push('/admin/utilisateurs')">
        <svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m12 19-7-7 7-7"/><path d="M19 12H5"/></svg>
        Retour
      </AppButton>
    </template>

    <div class="max-w-3xl mx-auto space-y-6">
      <!-- Erreurs globales -->
      <div v-if="Object.keys(errors).length > 0" class="bg-red-50 border border-red-200 rounded-xl p-4">
        <p class="text-sm font-display font-semibold text-red-800 mb-2">Erreurs de validation</p>
        <ul class="text-xs text-red-700 font-body space-y-1">
          <li v-for="(msgs, field) in errors" :key="field">{{ field }}: {{ msgs[0] }}</li>
        </ul>
      </div>

      <!-- Informations personnelles -->
      <div class="bg-white rounded-2xl border border-gray-100 p-6 animate-fade-up">
        <h3 class="text-base font-display font-bold text-gray-800 mb-5 flex items-center gap-2">
          <svg class="w-5 h-5 text-marque-500" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/></svg>
          Informations personnelles
        </h3>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
          <div>
            <label class="block text-xs font-display font-medium text-gray-600 mb-1.5">Nom <span class="text-red-500">*</span></label>
            <input v-model="form.nom" type="text" placeholder="Nom de famille" class="w-full px-4 py-2.5 border border-gray-200 rounded-xl text-sm font-body focus:outline-none focus:ring-2 focus:ring-marque-500/30 focus:border-marque-500 transition-all">
          </div>
          <div>
            <label class="block text-xs font-display font-medium text-gray-600 mb-1.5">Prénom(s) <span class="text-red-500">*</span></label>
            <input v-model="form.prenom" type="text" placeholder="Prénom(s)" class="w-full px-4 py-2.5 border border-gray-200 rounded-xl text-sm font-body focus:outline-none focus:ring-2 focus:ring-marque-500/30 focus:border-marque-500 transition-all">
          </div>
          <div>
            <label class="block text-xs font-display font-medium text-gray-600 mb-1.5">Email professionnel <span class="text-red-500">*</span></label>
            <input v-model="form.email" type="email" placeholder="prenom.nom@demo.test" class="w-full px-4 py-2.5 border rounded-xl text-sm font-body focus:outline-none focus:ring-2 focus:ring-marque-500/30 focus:border-marque-500 transition-all" :class="errors.email ? 'border-red-300' : 'border-gray-200'">
            <p v-if="errors.email" class="text-xs text-red-500 mt-1">{{ errors.email[0] }}</p>
          </div>
          <div>
            <label class="block text-xs font-display font-medium text-gray-600 mb-1.5">Téléphone</label>
            <input v-model="form.telephone" type="tel" placeholder="+229 XX XX XX XX" class="w-full px-4 py-2.5 border border-gray-200 rounded-xl text-sm font-body focus:outline-none focus:ring-2 focus:ring-marque-500/30 focus:border-marque-500 transition-all">
          </div>
          <div class="sm:col-span-2">
            <label class="block text-xs font-display font-medium text-gray-600 mb-1.5">Fonction</label>
            <input v-model="form.fonction" type="text" placeholder="Intitulé du poste" maxlength="255" class="w-full px-4 py-2.5 border border-gray-200 rounded-xl text-sm font-body focus:outline-none focus:ring-2 focus:ring-marque-500/30 focus:border-marque-500 transition-all">
            <p class="text-xs text-gray-400 font-body mt-1">Imprimée sous la signature de la personne si l’écran Signatures n’en donne pas.</p>
          </div>
          <div class="sm:col-span-2" data-test="champ-fiche-agent">
            <label class="block text-xs font-display font-medium text-gray-600 mb-1.5">Fiche agent (facultatif)</label>
            <AppCombobox
              :model-value="agentId"
              :fetcher="chercherAgents"
              placeholder="Rechercher l’agent correspondant (nom, matricule)…"
              @change="(o) => (agentId = o ? Number(o.value) : null)"
            />
            <p v-if="errors.agent_id" class="text-xs text-red-500 mt-1">{{ errors.agent_id[0] }}</p>
            <p v-else class="text-xs text-gray-400 font-body mt-1" data-test="aide-fiche-agent">Si la personne est aussi bénéficiaire de missions, elle ne pourra ni contrôler, ni viser, ni valider un état ou un OM où elle figure, ni générer ou confirmer un lot de paiement où elle est payée, ni constater son propre recouvrement.</p>
          </div>
        </div>
      </div>

      <!-- Rôle et permissions -->
      <div class="bg-white rounded-2xl border border-gray-100 p-6 animate-fade-up delay-100">
        <h3 class="text-base font-display font-bold text-gray-800 mb-5 flex items-center gap-2">
          <svg class="w-5 h-5 text-marque-500" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1z"/></svg>
          Rôle et permissions
        </h3>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
          <label
            v-for="role in availableRoles"
            :key="role.value"
            class="border-2 rounded-xl p-4 flex items-start gap-3 cursor-pointer transition-all hover:border-marque-500"
            :class="[
              form.role === role.value ? 'border-marque-500 bg-marque-50' : 'border-gray-200',
              role.value === 'LECTEUR' ? 'sm:col-span-2' : ''
            ]"
          >
            <input v-model="form.role" type="radio" :value="role.value" class="mt-1">
            <div>
              <p class="text-sm font-display font-bold text-gray-800">{{ role.label }}</p>
              <p class="text-[11px] text-gray-500 font-body mt-0.5">{{ role.desc }}</p>
              <div class="flex flex-wrap gap-1 mt-2">
                <span
                  v-for="perm in role.perms"
                  :key="perm"
                  class="px-1.5 py-0.5 text-[11px] font-display font-semibold rounded"
                  :class="role.puce"
                >{{ perm }}</span>
              </div>
            </div>
          </label>
        </div>
      </div>

      <!-- Sécurité -->
      <div class="bg-white rounded-2xl border border-gray-100 p-6 animate-fade-up delay-200">
        <h3 class="text-base font-display font-bold text-gray-800 mb-5 flex items-center gap-2">
          <svg class="w-5 h-5 text-marque-500" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect width="18" height="11" x="3" y="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
          Sécurité du compte
        </h3>
        <div class="space-y-4">
          <div>
            <label class="block text-xs font-display font-medium text-gray-600 mb-1.5">Mot de passe initial <span class="text-red-500">*</span></label>
            <div class="relative">
              <input v-model="form.password" type="password" class="w-full px-4 py-2.5 border border-gray-200 rounded-xl text-sm font-body pr-24 focus:outline-none focus:ring-2 focus:ring-marque-500/30 focus:border-marque-500 transition-all">
              <button type="button" class="min-h-10 lg:min-h-0 absolute right-2 top-1/2 -translate-y-1/2 px-3 py-1 bg-gray-100 text-gray-600 rounded-lg text-xs font-display hover:bg-gray-200 transition-colors" @click="generatePassword">
                Générer
              </button>
            </div>
            <div class="flex items-center gap-4 mt-2">
              <div class="flex items-center gap-1">
                <div v-for="i in 4" :key="i" class="w-8 h-1 rounded" :class="i <= passwordStrength ? strengthColor : 'bg-gray-200'" />
              </div>
              <span v-if="passwordStrength > 0" class="text-[11px] font-display font-medium" :class="passwordStrength >= 3 ? 'text-green-600' : passwordStrength >= 2 ? 'text-yellow-600' : 'text-red-600'">{{ strengthLabel }}</span>
            </div>
            <p class="text-xs text-gray-400 font-body mt-2" data-test="aide-mot-de-passe">12 caractères au moins, avec majuscules, minuscules, chiffres et symboles. Communiquez-le de façon sûre : l’utilisateur devra le changer à sa première connexion.</p>
          </div>
          <label class="min-h-10 lg:min-h-0 flex items-center gap-3">
            <input v-model="form.activateNow" type="checkbox" class="w-4 h-4 text-marque-500 rounded border-gray-300">
            <span class="text-sm text-gray-700 font-body">Activer le compte immédiatement</span>
          </label>
        </div>
      </div>

      <!-- Actions -->
      <div class="flex items-center justify-between">
        <AppButton variant="outline" @click="router.push('/admin/utilisateurs')">Annuler</AppButton>
        <AppButton :loading="loading" @click="handleSubmit">Créer l'utilisateur</AppButton>
      </div>
    </div>

    <!-- Modal succes -->
    <teleport to="body">
      <div v-if="showSuccess" class="fixed inset-0 z-50 flex items-center justify-center bg-black/50">
        <div role="dialog" aria-modal="true" class="bg-white rounded-2xl p-5 sm:p-6 w-full max-w-sm mx-4 shadow-2xl max-h-[calc(100dvh-2rem)] overflow-y-auto overscroll-contain text-center">
          <div class="w-16 h-16 bg-green-100 rounded-full mx-auto mb-4 flex items-center justify-center">
            <svg class="w-8 h-8 text-green-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
          </div>
          <h3 class="text-lg font-display font-bold text-gray-800 mb-2">Utilisateur créé !</h3>
          <p class="text-sm font-body text-gray-500 mb-6">Le compte a été créé avec succès.</p>
          <div class="flex gap-3">
            <button class="flex-1 px-4 py-2.5 border border-gray-200 rounded-xl text-sm font-display font-medium text-gray-700 hover:bg-gray-50" @click="router.push('/admin/utilisateurs')">Liste</button>
            <button class="flex-1 px-4 py-2.5 bg-marque-500 text-white rounded-xl text-sm font-display font-medium hover:bg-marque-600" @click="showSuccess = false; agentId = null; form = formVide()">Créer un autre</button>
          </div>
        </div>
      </div>
    </teleport>
  </AppLayout>
</template>
