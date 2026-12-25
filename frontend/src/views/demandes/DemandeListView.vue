<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import AppLayout from '@/components/shared/AppLayout.vue'
import AppBadge from '@/components/shared/AppBadge.vue'
import AppPagination from '@/components/shared/AppPagination.vue'
import { demandesService } from '@/services/demandes'
import { getErrorMessage } from '@/composables/useApi'
import { useAuth } from '@/composables/useAuth'
import { useSearch } from '@/composables/useSearch'
import { CHAMP, STATUTS_DEMANDE, montantFr, periodeFr } from '@/utils/mission'
import type { Demande, VueDemandes } from '@/types'

const props = defineProps<{ vue: VueDemandes }>()
const router = useRouter()
const { can } = useAuth()
const { query, debouncedQuery } = useSearch(300)

const TITRES: Record<VueDemandes, [string, string, string]> = {
  mes: ['Mes demandes', 'Demandes de mission que vous avez faites', 'Aucune demande. Commencez par en créer une.'],
  a_decider: ['À approuver', 'Demandes qui attendent votre décision, de la plus ancienne à la plus récente', 'Rien à approuver pour le moment.'],
  toutes: ['Toutes les demandes', 'Demandes envoyées par l’ensemble de l’organisation', 'Aucune demande ne correspond.'],
}
const titre = computed(() => TITRES[props.vue])

const demandes = ref<Demande[]>([])
const meta = ref({ current_page: 1, last_page: 1, per_page: 20, total: 0 })
const statut = ref('')
const page = ref(1)
const loading = ref(true)
const echec = ref('')
let demandeEnCours = 0

async function charger() {
  const numero = ++demandeEnCours
  loading.value = true
  echec.value = ''
  try {
    const r = await demandesService.list({ vue: props.vue, statut: statut.value || undefined, recherche: debouncedQuery.value || undefined, page: page.value })
    // Une réponse plus ancienne ne doit pas remplacer celle du dernier filtre.
    if (numero !== demandeEnCours) return
    demandes.value = r.items
    meta.value = r.meta
  } catch (e) {
    if (numero === demandeEnCours) echec.value = getErrorMessage(e, 'Impossible de charger les demandes.')
  } finally {
    if (numero === demandeEnCours) loading.value = false
  }
}
onMounted(charger)
// Un même écran sert les trois listes : on repart de zéro en passant de l'une à l'autre.
watch(() => props.vue, () => {
  demandes.value = []
  statut.value = ''
  query.value = ''
  page.value = 1
  void charger()
})
watch(page, charger)
watch([statut, debouncedQuery], () => {
  if (page.value === 1) void charger()
  else page.value = 1
})
</script>

<template>
  <AppLayout :title="titre[0]" :subtitle="titre[1]">
    <template #header-actions>
      <router-link v-if="can('demandes.creer')" to="/demandes/nouvelle" class="px-4 py-2.5 bg-marque-500 text-white rounded-xl text-sm font-display font-semibold hover:bg-marque-600">+ Nouvelle demande</router-link>
    </template>

    <div v-if="vue !== 'a_decider'" class="bg-white rounded-2xl border border-gray-100 p-4 sm:p-5 mb-6 grid grid-cols-1 sm:grid-cols-2 gap-4">
      <input v-model="query" type="search" placeholder="Numéro, objet, destination, demandeur…" aria-label="Rechercher une demande" :class="CHAMP">
      <select v-model="statut" aria-label="Statut" :class="CHAMP">
        <option value="">Tous les statuts</option>
        <option v-for="(s, code) in STATUTS_DEMANDE" :key="code" :value="code">{{ s.label }}</option>
      </select>
    </div>

    <div v-if="echec" class="bg-red-50 border border-red-200 rounded-xl p-4 mb-6 text-sm text-red-700" role="alert">
      {{ echec }} <button type="button" class="ml-2 min-h-10 px-2 font-semibold underline" @click="charger">Réessayer</button>
    </div>
    <p v-else-if="loading" class="text-center text-sm text-gray-400 font-body py-10">Chargement…</p>
    <p v-else-if="!demandes.length" class="bg-white rounded-2xl border border-gray-100 text-center text-sm text-gray-500 font-body py-12 px-4">{{ query || statut ? 'Aucune demande ne correspond.' : titre[2] }}</p>

    <!-- Fiches plutôt qu'un tableau : l'écran sert d'abord au téléphone. -->
    <ul v-else class="space-y-3">
      <li v-for="d in demandes" :key="d.id">
        <button type="button" class="w-full text-left bg-white rounded-2xl border border-gray-100 p-4 sm:p-5 hover:border-marque-200 transition-colors" @click="router.push(`/demandes/${d.id}`)">
          <div class="flex flex-wrap items-start justify-between gap-2">
            <div class="min-w-0">
              <p class="font-display font-bold text-gray-800 break-words">{{ d.objet }}</p>
              <p class="text-xs text-gray-500 font-body mt-0.5 break-words">
                {{ d.numero }}<template v-if="d.type === 'AVENANT'"> · Avenant</template> · {{ d.destination }} · {{ periodeFr(d.date_depart, d.date_retour) }}
              </p>
            </div>
            <AppBadge :variant="STATUTS_DEMANDE[d.statut].variant">{{ STATUTS_DEMANDE[d.statut].label }}</AppBadge>
          </div>
          <p class="text-xs text-gray-500 font-body mt-2 break-words">
            <template v-if="vue !== 'mes'">{{ d.demandeur_nom }} · </template>{{ montantFr(d.montant_estime) }}
            <template v-if="d.etape_courante"> · Étape : <strong class="text-gray-700">{{ d.etape_courante }}</strong></template>
          </p>
        </button>
      </li>
    </ul>
    <AppPagination v-if="vue !== 'a_decider' && meta.last_page > 1" class="mt-4 bg-white rounded-2xl" :current-page="meta.current_page" :last-page="meta.last_page" :total="meta.total" @page-change="page = $event" />
  </AppLayout>
</template>
