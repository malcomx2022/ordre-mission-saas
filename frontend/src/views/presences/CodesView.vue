<script setup lang="ts">
/** QR codes temporaires d'un site : à afficher sur place, ils expirent d'eux-mêmes. */
import { onMounted, ref } from 'vue'
import AppLayout from '@/components/shared/AppLayout.vue'
import AppAlert from '@/components/shared/AppAlert.vue'
import AppButton from '@/components/shared/AppButton.vue'
import AppCard from '@/components/shared/AppCard.vue'
import CodeCarte from '@/components/terrain/CodeCarte.vue'
import EcranListe from '@/components/terrain/EcranListe.vue'
import { presencesService } from '@/services/terrain'
import { useActions } from '@/composables/useActions'
import { useListe } from '@/composables/useListe'
import { CHAMP, ETIQUETTE } from '@/utils/mission'
import type { CodeTerrain } from '@/types'

const sites = ref<{ id: number; libelle: string }[]>([])
const { lignes: codes, loading, echec, charger } = useListe<CodeTerrain>(async () => {
  const r = await presencesService.codes()
  sites.value = r.sites ?? []
  return r.codes ?? []
}, 'Impossible de charger les codes.')
onMounted(charger)

const { enCours, erreurs, agir } = useActions()
const site = ref<number | ''>('')
const heures = ref(8)
async function creer() {
  if (await agir('creer', () => presencesService.creerCode({ site_id: Number(site.value), heures: heures.value }), 'Code prêt à afficher.')) await charger()
}
async function retirer(id: number) {
  if (await agir(`retirer-${id}`, () => presencesService.retirerCode(id), 'Code retiré.')) await charger()
}
</script>

<template>
  <AppLayout title="Codes temporaires" subtitle="À afficher sur le lieu de la mission : le scanner constate le passage">
    <div class="max-w-5xl mx-auto space-y-5">
      <AppCard>
        <h2 class="font-display font-bold text-gray-800 mb-3">Nouveau code pour un site</h2>
        <AppAlert v-if="Object.keys(erreurs).length" type="error" role="alert" class="mb-3">{{ Object.values(erreurs).flat()[0] }}</AppAlert>
        <form class="flex flex-col sm:flex-row gap-3 sm:items-end" @submit.prevent="creer">
          <label class="block flex-1 min-w-0"><span :class="ETIQUETTE">Site *</span><select v-model="site" required :class="CHAMP" name="site"><option value="" disabled>Choisir…</option><option v-for="s in sites" :key="s.id" :value="s.id">{{ s.libelle }}</option></select></label>
          <label class="block sm:w-40"><span :class="ETIQUETTE">Durée (heures) *</span><input v-model.number="heures" type="number" min="1" max="72" required :class="CHAMP" name="heures"></label>
          <AppButton type="submit" :loading="enCours === 'creer'">Créer</AppButton>
        </form>
        <p class="text-xs text-gray-500 font-body mt-3">Un code ne sert qu’à qui est en mission. Pour une mission précise, créez-le depuis sa page dans Présences.</p>
      </AppCard>
      <EcranListe :echec="echec" :loading="loading" :vide="!codes.length" texte-vide="Aucun code en cours." @recharger="charger">
        <ul class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
          <li v-for="c in codes" :key="c.id"><CodeCarte :code="c" :retrait="enCours === `retirer-${c.id}`" @retirer="retirer(c.id)" /></li>
        </ul>
      </EcranListe>
    </div>
  </AppLayout>
</template>
