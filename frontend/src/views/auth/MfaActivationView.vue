<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { authService } from '@/services/auth'
import { useAuthStore } from '@/stores/auth'
import { getErrorMessage } from '@/composables/useApi'
import { useToast } from '@/composables/useToast'
import AppLogo from '@/components/shared/AppLogo.vue'
import type { MfaPreparation } from '@/types'

/**
 * Enrôlement de la double authentification. Imposé aux profils sensibles (l'API
 * répond 423 MFA_REQUISE), ouvert aux autres depuis « Mon profil ».
 */
const router = useRouter()
const auth = useAuthStore()
const { success } = useToast()

const preparation = ref<MfaPreparation | null>(null)
const code = ref('')
const codesSecours = ref<string[]>([])
const codesNotes = ref(false)
const loading = ref(false)
const errorMsg = ref('')

async function preparer() {
  errorMsg.value = ''
  try {
    preparation.value = await authService.preparerMfa()
  } catch (e) {
    errorMsg.value = getErrorMessage(e)
  }
}

onMounted(() => {
  // Déjà active : rien à enrôler (un nouvel appareil passe par l'administrateur).
  if (auth.user?.mfa_active) void router.replace('/')
  else void preparer()
})

async function activer() {
  loading.value = true
  errorMsg.value = ''
  try {
    codesSecours.value = await authService.activerMfa(code.value)
  } catch (e) {
    errorMsg.value = getErrorMessage(e)
    code.value = ''
  } finally {
    loading.value = false
  }
}

async function copier() {
  await navigator.clipboard?.writeText(codesSecours.value.join('\n'))
  success('Codes copiés.')
}

async function terminer() {
  loading.value = true
  try {
    // Relit le profil : l'API est débloquée, les réglages peuvent être chargés.
    await auth.fetchUser()
    await router.push('/')
  } catch (e) {
    errorMsg.value = getErrorMessage(e)
  } finally {
    loading.value = false
  }
}

async function quitter() {
  await auth.logout()
  await router.push({ name: 'login' })
}
</script>

<template>
  <div class="font-body min-h-screen bg-marque-800 bg-pattern flex items-center justify-center p-4">
    <div class="w-full max-w-md">
      <div class="flex justify-center mb-8">
        <div class="bg-white rounded-2xl shadow-xl px-8 py-5"><AppLogo size="lg" /></div>
      </div>

      <div class="bg-white rounded-2xl shadow-2xl p-6 sm:p-8">
        <div v-if="errorMsg" class="bg-red-50 border border-red-200 rounded-xl p-3 mb-4 text-sm text-red-700" role="alert">{{ errorMsg }}</div>

        <template v-if="!codesSecours.length">
          <h1 class="text-xl font-display font-bold text-gray-800">Activer la double authentification</h1>
          <p class="text-gray-500 text-sm mt-1">
            {{ auth.mfaAActiver ? 'Votre profil engage des paiements ou des comptes : un second facteur est exigé.' : 'Un code de votre téléphone sera demandé à chaque connexion.' }}
          </p>

          <ol class="mt-5 space-y-4 text-sm text-gray-700 list-decimal list-inside">
            <li>Ouvrez une application d’authentification (Google Authenticator, Microsoft Authenticator, Aegis…) et scannez ce code.</li>
          </ol>
          <div v-if="preparation" class="mt-3 text-center">
            <img :src="preparation.qr" alt="QR code à scanner avec l’application d’authentification" width="200" height="200" class="mx-auto rounded-xl border border-gray-100">
            <p class="mt-2 text-xs text-gray-500">Impossible de scanner ? Saisissez cette clé :</p>
            <p class="mt-1 font-mono text-xs text-gray-800 break-all select-all" data-test="cle-mfa">{{ preparation.secret }}</p>
          </div>
          <button v-else-if="errorMsg" type="button" class="mt-3 text-sm font-display font-semibold text-marque-600" @click="preparer">Réessayer</button>

          <form class="mt-5" @submit.prevent="activer">
            <label for="code-mfa" class="block text-sm font-display font-medium text-gray-700 mb-1.5">2. Code à 6 chiffres affiché</label>
            <input
              id="code-mfa" v-model="code" required inputmode="numeric" autocomplete="one-time-code" maxlength="7" placeholder="000000"
              class="w-full px-4 py-3 border border-gray-200 rounded-xl text-center text-lg tracking-[0.4em] font-mono focus:outline-none focus:border-marque-500 focus:ring-2 focus:ring-marque-500/20"
            >
            <button type="submit" :disabled="loading || !preparation" class="mt-4 w-full bg-marque-500 hover:bg-marque-600 text-white font-display font-semibold py-3 rounded-xl transition-all disabled:opacity-60">
              {{ loading ? 'Vérification…' : 'Activer' }}
            </button>
          </form>
          <button v-if="auth.mfaAActiver" type="button" class="w-full mt-3 min-h-10 text-sm text-gray-500 hover:text-gray-700 font-display" @click="quitter">Se déconnecter</button>
          <button v-else type="button" class="w-full mt-3 min-h-10 text-sm text-gray-500 hover:text-gray-700 font-display" @click="router.back()">Plus tard</button>
        </template>

        <template v-else>
          <h1 class="text-xl font-display font-bold text-gray-800">Conservez vos codes de secours</h1>
          <p class="text-gray-500 text-sm mt-1">
            Chacun remplace une fois le code du téléphone, s’il est perdu ou cassé. Ils ne seront plus affichés.
          </p>
          <ul class="mt-4 grid grid-cols-2 gap-2 font-mono text-sm text-gray-800 bg-gray-50 rounded-xl p-4" data-test="codes-secours">
            <li v-for="c in codesSecours" :key="c" class="text-center">{{ c }}</li>
          </ul>
          <button type="button" class="mt-3 min-h-10 text-sm font-display font-semibold text-marque-600 hover:text-marque-700" @click="copier">Copier les codes</button>
          <label class="mt-2 flex items-start gap-2 text-sm text-gray-700">
            <input v-model="codesNotes" type="checkbox" class="mt-0.5 w-4 h-4 rounded border-gray-300">
            J’ai mis ces codes en lieu sûr.
          </label>
          <button type="button" :disabled="!codesNotes || loading" class="mt-4 w-full bg-marque-500 hover:bg-marque-600 text-white font-display font-semibold py-3 rounded-xl disabled:opacity-50" @click="terminer">Continuer</button>
        </template>
      </div>
    </div>
  </div>
</template>
