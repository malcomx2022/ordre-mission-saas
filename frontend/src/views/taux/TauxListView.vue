<script setup lang="ts">
import { ref, computed, onMounted } from 'vue'
import AppLayout from '@/components/shared/AppLayout.vue'
import AppCard from '@/components/shared/AppCard.vue'
import { baremesService } from '@/services/baremes'
import { useAuth } from '@/composables/useAuth'
import { typeLabel, typesPourZone, useReferentiels, zoneLabel, zoneParDefaut } from '@/composables/useReferentiels'
import { symbole } from '@/composables/usePays'
import type { Bareme, Categorie, ZoneCode, TypePriseEnCharge } from '@/types'

const { canManageBaremes } = useAuth()
const loading = ref(true)
const baremes = ref<Bareme[]>([])
const zone = ref<ZoneCode>(zoneParDefaut())

const { zones, categories } = useReferentiels()

const jumelle = computed(() => zones.value.find((z) => z.code === zone.value)?.jumelle)
const types = computed(() => typesPourZone(zone.value))
const fmt = (n: number) => n.toLocaleString('fr-FR')

function taux(categorie: Categorie, type: TypePriseEnCharge): number | null {
  const b = baremes.value.find((x) => x.categorie === categorie && x.zone_code === zone.value && x.type_prise_en_charge === type)
  return b ? b.taux_journalier : null
}

onMounted(async () => {
  try {
    baremes.value = await baremesService.list()
  } finally {
    loading.value = false
  }
})
</script>

<template>
  <AppLayout title="Barème des indemnités" subtitle="Taux journaliers par catégorie, zone et prise en charge">
    <template #header-actions>
      <router-link v-if="canManageBaremes()" to="/taux/configurer" class="px-4 py-2.5 bg-marque-500 text-white rounded-xl text-sm font-display font-semibold hover:bg-marque-600">Modifier le barème</router-link>
    </template>

    <div class="flex flex-wrap gap-2 mb-6">
      <button
        v-for="z in zones" :key="z.code"
        class="px-4 py-2.5 rounded-xl text-sm font-display font-semibold"
        :class="zone === z.code ? 'bg-marque-500 text-white' : 'bg-white border border-gray-200 text-gray-700 hover:bg-gray-50'"
        @click="zone = z.code"
      >{{ z.libelle_court || z.libelle }}</button>
    </div>

    <AppCard>
      <p v-if="loading" class="text-center text-gray-400 font-body py-8">Chargement…</p>
      <div v-else class="overflow-x-auto">
        <table class="w-full text-sm font-body">
          <thead>
            <tr class="bg-gray-50 text-left text-xs font-display text-gray-500 uppercase">
              <th class="px-4 py-3">Catégorie</th>
              <th v-for="t in types" :key="t" class="px-4 py-3 text-right">{{ typeLabel(t) }}</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-gray-50">
            <tr v-for="c in categories" :key="c.code" class="hover:bg-gray-50">
              <td class="px-4 py-3 font-display font-bold text-marque-700">{{ c.libelle }}</td>
              <td v-for="t in types" :key="t" class="px-4 py-3 text-right">
                <span v-if="taux(c.code, t) !== null" class="font-display font-semibold text-gray-800">{{ fmt(taux(c.code, t)!) }}</span>
                <span v-else class="text-gray-300">—</span>
              </td>
            </tr>
          </tbody>
        </table>
        <p class="text-[11px] text-gray-400 font-body mt-3">Montants en {{ symbole }} / jour.<template v-if="jumelle"> Taux identiques à ceux de « {{ zoneLabel(jumelle) }} ».</template></p>
      </div>
    </AppCard>
  </AppLayout>
</template>
