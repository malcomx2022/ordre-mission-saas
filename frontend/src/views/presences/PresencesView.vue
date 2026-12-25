<script setup lang="ts">
import { ref, watch } from 'vue'
import AppLayout from '@/components/shared/AppLayout.vue'
import AppBadge from '@/components/shared/AppBadge.vue'
import AppButton from '@/components/shared/AppButton.vue'
import DialogueMotif from '@/components/terrain/DialogueMotif.vue'
import EcranListe from '@/components/terrain/EcranListe.vue'
import OngletsFiltre from '@/components/terrain/OngletsFiltre.vue'
import PassageLigne from '@/components/terrain/PassageLigne.vue'
import { presencesService } from '@/services/terrain'
import { useActions } from '@/composables/useActions'
import { useListe } from '@/composables/useListe'
import { CHAMP, periodeFr } from '@/utils/mission'
import type { MissionAConstater, PassageATraiter } from '@/types'

const ONGLETS = [['A_TRAITER', 'À examiner'], ['MISSIONS', 'Missions en cours'], ['CORROBORE', 'Constatés'], ['ECARTE', 'Écartés']] as const
const onglet = ref<(typeof ONGLETS)[number][0]>('A_TRAITER')
const recherche = ref('')
const manque = ref(true)

const { lignes: passages, loading, echec, charger } = useListe<PassageATraiter>(() => presencesService.list(onglet.value), 'Impossible de charger les passages.')
const missions = useListe<MissionAConstater>(() => presencesService.missions({ ...(recherche.value.trim() ? { search: recherche.value.trim() } : {}), ...(manque.value ? { manque: 1 as const } : {}) }), 'Impossible de charger les missions.')
const { lignes: listeMissions, loading: chargement, echec: echecMissions } = missions
watch(onglet, () => (onglet.value === 'MISSIONS' ? missions.charger() : charger()), { immediate: true })
watch(manque, () => missions.charger())

// ── Décision ──
const { enCours, erreurs, agir } = useActions()
const choix = ref<{ passage: PassageATraiter; confirme: boolean } | null>(null)
function decider(passage: PassageATraiter, confirme: boolean) {
  erreurs.value = {}
  choix.value = { passage, confirme }
}
async function envoyer(motif: string) {
  const { passage, confirme } = choix.value!
  if (await agir('decider', () => presencesService.decider(passage.id, confirme, motif), confirme ? 'Présence constatée.' : 'Passage écarté.')) {
    choix.value = null
    await charger()
  }
}
const carte = (p: { latitude: number; longitude: number }) => `${p.latitude.toFixed(5)}, ${p.longitude.toFixed(5)}`
</script>

<template>
  <AppLayout title="Présences" subtitle="Constater le passage sur le terrain ; cela n’autorise aucun paiement">
    <div class="max-w-5xl mx-auto">
      <OngletsFiltre v-model="onglet" :onglets="ONGLETS" label="Filtrer les présences" />

      <template v-if="onglet === 'MISSIONS'">
        <form class="flex flex-col sm:flex-row gap-3 mb-4 sm:items-center" role="search" @submit.prevent="missions.charger()">
          <input v-model="recherche" type="search" maxlength="100" placeholder="Objet ou destination" aria-label="Rechercher une mission" :class="CHAMP" class="sm:max-w-xs">
          <AppButton type="submit" size="sm" variant="outline">Rechercher</AppButton>
          <label class="min-h-10 flex items-center gap-2 text-sm font-body text-gray-700"><input v-model="manque" type="checkbox" class="w-4 h-4 rounded border-gray-300 text-marque-500"> Arrivée à constater seulement</label>
        </form>
        <EcranListe :echec="echecMissions" :loading="chargement" :vide="!listeMissions.length" :texte-vide="manque ? 'Aucune arrivée ne manque.' : 'Aucune mission en cours.'" @recharger="missions.charger()">
          <ul class="space-y-3">
            <li v-for="m in listeMissions" :key="m.id">
              <router-link :to="`/presences/missions/${m.id}`" class="block bg-white rounded-2xl border border-gray-100 p-4 hover:border-marque-200 transition-colors">
                <div class="flex flex-wrap items-start justify-between gap-2">
                  <p class="min-w-0 font-display font-bold text-gray-800 break-words">{{ m.objet }}</p>
                  <AppBadge :variant="m.sans_arrivee ? 'warning' : 'success'">{{ m.sans_arrivee ? `${m.sans_arrivee} arrivée(s) à constater` : 'Arrivées constatées' }}</AppBadge>
                </div>
                <p class="text-xs text-gray-500 font-body mt-1 break-words">{{ m.destination }} · {{ periodeFr(m.date_depart, m.date_retour) }} · {{ m.ordres }} personne(s)</p>
              </router-link>
            </li>
          </ul>
        </EcranListe>
      </template>

      <EcranListe v-else :echec="echec" :loading="loading" :vide="!passages.length" :texte-vide="onglet === 'A_TRAITER' ? 'Aucun passage à examiner. Les missions sans aucun signalement sont dans « Missions en cours ».' : 'Aucun passage ici.'" @recharger="charger">
        <ul class="space-y-3">
          <li v-for="p in passages" :key="p.id" class="bg-white rounded-2xl border border-gray-100 p-4">
            <p class="font-display font-bold text-gray-800 break-words">{{ p.agent }} <span class="font-body font-normal text-xs text-gray-500">{{ p.reference_om }}</span></p>
            <router-link :to="`/presences/missions/${p.mission_id}`" class="min-h-10 inline-flex items-center text-sm font-body text-marque-600 hover:underline break-words">{{ p.objet }}</router-link>
            <PassageLigne :passage="p" />
            <p v-if="p.position" class="text-xs text-gray-500 font-body mt-1">Position déclarée : {{ carte(p.position) }}<template v-if="p.position.precision != null"> (à {{ Math.round(p.position.precision) }} m près)</template></p>
            <p v-else-if="p.position_effacee" class="text-xs text-gray-500 font-body mt-1">Position effacée au terme de sa conservation.</p>
            <div v-if="onglet === 'A_TRAITER'" class="mt-3 flex flex-wrap gap-2">
              <AppButton type="button" size="sm" @click="decider(p, true)">Constater</AppButton>
              <AppButton type="button" size="sm" variant="outline" @click="decider(p, false)">Écarter</AppButton>
            </div>
          </li>
        </ul>
      </EcranListe>
    </div>

    <DialogueMotif :show="!!choix" :titre="choix?.confirme ? 'Constater cette présence' : 'Écarter ce passage'" :question="choix?.confirme ? 'Ce qui vous permet de l’affirmer' : 'Pourquoi ce passage n’est pas retenu'" :action="choix?.confirme ? 'Constater' : 'Écarter'" :danger="!choix?.confirme" :en-cours="enCours === 'decider'" :erreurs="erreurs" @close="choix = null" @envoyer="envoyer" />
  </AppLayout>
</template>
