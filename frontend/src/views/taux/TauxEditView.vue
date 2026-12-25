<script setup lang="ts">
import { computed, ref, onMounted } from 'vue'
import AppLayout from '@/components/shared/AppLayout.vue'
import AppCard from '@/components/shared/AppCard.vue'
import AppButton from '@/components/shared/AppButton.vue'
import { baremesService } from '@/services/baremes'
import { useToast } from '@/composables/useToast'
import { getErrorMessage } from '@/composables/useApi'
import { categorieLabel, typeLabel, typesPourZone, useReferentiels, zoneLabel, zoneParDefaut } from '@/composables/useReferentiels'
import { enDevise } from '@/composables/usePays'
import type { Bareme, ZoneCode } from '@/types'

const toast = useToast()
const loading = ref(true)
const saving = ref(false)
const baremes = ref<Bareme[]>([])
const modifies = ref<Record<string, number>>({})

const { zones, categories } = useReferentiels()
const zone = ref<ZoneCode>(zoneParDefaut())
/** Zone dont les taux suivent ceux de la zone affichée (et inversement). */
const jumelle = computed(() => zones.value.find((z) => z.code === zone.value)?.jumelle)


interface Case { cle: string; id: number | null; categorie: string; type: string; taux: number | null }

/** Toutes les cases de la zone : une organisation neuve part d'une grille vide, à remplir. */
const cases = computed<Case[]>(() => categories.value.flatMap((c) => typesPourZone(zone.value).map((type) => {
  const b = baremes.value.find((x) => x.zone_code === zone.value && x.categorie === c.code && x.type_prise_en_charge === type)
  return { cle: `${c.code}|${zone.value}|${type}`, id: b?.id ?? null, categorie: c.code, type, taux: b?.taux_journalier ?? null }
})))

function onEdit(c: Case, valeur: string) {
  const n = Number(valeur)
  if (valeur !== '' && !Number.isNaN(n) && n !== c.taux) modifies.value[c.cle] = n
  else delete modifies.value[c.cle]
}

function ecrire(cle: string) {
  const [categorie, zone_code, type_prise_en_charge] = cle.split('|') as [string, string, string]
  const b = baremes.value.find((x) => x.categorie === categorie && x.zone_code === zone_code && x.type_prise_en_charge === type_prise_en_charge)
  const taux_journalier = modifies.value[cle]!
  return b ? baremesService.update(b.id, { taux_journalier }) : baremesService.create({ categorie, zone_code, type_prise_en_charge, taux_journalier })
}

async function enregistrer() {
  const cles = Object.keys(modifies.value)
  if (!cles.length) { toast.warning('Aucune modification.'); return }
  saving.value = true
  try {
    // Une requête par taux : un refus n'annule pas les autres. Les taux enregistrés quittent
    // la liste des modifications, les refusés y restent (saisie conservée) avec le motif.
    const resultats = await Promise.allSettled(cles.map(ecrire))
    const echecs = resultats.filter((r): r is PromiseRejectedResult => r.status === 'rejected')
    const enregistres = cles.filter((_, i) => resultats[i]!.status === 'fulfilled')
    for (const cle of enregistres) delete modifies.value[cle]
    if (enregistres.length) {
      toast.success(`${enregistres.length} taux mis à jour.`)
      baremes.value = await baremesService.list()
    }
    if (echecs.length) toast.error(getErrorMessage(echecs[0]!.reason, "Échec de l'enregistrement."))
  } catch (e) {
    toast.error(getErrorMessage(e, "Échec de l'enregistrement."))
  } finally {
    saving.value = false
  }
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
  <AppLayout title="Modifier le barème" :subtitle="`Taux journaliers ${enDevise}`">
    <template #header-actions>
      <router-link to="/taux" class="px-4 py-2.5 border border-gray-200 rounded-xl text-sm font-display font-medium text-gray-700 hover:bg-gray-50">← Barème</router-link>
    </template>

    <div class="flex flex-wrap gap-2 mb-3">
      <button v-for="z in zones" :key="z.code" class="px-4 py-2.5 rounded-xl text-sm font-display font-semibold" :class="zone === z.code ? 'bg-marque-500 text-white' : 'bg-white border border-gray-200 text-gray-700 hover:bg-gray-50'" @click="zone = z.code">{{ z.libelle_court || z.libelle }}</button>
    </div>
    <p v-if="jumelle" class="text-[11px] text-gray-400 font-body mb-6">
      Cette zone partage ses taux avec « {{ zoneLabel(jumelle) }} » : modifier l'une met l'autre à jour automatiquement.
    </p>

    <AppCard>
      <p v-if="loading" class="text-center text-gray-400 font-body py-8">Chargement…</p>
      <div v-else>
        <div class="overflow-x-auto">
          <table class="w-full text-sm font-body">
            <thead>
              <tr class="text-left text-[11px] text-gray-400 uppercase border-b border-gray-100">
                <th class="py-2">Catégorie</th><th>Type</th><th class="text-right">Taux journalier {{ enDevise }}</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="c in cases" :key="c.cle" class="border-b border-gray-50">
                <td class="py-2 font-display font-semibold text-marque-700">{{ categorieLabel(c.categorie) }}</td>
                <td>{{ typeLabel(c.type) }}</td>
                <td class="text-right">
                  <input
                    type="number" min="0" :value="modifies[c.cle] ?? c.taux ?? ''" :aria-label="`${categorieLabel(c.categorie)}, ${typeLabel(c.type)}`" placeholder="—"
                    class="w-32 px-3 py-1.5 rounded-lg border border-gray-200 text-right text-sm font-body focus:outline-none focus:border-marque-500"
                    :class="modifies[c.cle] !== undefined ? 'border-gold-400 bg-gold-50' : ''"
                    @input="onEdit(c, ($event.target as HTMLInputElement).value)"
                  >
                </td>
              </tr>
            </tbody>
          </table>
        </div>
        <div class="flex justify-end mt-5">
          <AppButton :loading="saving" @click="enregistrer">Enregistrer les modifications</AppButton>
        </div>
      </div>
    </AppCard>
  </AppLayout>
</template>
