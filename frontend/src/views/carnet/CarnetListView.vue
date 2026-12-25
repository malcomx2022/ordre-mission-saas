<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import AppLayout from '@/components/shared/AppLayout.vue'
import AppAlert from '@/components/shared/AppAlert.vue'
import AppBadge from '@/components/shared/AppBadge.vue'
import InstallerApplication from '@/components/shared/InstallerApplication.vue'
import HorsConnexion from '@/components/demandes/HorsConnexion.vue'
import SaisiesEnAttente from '@/components/demandes/SaisiesEnAttente.vue'
import { enLigne } from '@/composables/useConnexion'
import { envois } from '@/composables/useSaisies'
import { carnetService } from '@/services/carnet'
import { getErrorMessage } from '@/composables/useApi'
import { useAuth } from '@/composables/useAuth'
import { STATUTS_RAPPORT, aujourdhui, periodeFr } from '@/utils/mission'
import type { CarnetResume } from '@/types'

const { user, can } = useAuth()
const missions = ref<CarnetResume[]>([])
const loading = ref(true)
const echec = ref('')

async function charger() {
  loading.value = true
  echec.value = ''
  try {
    missions.value = await carnetService.list()
  } catch (e) {
    echec.value = getErrorMessage(e, 'Impossible de charger votre carnet.')
  } finally {
    loading.value = false
  }
}
watch(envois, () => void charger())
const jour = aujourdhui()
/** QR code scanné sur place : le code suit la personne jusqu'à sa mission en cours. */
const router = useRouter()
const code = String(useRoute().query?.code ?? '').slice(0, 40)
const lien = (id: number) => ({ path: `/carnet/${id}`, query: code ? { code } : {} })
onMounted(async () => {
  await charger()
  if (!code) return
  const enCours = missions.value.filter((m) => !m.annulee && m.date_depart <= jour && m.date_retour >= jour)
  if (enCours.length === 1) await router.replace(lien(enCours[0]!.id))
})
const groupes = computed(() => {
  const enVigueur = missions.value.filter((m) => !m.annulee)
  return [
    { titre: 'En cours', missions: enVigueur.filter((m) => m.date_depart <= jour && m.date_retour >= jour) },
    { titre: 'À venir', missions: enVigueur.filter((m) => m.date_depart > jour).reverse() },
    { titre: 'Rapport à rendre', missions: enVigueur.filter((m) => m.date_retour < jour && !['SOUMIS', 'VALIDE'].includes(m.rapport ?? '')) },
    { titre: 'Terminées', missions: enVigueur.filter((m) => m.date_retour < jour && ['SOUMIS', 'VALIDE'].includes(m.rapport ?? '')) },
    { titre: 'Annulées', missions: missions.value.filter((m) => m.annulee) },
  ].filter((g) => g.missions.length)
})
</script>

<template>
  <AppLayout title="Mon carnet de mission" subtitle="Vos ordres, vos itinéraires et vos rapports">
    <div class="max-w-4xl mx-auto space-y-6">
      <HorsConnexion />
      <SaisiesEnAttente />
      <p v-if="!enLigne && can('demandes.creer')"><router-link to="/demandes/hors-connexion" class="min-h-10 inline-flex items-center text-sm font-display font-semibold text-marque-600 hover:underline">Préparer une demande de mission</router-link></p>
      <AppAlert v-if="code" type="info" role="status">Code lu : <strong>{{ code }}</strong>. Ouvrez la mission concernée pour signaler votre passage.</AppAlert>
      <InstallerApplication masquable />
      <div v-if="echec" class="bg-red-50 border border-red-200 rounded-xl p-4 text-sm text-red-700" role="alert">
        {{ echec }} <button type="button" class="ml-2 min-h-10 px-2 font-semibold underline" @click="charger">Réessayer</button>
      </div>
      <p v-else-if="loading" class="text-center text-sm text-gray-400 font-body py-10">Chargement…</p>
      <div v-else-if="!missions.length" class="bg-white rounded-2xl border border-gray-100 text-center text-sm text-gray-500 font-body py-12 px-4">
        <template v-if="user?.agent_id">Aucune mission pour le moment. Elle apparaîtra ici dès son approbation.</template>
        <template v-else>Votre compte n’est rattaché à aucune fiche du personnel : demandez à votre administrateur de faire le lien.</template>
        <p v-if="can('demandes.creer')"><router-link to="/demandes/nouvelle" class="min-h-10 inline-flex items-center font-display font-semibold text-marque-600 hover:underline">Demander une mission</router-link></p>
      </div>
      <section v-for="g in groupes" :key="g.titre">
        <h2 class="font-display font-bold text-gray-800 text-sm mb-2">{{ g.titre }}</h2>
        <ul class="space-y-3">
          <li v-for="m in g.missions" :key="m.id">
            <router-link :to="lien(m.id)" class="block bg-white rounded-2xl border border-gray-100 p-4 hover:border-marque-200 transition-colors">
              <div class="flex flex-wrap items-start justify-between gap-2">
                <p class="min-w-0 font-display font-bold text-gray-800 break-words" :class="m.annulee ? 'line-through text-gray-400' : ''">{{ m.objet }}</p>
                <AppBadge v-if="m.annulee" variant="danger">Annulée</AppBadge>
                <AppBadge v-else-if="m.rapport" :variant="STATUTS_RAPPORT[m.rapport].variant">{{ STATUTS_RAPPORT[m.rapport].label }}</AppBadge>
              </div>
              <p class="text-xs text-gray-500 font-body mt-1 break-words">{{ m.destination }} · {{ periodeFr(m.date_depart, m.date_retour) }}<template v-if="m.reference"> · {{ m.reference }}</template></p>
            </router-link>
          </li>
        </ul>
      </section>
    </div>
  </AppLayout>
</template>
