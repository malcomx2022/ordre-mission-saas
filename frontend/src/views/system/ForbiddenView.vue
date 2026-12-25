<script setup lang="ts">
import { computed } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { PERMISSION_LABELS, type Permission } from '@/utils/permissions'

const router = useRouter()
const route = useRoute()

// Le guard transmet la/les permission(s) exigée(s) via ?required=cle1,cle2.
// On affiche leurs libellés lisibles ; à défaut, un message générique.
const requises = computed<string[]>(() => {
  const brut = route.query.required
  const cles = (Array.isArray(brut) ? brut.join(',') : (brut ?? '')).split(',').map((c) => c.trim()).filter(Boolean)
  return cles.map((c) => PERMISSION_LABELS[c as Permission] ?? c)
})
</script>

<template>
  <div class="font-body bg-gray-50 min-h-screen flex flex-col">
    <!-- Filet à la couleur de l'organisation -->
    <div class="barre-marque fixed top-0 left-0 right-0 z-50"></div>

    <div class="flex-1 flex items-center justify-center p-6 pt-8">
      <div class="text-center max-w-lg animate-fade-up">
        <!-- SVG Illustration -->
        <div class="relative mb-8">
          <svg class="w-64 h-48 mx-auto" viewBox="0 0 300 220" fill="none" xmlns="http://www.w3.org/2000/svg" style="animation: float 3s ease-in-out infinite;">
            <circle cx="150" cy="100" r="70" stroke="#DC2626" stroke-width="2" opacity="0.3" class="pulse-ring-anim"/>
            <circle cx="150" cy="100" r="55" stroke="#DC2626" stroke-width="1.5" opacity="0.2" class="pulse-ring-anim" style="animation-delay:.5s"/>
            <path d="M150 30 L210 55 L210 110 C210 155 180 185 150 195 C120 185 90 155 90 110 L90 55 Z" fill="rgb(var(--marque-500))" opacity="0.1" stroke="rgb(var(--marque-500))" stroke-width="2.5"/>
            <path d="M150 42 L200 62 L200 108 C200 145 175 170 150 180 C125 170 100 145 100 108 L100 62 Z" fill="rgb(var(--marque-500))" opacity="0.15"/>
            <g class="shake-anim">
              <rect x="128" y="95" width="44" height="36" rx="6" fill="#DC2626"/>
              <rect x="131" y="98" width="38" height="30" rx="4" fill="#dc2626"/>
              <path d="M137 95 L137 80 C137 69 143 62 150 62 C157 62 163 69 163 80 L163 95" stroke="#DC2626" stroke-width="6" stroke-linecap="round" fill="none"/>
              <circle cx="150" cy="110" r="5" fill="#fecaca"/>
              <rect x="148" y="112" width="4" height="8" rx="1" fill="#fecaca"/>
            </g>
          </svg>
        </div>

        <!-- Error Code -->
        <div class="flex items-center justify-center gap-2 mb-4">
          <span class="text-7xl font-display font-extrabold text-danger-600">4</span>
          <div class="w-14 h-14 bg-danger-600 rounded-full flex items-center justify-center shadow-lg shadow-danger-600/30">
            <svg class="w-6 h-6 text-white" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 10-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 002.25-2.25v-6.75a2.25 2.25 0 00-2.25-2.25H6.75a2.25 2.25 0 00-2.25 2.25v6.75a2.25 2.25 0 002.25 2.25z" /></svg>
          </div>
          <span class="text-7xl font-display font-extrabold text-danger-600">3</span>
        </div>

        <h1 class="text-2xl font-display font-extrabold text-gray-800 mb-3">Accès interdit</h1>
        <p class="text-gray-500 font-body mb-8 max-w-sm mx-auto">Ce secteur est verrouillé ! Vous n'avez pas les permissions nécessaires pour accéder à cette ressource.</p>

        <!-- Suggestion Cards -->
        <div class="grid grid-cols-3 gap-3 mb-8 max-w-md mx-auto">
          <router-link to="/" class="bg-white border border-gray-100 rounded-xl p-4 hover:border-marque-200 hover:shadow-md transition-all group">
            <div class="w-10 h-10 bg-marque-50 rounded-lg flex items-center justify-center mx-auto mb-2 group-hover:bg-marque-100 transition-colors">
              <svg class="w-5 h-5 text-marque-500" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M10.5 6a7.5 7.5 0 107.5 7.5h-7.5V6z" /><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 10.5H21A7.5 7.5 0 0013.5 3v7.5z" /></svg>
            </div>
            <p class="text-xs font-display font-semibold text-gray-700">Tableau de bord</p>
          </router-link>
          <router-link to="/login" class="bg-white border border-gray-100 rounded-xl p-4 hover:border-gold-400 hover:shadow-md transition-all group">
            <div class="w-10 h-10 bg-amber-50 rounded-lg flex items-center justify-center mx-auto mb-2 group-hover:bg-amber-100 transition-colors">
              <svg class="w-5 h-5 text-amber-600" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 9V5.25A2.25 2.25 0 0013.5 3h-6a2.25 2.25 0 00-2.25 2.25v13.5A2.25 2.25 0 007.5 21h6a2.25 2.25 0 002.25-2.25V15m3 0l3-3m0 0l-3-3m3 3H9" /></svg>
            </div>
            <p class="text-xs font-display font-semibold text-gray-700">Connexion</p>
          </router-link>
          <a href="mailto:support@exemple.test" class="bg-white border border-gray-100 rounded-xl p-4 hover:border-blue-200 hover:shadow-md transition-all group">
            <div class="w-10 h-10 bg-blue-50 rounded-lg flex items-center justify-center mx-auto mb-2 group-hover:bg-blue-100 transition-colors">
              <svg class="w-5 h-5 text-blue-600" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M20.25 8.511c.884.284 1.5 1.128 1.5 2.097v4.286c0 1.136-.847 2.1-1.98 2.193-.34.027-.68.052-1.02.072v3.091l-3-3c-1.354 0-2.694-.055-4.02-.163a2.115 2.115 0 01-.825-.242m9.345-8.334a2.126 2.126 0 00-.476-.095 48.64 48.64 0 00-8.048 0c-1.131.094-1.976 1.057-1.976 2.192v4.286c0 .837.46 1.58 1.155 1.951m9.345-8.334V6.637c0-1.621-1.152-3.026-2.76-3.235A48.455 48.455 0 0011.25 3c-2.115 0-4.198.137-6.24.402-1.608.209-2.76 1.614-2.76 3.235v6.226c0 1.621 1.152 3.026 2.76 3.235.577.075 1.157.14 1.74.194V21l4.155-4.155" /></svg>
            </div>
            <p class="text-xs font-display font-semibold text-gray-700">Support</p>
          </a>
        </div>

        <!-- Actions -->
        <div class="flex items-center justify-center gap-4">
          <button @click="router.back()" class="px-5 py-2.5 border border-gray-200 text-gray-600 rounded-xl text-sm font-display font-semibold hover:bg-gray-100 transition-colors flex items-center gap-2">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M10.5 19.5L3 12m0 0l7.5-7.5M3 12h18" /></svg>
            Page précédente
          </button>
          <router-link to="/" class="px-5 py-2.5 bg-marque-500 text-white rounded-xl text-sm font-display font-semibold hover:bg-marque-600 transition-colors shadow-lg shadow-marque-500/20 flex items-center gap-2">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M2.25 12l8.954-8.955c.44-.439 1.152-.439 1.591 0L21.75 12M4.5 9.75v10.125c0 .621.504 1.125 1.125 1.125H9.75v-4.875c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125V21h4.125c.621 0 1.125-.504 1.125-1.125V9.75M8.25 21h8.25" /></svg>
            Retour à l'accueil
          </router-link>
        </div>

        <!-- Permission Info : permission(s) réellement exigée(s) par la route -->
        <div v-if="requises.length" class="mt-8 inline-flex items-center gap-2 bg-red-50 border border-red-100 rounded-full px-4 py-2">
          <svg class="w-3 h-3 text-danger-600" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75m-3-7.036A11.959 11.959 0 013.598 6 11.99 11.99 0 003 9.749c0 5.592 3.824 10.29 9 11.623 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285z" /></svg>
          <span class="text-xs text-danger-600 font-display font-medium">
            {{ requises.length > 1 ? 'Permissions requises' : 'Permission requise' }} : {{ requises.join(', ') }}
          </span>
        </div>
      </div>
    </div>

    <!-- Footer -->
    <footer class="text-center py-6">
      <div class="barre-marque mb-4"></div>
      <div class="flex items-center justify-center gap-2 text-gray-400 text-xs font-body">
        <span>Ordres de mission - Organisation</span>
      </div>
    </footer>
  </div>
</template>

<style scoped>
@keyframes float { 0%,100%{transform:translateY(0)} 50%{transform:translateY(-15px)} }
.pulse-ring-anim { animation: pulseRing 2s ease-out infinite; }
@keyframes pulseRing { 0%{transform:scale(.8);opacity:.6} 50%{transform:scale(1.15);opacity:0} 100%{transform:scale(.8);opacity:0} }
.shake-anim { animation: shake 3s ease-in-out infinite; animation-delay:1s; }
@keyframes shake { 0%,100%{transform:rotate(0)} 15%{transform:rotate(-8deg)} 30%{transform:rotate(8deg)} 45%{transform:rotate(-5deg)} 60%{transform:rotate(5deg)} 75%{transform:rotate(0)} }
</style>
