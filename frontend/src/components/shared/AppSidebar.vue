<script setup lang="ts">
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import { useAuth } from '@/composables/useAuth'
import { useSidebar } from '@/composables/useSidebar'
import { NAVIGATION, toutesLesEntrees, type NavItem } from '@/components/shared/navigation'

import AppLogo from '@/components/shared/AppLogo.vue'
import { nombreEnAttente, toutAbandonner } from '@/composables/useSaisies'

const route = useRoute()
const router = useRouter()
const auth = useAuthStore()
const { can } = useAuth()

const userInitials = computed(() => {
  if (!auth.user) return '?'
  return (auth.user.name || '').split(' ').map(n => n[0]).join('').toUpperCase().slice(0, 2)
})

const navigation = computed(() =>
  NAVIGATION
    .map((group) => ({
      ...group,
      items: group.items
        .filter((item) => !item.permission || can(item.permission))
        .map((item) => ({
          ...item,
          children: (item.children ?? []).filter((c) => !c.permission || can(c.permission)),
        })),
    }))
    .filter((group) => group.items.length > 0),
)

const chemins = toutesLesEntrees().map((e) => e.to)
const correspond = (to: string) => route.path === to || (to !== '/' && route.path.startsWith(`${to}/`))
/** L'entrée la plus précise l'emporte : /demandes/toutes n'allume pas aussi « Mes demandes ». */
function isActive(to: string): boolean {
  return correspond(to) && !chemins.some((c) => c.length > to.length && correspond(c) && c.startsWith(to) && !estEnfant(to, c))
}
/** Un sous-écran laisse son parent allumé. */
function estEnfant(parent: string, to: string): boolean {
  return NAVIGATION.some((g) => g.items.some((i) => i.to === parent && i.children?.some((c) => c.to === to)))
}

// ── Responsive : tiroir sous `lg` (1024 px), menu fixe au-delà ─────────
const { ouvert, fermer } = useSidebar()
const boutonFermer = ref<HTMLButtonElement | null>(null)

/** `true` dès 1024 px (point `lg` de Tailwind). Sans matchMedia (tests), on se comporte en bureau. */
const requeteBureau = typeof window !== 'undefined' && typeof window.matchMedia === 'function'
  ? window.matchMedia('(min-width: 1024px)')
  : null
const estBureau = ref(requeteBureau?.matches ?? true)
function surChangementLargeur(e: MediaQueryListEvent) {
  estBureau.value = e.matches
  if (e.matches) fermer()
}

/** Tiroir fermé sur mobile : hors écran ET hors de la tabulation (`inert`). */
const horsEcran = computed(() => !estBureau.value && !ouvert.value)

function surTouche(e: KeyboardEvent) {
  if (e.key === 'Escape' && ouvert.value) fermer({ rendreFocus: true })
}

// Changement d'écran (clic sur un lien du menu) : on referme le tiroir.
watch(() => route.fullPath, () => fermer())

// Tiroir ouvert : la page dessous ne défile plus, le focus entre dans le menu.
watch(ouvert, async (estOuvert) => {
  document.documentElement.style.overflow = estOuvert && !estBureau.value ? 'hidden' : ''
  if (estOuvert) {
    await nextTick()
    boutonFermer.value?.focus()
  }
})

onMounted(() => {
  // Chaque écran monte son propre gabarit : arriver sur un écran, c'est tiroir fermé.
  fermer()
  requeteBureau?.addEventListener('change', surChangementLargeur)
  document.addEventListener('keydown', surTouche)
})
onUnmounted(() => {
  requeteBureau?.removeEventListener('change', surChangementLargeur)
  document.removeEventListener('keydown', surTouche)
  document.documentElement.style.overflow = ''
})

/** On attend la fin de la session : partir avant renverrait au tableau de bord, puis en 401. */
const aPerdre = ref(0)
async function deconnecter() {
  // Sur un appareil partagé, rien ne doit rester : on prévient avant d'effacer.
  if (nombreEnAttente() && !aPerdre.value) { aPerdre.value = nombreEnAttente(); return }
  await toutAbandonner()
  aPerdre.value = 0
  await auth.logout()
  await router.push({ name: 'login' })
}

/** Les sous-entrées ne s'affichent que dans la section où l'on se trouve. */
function sectionOuverte(item: NavItem): boolean {
  return isActive(item.to) || (item.children ?? []).some((c) => isActive(c.to))
}
</script>

<template>
  <!-- Voile du tiroir (mobile / tablette) : un clic referme le menu. -->
  <Transition name="voile">
    <div
      v-if="ouvert"
      class="fixed inset-0 top-1 bg-black/40 z-40 lg:hidden"
      aria-hidden="true"
      data-test="voile-menu"
      @click="fermer({ rendreFocus: true })"
    />
  </Transition>

  <!-- Menu : tiroir hors écran sous `lg`, fixe et toujours visible au-delà.
       (Le filet de marque est porté par AppLayout : un enfant `fixed` d'un
       élément transformé serait positionné par rapport à lui, non à l'écran.) -->
  <aside
    id="menu-principal"
    aria-label="Menu principal"
    class="fixed top-1 left-0 bottom-0 w-64 max-w-[85vw] bg-gradient-to-b from-marque-800 to-marque-900 text-white z-50 overflow-y-auto overscroll-contain flex flex-col transition-transform duration-300 ease-out motion-reduce:transition-none lg:translate-x-0 lg:z-40"
    :class="ouvert ? 'translate-x-0 shadow-2xl' : '-translate-x-full'"
    :inert="horsEcran || undefined"
  >
    <!-- Marque de l'organisation -->
    <div class="p-4 border-b border-white/10 flex items-start gap-2">
      <div class="flex-1 bg-white rounded-xl p-3 flex justify-center shadow-sm">
        <AppLogo size="md" />
      </div>
      <button
        ref="boutonFermer"
        type="button"
        class="lg:hidden shrink-0 w-10 h-10 rounded-xl flex items-center justify-center text-marque-100 hover:bg-white/10 hover:text-white transition-colors"
        aria-label="Fermer le menu"
        data-test="fermer-menu"
        @click="fermer({ rendreFocus: true })"
      >
        <svg class="w-5 h-5" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg>
      </button>
    </div>

    <!-- Navigation -->
    <nav class="p-3 space-y-1 flex-1">
      <template v-for="group in navigation" :key="group.title">
        <p class="text-[11px] uppercase tracking-wider text-marque-200/60 px-3 py-2 mt-3 first:mt-0 font-display font-semibold">
          {{ group.title }}
        </p>
        <template v-for="item in group.items" :key="item.to">
        <router-link
          :to="item.to"
          class="sidebar-link flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm"
          :class="isActive(item.to) ? 'active text-white' : 'text-marque-100'"
        >
          <component :is="'span'" class="w-5 text-center">
            <svg class="w-4 h-4 inline-block" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
              <template v-if="item.icon === 'grid'"><rect width="7" height="7" x="3" y="3" rx="1"/><rect width="7" height="7" x="14" y="3" rx="1"/><rect width="7" height="7" x="14" y="14" rx="1"/><rect width="7" height="7" x="3" y="14" rx="1"/></template>
              <template v-if="item.icon === 'users'"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></template>
              <template v-if="item.icon === 'file-text'"><path d="M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7Z"/><path d="M14 2v4a2 2 0 0 0 2 2h4"/><path d="M10 9H8"/><path d="M16 13H8"/><path d="M16 17H8"/></template>
              <template v-if="item.icon === 'briefcase'"><rect width="20" height="14" x="2" y="7" rx="2"/><path d="M16 21V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v16"/></template>
              <template v-if="item.icon === 'check-square'"><polyline points="9 11 12 14 22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/></template>
              <template v-if="item.icon === 'edit-3'"><path d="M12 20h9"/><path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4Z"/></template>
              <template v-if="item.icon === 'credit-card'"><rect width="20" height="14" x="2" y="5" rx="2"/><line x1="2" x2="22" y1="10" y2="10"/></template>
              <template v-if="item.icon === 'calculator'"><rect width="16" height="20" x="4" y="2" rx="2"/><line x1="8" x2="16" y1="6" y2="6"/><line x1="16" x2="16" y1="14" y2="18"/><line x1="8" x2="8.01" y1="10" y2="10"/><line x1="12" x2="12.01" y1="10" y2="10"/><line x1="16" x2="16.01" y1="10" y2="10"/><line x1="8" x2="8.01" y1="14" y2="14"/><line x1="12" x2="12.01" y1="14" y2="14"/><line x1="8" x2="8.01" y1="18" y2="18"/><line x1="12" x2="12.01" y1="18" y2="18"/></template>
              <template v-if="item.icon === 'paperclip'"><path d="m21.44 11.05-9.19 9.19a6 6 0 0 1-8.49-8.49l8.57-8.57A4 4 0 1 1 18 8.84l-8.59 8.57a2 2 0 0 1-2.83-2.83l8.49-8.48"/></template>
              <template v-if="item.icon === 'bar-chart-2'"><line x1="18" x2="18" y1="20" y2="10"/><line x1="12" x2="12" y1="20" y2="4"/><line x1="6" x2="6" y1="20" y2="14"/></template>
              <template v-if="item.icon === 'clock'"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></template>
              <template v-if="item.icon === 'shield'"><path d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1z"/></template>
              <template v-if="item.icon === 'map'"><path d="m3 6 6-3 6 3 6-3v15l-6 3-6-3-6 3Z"/><path d="M9 3v15"/><path d="M15 6v15"/></template>
              <template v-if="item.icon === 'send'"><path d="m22 2-7 20-4-9-9-4Z"/><path d="M22 2 11 13"/></template>
              <template v-if="item.icon === 'inbox'"><polyline points="22 12 16 12 14 15 10 15 8 12 2 12"/><path d="M5.45 5.11 2 12v6a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-6l-3.45-6.89A2 2 0 0 0 16.76 4H7.24a2 2 0 0 0-1.79 1.11z"/></template>
              <template v-if="item.icon === 'clipboard'"><rect width="8" height="4" x="8" y="2" rx="1"/><path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"/><path d="m9 14 2 2 4-4"/></template>
              <template v-if="item.icon === 'list'"><path d="M8 6h13"/><path d="M8 12h13"/><path d="M8 18h13"/><path d="M3 6h.01"/><path d="M3 12h.01"/><path d="M3 18h.01"/></template>
              <template v-if="item.icon === 'settings'"><path d="M12.22 2h-.44a2 2 0 0 0-2 2v.18a2 2 0 0 1-1 1.73l-.43.25a2 2 0 0 1-2 0l-.15-.08a2 2 0 0 0-2.73.73l-.22.38a2 2 0 0 0 .73 2.73l.15.1a2 2 0 0 1 1 1.72v.51a2 2 0 0 1-1 1.74l-.15.09a2 2 0 0 0-.73 2.73l.22.38a2 2 0 0 0 2.73.73l.15-.08a2 2 0 0 1 2 0l.43.25a2 2 0 0 1 1 1.73V20a2 2 0 0 0 2 2h.44a2 2 0 0 0 2-2v-.18a2 2 0 0 1 1-1.73l.43-.25a2 2 0 0 1 2 0l.15.08a2 2 0 0 0 2.73-.73l.22-.39a2 2 0 0 0-.73-2.73l-.15-.08a2 2 0 0 1-1-1.74v-.5a2 2 0 0 1 1-1.74l.15-.09a2 2 0 0 0 .73-2.73l-.22-.38a2 2 0 0 0-2.73-.73l-.15.08a2 2 0 0 1-2 0l-.43-.25a2 2 0 0 1-1-1.73V4a2 2 0 0 0-2-2z"/><circle cx="12" cy="12" r="3"/></template>
            </svg>
          </component>
          {{ item.label }}
          <span v-if="item.badge" class="ml-auto bg-orange-500 text-[11px] px-1.5 py-0.5 rounded-full">
            {{ item.badge }}
          </span>
        </router-link>

        <!-- Sous-écrans : dépliés uniquement dans la section courante, pour
             garder un menu court sans laisser d'écran inaccessible. -->
        <router-link
          v-for="child in (sectionOuverte(item) ? item.children : [])"
          :key="child.to"
          :to="child.to"
          class="sidebar-link flex items-center gap-3 pl-11 pr-3 py-2 rounded-lg text-[13px]"
          :class="isActive(child.to) ? 'active text-white' : 'text-marque-200/80'"
        >
          <span class="w-1 h-1 rounded-full bg-current opacity-60"></span>
          {{ child.label }}
        </router-link>
        </template>
      </template>
    </nav>

    <!-- User Profile -->
    <div class="p-4 border-t border-white/10 bg-marque-900/50">
      <div v-if="aPerdre" class="mb-3 rounded-xl bg-white/10 p-3 text-xs font-body" role="alert" data-test="saisies-a-perdre">
        <p>{{ aPerdre }} saisie(s) pas encore envoyée(s) : se déconnecter les efface.</p>
        <div class="mt-1 flex flex-wrap gap-2"><button type="button" class="min-h-10 px-3 rounded-lg font-semibold bg-white/10" @click="aPerdre = 0">Rester</button><button type="button" class="min-h-10 px-3 rounded-lg font-semibold underline" @click="deconnecter">Effacer et quitter</button></div>
      </div>
      <div class="flex items-center gap-3">
        <div class="w-9 h-9 bg-marque-600 rounded-lg flex items-center justify-center text-sm font-display font-bold">
          {{ userInitials }}
        </div>
        <div class="flex-1 min-w-0">
          <p class="text-sm font-medium truncate">{{ auth.user?.name || 'Utilisateur' }}</p>
          <p class="text-[11px] text-marque-200">{{ auth.user?.role || '' }}</p>
        </div>
        <button type="button" class="w-10 h-10 -mr-2 rounded-lg flex items-center justify-center text-marque-200 hover:text-white hover:bg-white/10 transition-colors" aria-label="Se déconnecter" title="Se déconnecter" @click="deconnecter">
          <svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" x2="9" y1="12" y2="12"/></svg>
        </button>
      </div>
    </div>
  </aside>
</template>

<style scoped>
.voile-enter-active, .voile-leave-active { transition: opacity .2s ease; }
.voile-enter-from, .voile-leave-to { opacity: 0; }
@media (prefers-reduced-motion: reduce) {
  .voile-enter-active, .voile-leave-active { transition: none; }
}
</style>
