<script setup lang="ts">
/** Cours des devises, tenus par la comptabilité. Un cours déjà appliqué à une dépense ne la change plus. */
import { computed, onMounted, ref } from 'vue'
import AppLayout from '@/components/shared/AppLayout.vue'
import AppAlert from '@/components/shared/AppAlert.vue'
import AppButton from '@/components/shared/AppButton.vue'
import AppCard from '@/components/shared/AppCard.vue'
import EcranListe from '@/components/terrain/EcranListe.vue'
import { changeService } from '@/services/analyses'
import { getErrorMessage } from '@/composables/useApi'
import { useActions } from '@/composables/useActions'
import { symbole } from '@/composables/usePays'
import { tauxFr } from '@/utils/devise'
import { CHAMP, ETIQUETTE, aujourdhui, dateFr } from '@/utils/mission'
import type { EtatChange } from '@/types'

const { enCours, erreurs, agir } = useActions()
const etat = ref<EtatChange | null>(null)
const loading = ref(true)
const echec = ref('')
const form = ref({ devise: '', taux: '', date_effet: aujourdhui(), source: '' })
/** Une parité fixée par traité ne se saisit pas. */
const libres = computed(() => etat.value?.devises.filter((d) => !d.parite) ?? [])
const fixes = computed(() => etat.value?.devises.filter((d) => d.parite) ?? [])

async function charger() {
  echec.value = ''
  try {
    etat.value = await changeService.lire()
  } catch (e) {
    echec.value = getErrorMessage(e, 'Impossible de charger les cours.')
  } finally {
    loading.value = false
  }
}
onMounted(charger)

async function enregistrer() {
  const ok = await agir('cours', () => changeService.enregistrer({ ...form.value, taux: String(form.value.taux).replace(',', '.'), source: form.value.source.trim() }), 'Cours enregistré.')
  if (!ok) return
  form.value.taux = ''
  await charger()
}
async function supprimer(id: number) {
  if (await agir(`supprimer-${id}`, () => changeService.supprimer(id), 'Cours supprimé.')) await charger()
}
</script>

<template>
  <AppLayout title="Cours des devises" subtitle="Ils convertissent les dépenses payées à l’étranger">
    <div class="max-w-4xl mx-auto space-y-5">
      <EcranListe :echec="echec" :loading="loading" :vide="!etat" texte-vide="Aucune devise." @recharger="charger">
        <template v-if="etat">
          <AppCard>
            <h2 class="font-display font-bold text-gray-800">Nouveau cours</h2>
            <p class="mt-1 text-sm font-body text-gray-600">Il vaut à partir de sa date, jusqu’au suivant. Sans cours, une dépense dans cette devise est refusée.<template v-for="d in fixes" :key="d.code"> {{ d.nom }} : parité fixe, 1 {{ d.code }} = {{ tauxFr(d.parite!) }} {{ symbole }}.</template></p>
            <form class="mt-4 space-y-4" data-test="form-cours" @submit.prevent="enregistrer">
              <AppAlert v-if="Object.keys(erreurs).length" type="error" role="alert"><p v-for="m in Object.values(erreurs).flat()" :key="m">{{ m }}</p></AppAlert>
              <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <label class="block"><span :class="ETIQUETTE">Devise *</span><select v-model="form.devise" required name="devise" :class="CHAMP"><option value="" disabled>Choisir…</option><option v-for="d in libres" :key="d.code" :value="d.code">{{ d.nom }} ({{ d.code }})</option></select></label>
                <label class="block"><span :class="ETIQUETTE">1 {{ form.devise || 'unité' }} en {{ symbole }} *</span><input v-model="form.taux" required inputmode="decimal" pattern="\d{1,9}([.,]\d{1,6})?" name="taux" :class="CHAMP"></label>
                <label class="block"><span :class="ETIQUETTE">À partir du *</span><input v-model="form.date_effet" type="date" required :max="aujourdhui()" name="date_effet" :class="CHAMP"></label>
                <label class="block"><span :class="ETIQUETTE">Source *</span><input v-model="form.source" required minlength="3" maxlength="150" placeholder="Banque centrale, bordereau de change…" name="source" :class="CHAMP"></label>
              </div>
              <AppButton type="submit" :loading="enCours === 'cours'">Enregistrer le cours</AppButton>
            </form>
          </AppCard>
          <AppCard>
            <h2 class="font-display font-bold text-gray-800 mb-2">Cours enregistrés</h2>
            <p v-if="!etat.cours.length" class="text-sm font-body text-gray-500">Aucun cours enregistré.</p>
            <ul v-else class="divide-y divide-gray-100">
              <li v-for="c in etat.cours" :key="c.id" class="py-2 flex items-center justify-between gap-3 text-sm font-body">
                <div class="min-w-0"><p class="font-display font-semibold text-gray-800">1 {{ c.devise }} = {{ tauxFr(c.taux) }} {{ symbole }}</p><p class="text-xs text-gray-500 break-words">depuis le {{ dateFr(c.date_effet) }} · {{ c.source }} · {{ c.saisi_par }}</p></div>
                <button type="button" class="shrink-0 min-h-10 px-3 rounded-lg text-sm font-display font-semibold text-red-600 hover:bg-red-50" :disabled="!!enCours" :aria-label="`Supprimer le cours ${c.devise} du ${dateFr(c.date_effet)}`" @click="supprimer(c.id)">Supprimer</button>
              </li>
            </ul>
          </AppCard>
        </template>
      </EcranListe>
    </div>
  </AppLayout>
</template>
