<script setup lang="ts">
/** Ce que l'appareil garde en attendant le réseau : la personne voit tout, et peut tout retirer. */
import { ref } from 'vue'
import AppAlert from '@/components/shared/AppAlert.vue'
import AppBadge from '@/components/shared/AppBadge.vue'
import AppButton from '@/components/shared/AppButton.vue'
import AppCard from '@/components/shared/AppCard.vue'
import { enLigne } from '@/composables/useConnexion'
import { JOURS, abandonner, brouillons, garderLaMienne, reessayer, transmettre, useSaisies } from '@/composables/useSaisies'
import { useActions } from '@/composables/useActions'
import { dateFr } from '@/utils/mission'
import { SENS, instantFr } from '@/utils/terrain'
import type { Saisie } from '@/utils/coffre'

const props = defineProps<{ mission?: number }>()
const { saisies, envoi } = useSaisies(props.mission)
const { enCours, agir } = useActions()
const confirmation = ref('')

const objet = (s: Saisie) => (s.type === 'passage' ? `${SENS[s.donnees.sens]} le ${dateFr(s.donnees.date)}` : s.type === 'rapport' ? 'Rapport de mission' : `Demande : ${s.donnees.objet}`)
async function retirer(s: Saisie) {
  if (confirmation.value !== s.cle) { confirmation.value = s.cle; return }
  await agir(s.cle, () => abandonner(s.cle), 'Saisie retirée de l’appareil.')
}
</script>

<template>
  <AppCard v-if="saisies.length" data-test="saisies-en-attente">
    <div class="flex flex-wrap items-center justify-between gap-2">
      <h2 class="font-display font-bold text-gray-800">En attente d’envoi ({{ saisies.length }})</h2>
      <AppButton v-if="enLigne" size="sm" variant="outline" :loading="envoi" @click="transmettre">Envoyer maintenant</AppButton>
    </div>
    <p class="mt-1 text-xs font-body text-gray-500">Gardé sur cet appareil {{ JOURS }} jours au plus, puis envoyé dès que le réseau revient. Rien n’est encore enregistré à votre organisation.</p>
    <ul class="mt-2 divide-y divide-gray-100 text-sm font-body">
      <li v-for="s in saisies" :key="s.cle" class="py-3">
        <div class="flex flex-wrap items-center gap-2"><p class="font-display font-semibold text-gray-800 min-w-0 break-words">{{ objet(s) }}</p><AppBadge :variant="s.conflit ? 'warning' : s.refus ? 'danger' : 'info'">{{ s.conflit ? 'À départager' : s.refus ? 'Refusé' : 'À envoyer' }}</AppBadge></div>
        <p class="text-xs text-gray-500 break-words"><template v-if="s.type !== 'demande' && mission === undefined">{{ s.titre }} · </template>saisi le {{ instantFr(s.saisi_le) }}</p>
        <AppAlert v-if="s.refus" type="error" class="mt-2">{{ s.refus }}</AppAlert>
        <AppAlert v-if="s.conflit" type="warning" class="mt-2">Le rapport a été modifié entre-temps, par vous ailleurs ou par une autre personne en mission. Comparez avant de choisir : garder le vôtre remplace l’autre.</AppAlert>
        <details v-if="s.type === 'rapport' && (s.conflit || s.refus)" class="mt-1">
          <summary class="min-h-10 flex items-center cursor-pointer font-display font-semibold text-marque-600">Relire ma version</summary>
          <p v-for="t in [s.donnees.activites, s.donnees.resultats, s.donnees.difficultes, s.donnees.recommandations].filter(Boolean)" :key="t!" class="mb-2 text-gray-700 whitespace-pre-line break-words">{{ t }}</p>
        </details>
        <div class="mt-1 flex flex-wrap gap-2">
          <AppButton v-if="s.conflit && enLigne" size="sm" variant="outline" :loading="enCours === `garder-${s.cle}`" data-test="garder-la-mienne" @click="agir(`garder-${s.cle}`, () => garderLaMienne(s))">Garder ma version</AppButton>
          <AppButton v-if="s.refus && enLigne" size="sm" variant="outline" :loading="enCours === `encore-${s.cle}`" @click="agir(`encore-${s.cle}`, () => reessayer(s))">Réessayer</AppButton>
          <button type="button" class="min-h-10 px-3 rounded-lg text-sm font-display font-semibold text-red-600 hover:bg-red-50" :disabled="envoi" @click="retirer(s)">{{ confirmation === s.cle ? 'Confirmer : effacer cette saisie' : 'Retirer' }}</button>
        </div>
      </li>
    </ul>
  </AppCard>
  <AppAlert v-if="mission === undefined && brouillons.length" type="success" role="status">
    <p v-for="b in brouillons" :key="b.id">Brouillon créé : <router-link :to="`/demandes/${b.id}/modifier`" class="font-semibold underline">{{ b.objet }}</router-link>. Complétez-le, puis envoyez-le.</p>
  </AppAlert>
</template>
