<script setup lang="ts">
import { ref } from 'vue'
import { useRouter, useRoute } from 'vue-router'
import { useAuth } from '@/composables/useAuth'
import axios from 'axios'
import { getErrorMessage, getValidationErrors, diagnosticApiInjoignable } from '@/composables/useApi'
import AppLogo from '@/components/shared/AppLogo.vue'

const router = useRouter()
const route = useRoute()
const { login, verifierCode } = useAuth()

const email = ref('')
const password = ref('')
/** Défi renvoyé quand le compte exige un code de vérification (deuxième étape). */
const defi = ref<string | null>(null)
const code = ref('')
const showPassword = ref(false)
const loading = ref(false)
const errorMsg = ref('')
/** Année du footer : calculée, jamais figée en dur. */
const anneeCourante = new Date().getFullYear()

async function handleLogin() {
  loading.value = true
  errorMsg.value = ''
  try {
    if (defi.value) {
      await verifierCode(defi.value, code.value.trim())
    } else {
      defi.value = await login(email.value, password.value)
      if (defi.value) return
    }
    // Chemin interne seulement : un lien piégé ne doit pas mener hors du site.
    const redirect = String(route.query.redirect ?? '/')
    router.push(/^\/(?!\/)/.test(redirect) ? redirect : '/')
  } catch (e: unknown) {
    // Aucune réponse de l'API (adresse non configurée, CORS, certificat, erreur
    // PHP fatale) : on nomme l'adresse appelée plutôt qu'un « réseau » générique.
    errorMsg.value = axios.isAxiosError(e) && !e.response
      ? diagnosticApiInjoignable()
      : getErrorMessage(e)
    code.value = ''
    // Défi expiré : on revient au mot de passe.
    if (getValidationErrors(e).defi) recommencer()
  } finally {
    loading.value = false
  }
}

function recommencer() {
  defi.value = null
  code.value = ''
  password.value = ''
}
</script>

<template>
  <div class="font-body min-h-screen bg-marque-800 bg-pattern flex items-center justify-center p-4">
    <!-- Filet à la couleur de l'organisation -->
    <div class="fixed top-0 left-0 right-0 h-1.5 z-50 bg-marque-400"></div>

    <div class="w-full max-w-md login-card">
      <!-- Logo (version couleur sur badge blanc pour ressortir sur le fond vert) -->
      <div class="flex justify-center mb-8 animate-float">
        <div class="bg-white rounded-2xl shadow-xl px-8 py-5">
          <AppLogo size="lg" />
        </div>
      </div>

      <!-- Card -->
      <div class="bg-white rounded-2xl shadow-2xl p-8">
        <div class="mb-6">
          <h2 class="text-xl font-display font-bold text-gray-800">Connexion</h2>
          <p class="text-gray-500 text-sm mt-1">{{ defi ? 'Saisissez le code affiché par votre application d’authentification' : 'Accédez à votre espace de travail' }}</p>
        </div>

        <!-- Alert error -->
        <div v-if="errorMsg" class="bg-red-50 border border-red-200 rounded-xl p-3 mb-4">
          <div class="flex items-center gap-2">
            <svg class="w-4 h-4 text-red-500 shrink-0" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" x2="12" y1="8" y2="12"/><line x1="12" x2="12.01" y1="16" y2="16"/></svg>
            <span class="text-sm text-red-700">{{ errorMsg }}</span>
          </div>
        </div>

        <form @submit.prevent="handleLogin">
          <!-- Deuxième étape : code de vérification -->
          <div v-if="defi" class="mb-6">
            <label for="code" class="block text-sm font-display font-medium text-gray-700 mb-1.5">Code de vérification</label>
            <input
              id="code" v-model="code" required autofocus autocomplete="one-time-code" maxlength="11" placeholder="000000"
              class="w-full px-4 py-3 border border-gray-200 rounded-xl text-center text-lg tracking-[0.3em] font-mono focus:outline-none focus:border-marque-500 focus:ring-2 focus:ring-marque-500/20"
            >
            <p class="mt-2 text-xs text-gray-500">Téléphone indisponible ? Saisissez un de vos codes de secours (XXXXX-XXXXX).</p>
          </div>

          <template v-else>
          <!-- Email -->
          <div class="mb-4">
            <label class="block text-sm font-display font-medium text-gray-700 mb-1.5">Adresse e-mail</label>
            <div class="relative">
              <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none">
                <svg class="w-4 h-4 text-gray-400" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect width="20" height="16" x="2" y="4" rx="2"/><path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"/></svg>
              </div>
              <input
                v-model="email"
                type="email"
                autocomplete="username"
                placeholder="vous@organisation.bj"
                required
                class="w-full pl-10 pr-4 py-3 border border-gray-200 rounded-xl text-sm font-body focus:outline-none focus:border-marque-500 focus:ring-2 focus:ring-marque-500/20 transition-all"
              >
            </div>
          </div>

          <!-- Password -->
          <div class="mb-4">
            <label class="block text-sm font-display font-medium text-gray-700 mb-1.5">Mot de passe</label>
            <div class="relative">
              <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none">
                <svg class="w-4 h-4 text-gray-400" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect width="18" height="11" x="3" y="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
              </div>
              <input
                v-model="password"
                :type="showPassword ? 'text' : 'password'"
                autocomplete="current-password"
                placeholder="••••••••"
                required
                class="w-full pl-10 pr-12 py-3 border border-gray-200 rounded-xl text-sm font-body focus:outline-none focus:border-marque-500 focus:ring-2 focus:ring-marque-500/20 transition-all"
              >
              <button type="button" class="absolute inset-y-0 right-0 w-11 flex items-center justify-center" :aria-label="showPassword ? 'Masquer le mot de passe' : 'Afficher le mot de passe'" @click="showPassword = !showPassword">
                <svg class="w-4 h-4 text-gray-400 hover:text-gray-600" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2.062 12.348a1 1 0 0 1 0-.696 10.75 10.75 0 0 1 19.876 0 1 1 0 0 1 0 .696 10.75 10.75 0 0 1-19.876 0"/><circle cx="12" cy="12" r="3"/></svg>
              </button>
            </div>
          </div>

          <!-- Mot de passe oublié -->
          <div class="flex justify-end mb-6">
            <router-link to="/mot-de-passe-oublie" class="min-h-10 lg:min-h-0 inline-flex items-center text-sm text-marque-500 hover:text-marque-600 font-display font-medium">
              Mot de passe oublié ?
            </router-link>
          </div>

          </template>

          <!-- Submit -->
          <button
            type="submit"
            :disabled="loading"
            class="w-full bg-marque-500 hover:bg-marque-600 text-white font-display font-semibold py-3 rounded-xl transition-all flex items-center justify-center gap-2 shadow-lg shadow-marque-500/30 disabled:opacity-60"
          >
            <svg v-if="loading" class="w-4 h-4 animate-spin" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"/></svg>
            <span>{{ loading ? 'Connexion...' : defi ? 'Vérifier' : 'Se connecter' }}</span>
            <svg v-if="!loading" class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg>
          </button>
          <button v-if="defi" type="button" class="w-full mt-3 min-h-10 text-sm text-gray-500 hover:text-gray-700 font-display" @click="recommencer">Changer de compte</button>
        </form>
        <p class="mt-4 text-center text-sm font-body text-gray-500">Pas encore d’espace ?
          <router-link to="/inscription" class="min-h-10 inline-flex items-center font-display font-semibold text-marque-600 hover:underline">Inscrire mon organisation</router-link>
        </p>
      </div>

      <!-- Filet de marque avant chaque pied de page (design system). -->
      <div class="barre-marque mt-6 rounded-full"></div>
      <p class="text-center text-marque-200 text-xs mt-3">© {{ anneeCourante }} Ordres de mission</p>
    </div>
  </div>
</template>
