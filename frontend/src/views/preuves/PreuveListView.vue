<script setup lang="ts">
/**
 * File de vérification des preuves de mission (Finances › Preuves de mission).
 * Le reliquat d'un OM n'est payé qu'avec une preuve ACCEPTEE.
 */
import { onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import AppLayout from '@/components/shared/AppLayout.vue'
import AppPagination from '@/components/shared/AppPagination.vue'
import { preuvesService } from '@/services/preuves'
import { STATUT_PREUVE_LABELS, type CompteursPreuves, type Preuve, type StatutPreuve } from '@/types'

const router = useRouter()

const preuves = ref<Preuve[]>([])
const compteurs = ref<CompteursPreuves>({ soumises: 0, acceptees: 0, refusees: 0, om_sans_preuve: 0 })
const loading = ref(true)
const filtre = ref<'' | StatutPreuve>('SOUMISE')
const recherche = ref('')
const currentPage = ref(1)
const totalPages = ref(1)
const totalItems = ref(0)

const FILTRES: [('' | StatutPreuve), string][] = [['SOUMISE', 'À vérifier'], ['ACCEPTEE', 'Acceptées'], ['REFUSEE', 'Refusées'], ['', 'Toutes']]
const BADGE: Record<StatutPreuve, string> = {
  SOUMISE: 'bg-gold-50 text-gold-600',
  ACCEPTEE: 'bg-green-50 text-green-700',
  REFUSEE: 'bg-red-50 text-red-600',
}

const date = (iso: string | null) => (iso ? new Date(iso).toLocaleDateString('fr-FR') : '—')
const fmt = (v: number) => v.toLocaleString('fr-FR')

async function load() {
  loading.value = true
  try {
    const { page, compteurs: c } = await preuvesService.file({
      page: currentPage.value,
      statut: filtre.value || undefined,
      search: recherche.value || undefined,
    })
    preuves.value = page.items
    compteurs.value = c
    currentPage.value = page.meta.current_page
    totalPages.value = page.meta.last_page
    totalItems.value = page.meta.total
  } finally {
    loading.value = false
  }
}

function changerFiltre(v: '' | StatutPreuve) {
  filtre.value = v
  currentPage.value = 1
  load()
}

function changePage(p: number) {
  currentPage.value = p
  load()
}

let minuterie: ReturnType<typeof setTimeout> | undefined
watch(recherche, () => {
  clearTimeout(minuterie)
  minuterie = setTimeout(() => { currentPage.value = 1; load() }, 300)
})
onBeforeUnmount(() => clearTimeout(minuterie))

onMounted(load)
</script>

<template>
  <AppLayout title="Preuves de mission" subtitle="Justificatifs du reliquat déposés par les agents">
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
      <button class="group text-left bg-white rounded-2xl p-5 border border-gray-100 card-hover relative overflow-hidden" @click="changerFiltre('SOUMISE')">
        <div class="absolute top-0 left-0 right-0 h-1 bg-gold-400 scale-x-0 group-hover:scale-x-100 transition-transform duration-500 origin-left"></div>
        <p class="text-xs font-display text-gray-500">À vérifier</p>
        <p class="font-display text-3xl font-extrabold text-gold-600 mt-1">{{ compteurs.soumises }}</p>
      </button>
      <button class="group text-left bg-white rounded-2xl p-5 border border-gray-100 card-hover relative overflow-hidden" @click="changerFiltre('ACCEPTEE')">
        <div class="absolute top-0 left-0 right-0 h-1 bg-marque-500 scale-x-0 group-hover:scale-x-100 transition-transform duration-500 origin-left"></div>
        <p class="text-xs font-display text-gray-500">Acceptées</p>
        <p class="font-display text-3xl font-extrabold text-marque-600 mt-1">{{ compteurs.acceptees }}</p>
      </button>
      <button class="group text-left bg-white rounded-2xl p-5 border border-gray-100 card-hover relative overflow-hidden" @click="changerFiltre('REFUSEE')">
        <div class="absolute top-0 left-0 right-0 h-1 bg-red-500 scale-x-0 group-hover:scale-x-100 transition-transform duration-500 origin-left"></div>
        <p class="text-xs font-display text-gray-500">Refusées</p>
        <p class="font-display text-3xl font-extrabold text-red-600 mt-1">{{ compteurs.refusees }}</p>
      </button>
      <div class="bg-white rounded-2xl p-5 border border-gray-100">
        <p class="text-xs font-display text-gray-500">OM sans preuve acceptée</p>
        <p class="font-display text-3xl font-extrabold text-gray-900 mt-1">{{ compteurs.om_sans_preuve }}</p>
        <p class="text-[11px] text-gray-400 mt-1">Reliquats retenus jusqu’à justification</p>
      </div>
    </div>

    <div class="bg-blue-50 border border-blue-100 rounded-2xl p-4 mb-6 text-sm font-body text-blue-800">
      Les agents déposent leur attestation sur le portail public <strong>/preuve</strong> (référence de l’OM + matricule),
      indiqué sur leur ordre de mission. Une preuve acceptée ouvre le paiement du reliquat et rejoint l’état des reliquats.
    </div>

    <div class="flex flex-wrap items-center gap-3 mb-6">
      <div class="inline-flex max-w-full overflow-x-auto rounded-xl border border-gray-200">
        <button
          v-for="f in FILTRES" :key="f[0]"
          class="shrink-0 whitespace-nowrap min-h-10 lg:min-h-0 px-4 py-2 text-sm font-display font-medium transition-colors"
          :class="filtre === f[0] ? 'bg-marque-500 text-white' : 'bg-white text-gray-600 hover:bg-gray-50'"
          @click="changerFiltre(f[0])"
        >{{ f[1] }}</button>
      </div>
      <input
        v-model="recherche" type="search"
        placeholder="Rechercher (bénéficiaire, matricule, réf. OM, n° de dépôt)…"
        class="w-80 max-w-full px-4 py-2 rounded-xl border border-gray-200 bg-white text-sm font-body focus:outline-none focus:ring-2 focus:ring-marque-500/30 focus:border-marque-500"
      >
    </div>

    <div class="bg-white rounded-2xl border border-gray-100 overflow-hidden">
      <div class="overflow-x-auto">
        <table class="w-full text-sm">
          <thead>
            <tr class="bg-gray-50 text-left text-xs font-display text-gray-500 uppercase tracking-wider">
              <th class="px-5 py-3">Dépôt</th>
              <th class="px-5 py-3">Bénéficiaire</th>
              <th class="px-5 py-3">OM / mission</th>
              <th class="px-5 py-3 text-right">Reliquat</th>
              <th class="px-5 py-3">Fichier</th>
              <th class="px-5 py-3">Statut</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-gray-50">
            <tr v-if="loading"><td colspan="6" class="px-5 py-10 text-center text-gray-400 font-body">Chargement…</td></tr>
            <tr v-else-if="!preuves.length"><td colspan="6" class="px-5 py-10 text-center text-gray-400 font-body">Aucune preuve dans cette file.</td></tr>
            <tr
              v-for="p in preuves" :key="p.id"
              class="hover:bg-marque-50/30 transition-colors cursor-pointer"
              @click="router.push(`/preuves/${p.id}`)"
            >
              <td class="px-5 py-3">
                <p class="font-display font-semibold text-gray-900">{{ p.depot }}</p>
                <p class="text-xs text-gray-400">{{ date(p.deposee_le) }} · {{ p.source === 'AGENT' ? 'Portail agent' : 'Guichet' }}</p>
              </td>
              <td class="px-5 py-3">
                <p class="text-gray-900">{{ p.ordre_mission?.beneficiaire }}</p>
                <p class="text-xs text-gray-400">{{ p.ordre_mission?.matricule }}</p>
              </td>
              <td class="px-5 py-3">
                <p class="text-gray-900">{{ p.ordre_mission?.reference_om }}</p>
                <p class="text-xs text-gray-400 truncate max-w-[16rem]">{{ p.mission?.objet }} — {{ p.mission?.destination }}</p>
              </td>
              <td class="whitespace-nowrap px-5 py-3 text-right font-display font-semibold text-gray-900">{{ fmt(p.ordre_mission?.reliquat ?? 0) }}</td>
              <td class="px-5 py-3 max-w-[16rem]">
                <p class="text-gray-600 truncate">{{ p.nom }}</p>
                <p
                  v-if="p.statut === 'REFUSEE' && p.motif_refus"
                  class="text-xs text-red-600 mt-0.5 line-clamp-2"
                  :title="p.motif_refus"
                  data-test="motif-refus"
                >
                  Motif : {{ p.motif_refus }}
                </p>
              </td>
              <td class="px-5 py-3">
                <span class="px-3 py-1 rounded-full text-[11px] font-bold" :class="BADGE[p.statut]">{{ STATUT_PREUVE_LABELS[p.statut] }}</span>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <AppPagination class="mt-4" :current-page="currentPage" :last-page="totalPages" :total="totalItems" @page-change="changePage" />
  </AppLayout>
</template>
