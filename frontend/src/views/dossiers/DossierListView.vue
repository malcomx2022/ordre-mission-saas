<script setup lang="ts">
import { onMounted, ref, watch } from 'vue'
import AppLayout from '@/components/shared/AppLayout.vue'
import AppBadge from '@/components/shared/AppBadge.vue'
import AppButton from '@/components/shared/AppButton.vue'
import AppPagination from '@/components/shared/AppPagination.vue'
import EcranListe from '@/components/terrain/EcranListe.vue'
import OngletsFiltre from '@/components/terrain/OngletsFiltre.vue'
import { dossiersService } from '@/services/terrain'
import { useListe } from '@/composables/useListe'
import { CHAMP, dateFr, periodeFr } from '@/utils/mission'
import type { DossierResume } from '@/types'

const ONGLETS = [['OUVERT', 'Ouverts'], ['CLOS', 'Clos']] as const
const etat = ref<'OUVERT' | 'CLOS'>('OUVERT')
const recherche = ref('')
const page = ref(1)
const pages = ref(1)
const total = ref(0)
const { lignes, loading, echec, charger } = useListe<DossierResume>(async () => {
  const r = await dossiersService.list({ etat: etat.value, page: page.value, ...(recherche.value.trim() ? { search: recherche.value.trim() } : {}) })
  pages.value = r.pages ?? 1
  total.value = r.total ?? 0
  return r.dossiers ?? []
}, 'Impossible de charger les dossiers.')
function depuisLeDebut() {
  page.value = 1
  void charger()
}
watch(etat, depuisLeDebut)
onMounted(charger)
</script>

<template>
  <AppLayout title="Dossiers de mission" subtitle="De la demande au dernier règlement, réunis puis clos">
    <div class="max-w-5xl mx-auto">
      <OngletsFiltre v-model="etat" :onglets="ONGLETS" label="Filtrer les dossiers" />
      <form class="flex flex-col sm:flex-row gap-3 mb-4" role="search" @submit.prevent="depuisLeDebut">
        <input v-model="recherche" type="search" maxlength="100" placeholder="Objet ou destination" aria-label="Rechercher un dossier" :class="CHAMP" class="sm:max-w-xs">
        <AppButton type="submit" size="sm" variant="outline">Rechercher</AppButton>
      </form>
      <EcranListe :echec="echec" :loading="loading" :vide="!lignes.length" :texte-vide="etat === 'CLOS' ? 'Aucun dossier clos.' : 'Aucun dossier ouvert.'" @recharger="charger">
        <ul class="space-y-3 mb-4">
          <li v-for="d in lignes" :key="d.id">
            <router-link :to="`/dossiers/${d.id}`" class="block bg-white rounded-2xl border border-gray-100 p-4 hover:border-marque-200 transition-colors">
              <div class="flex flex-wrap items-start justify-between gap-2">
                <p class="min-w-0 font-display font-bold text-gray-800 break-words">{{ d.objet }}</p>
                <AppBadge :variant="d.close_le ? 'success' : d.restes ? 'neutral' : 'info'">{{ d.close_le ? `Clos le ${dateFr(d.close_le)}` : d.restes ? `${d.restes} point(s) à régler` : 'Prêt à clore' }}</AppBadge>
              </div>
              <p class="text-xs text-gray-500 font-body mt-1 break-words">{{ d.destination }} · {{ periodeFr(d.date_depart, d.date_retour) }} · {{ d.ordres }} personne(s)</p>
            </router-link>
          </li>
        </ul>
        <AppPagination :current-page="page" :last-page="pages" :total="total" @page-change="(p: number) => { page = p; charger() }" />
      </EcranListe>
    </div>
  </AppLayout>
</template>
