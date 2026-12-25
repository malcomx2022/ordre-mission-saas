<script setup lang="ts">
/**
 * Bloc « Preuves de mission » de la fiche OM : pièces déposées, statut de
 * justification du reliquat, aperçu / impression, dépôt au guichet.
 * Cf. docs/preuves-mission.md.
 */
import { computed, onMounted, ref } from 'vue'
import AppCard from '@/components/shared/AppCard.vue'
import AppModal from '@/components/shared/AppModal.vue'
import PreuveApercu from '@/components/preuves/PreuveApercu.vue'
import { preuvesService } from '@/services/preuves'
import { useAuth } from '@/composables/useAuth'
import { useToast } from '@/composables/useToast'
import { getErrorMessage } from '@/composables/useApi'
import { STATUT_PREUVE_LABELS, type Preuve, type PreuvesOrdre } from '@/types'

const props = defineProps<{ ordreId: number }>()

const { can } = useAuth()
const toast = useToast()

const donnees = ref<PreuvesOrdre | null>(null)
const ouverte = ref<Preuve | null>(null)
const envoi = ref(false)
const peutGerer = computed(() => can('paiements.preuves'))

const BADGE = { SOUMISE: 'bg-gold-50 text-gold-600', ACCEPTEE: 'bg-green-50 text-green-700', REFUSEE: 'bg-red-50 text-red-600' } as const
const date = (iso: string | null) => (iso ? new Date(iso).toLocaleDateString('fr-FR') : '—')

async function charger() {
  try {
    donnees.value = await preuvesService.pourOrdre(props.ordreId)
  } catch {
    // Bloc annexe de la fiche : une erreur de chargement ne doit pas la bloquer
    // (l'intercepteur HTTP signale déjà les erreurs serveur).
    donnees.value = null
  }
}

async function deposer(e: Event) {
  const input = e.target as HTMLInputElement
  const fichiers = Array.from(input.files ?? [])
  input.value = ''
  if (!fichiers.length) return
  envoi.value = true
  try {
    await preuvesService.deposer(props.ordreId, fichiers)
    toast.success(fichiers.length > 1 ? 'Preuves déposées : à vérifier.' : 'Preuve déposée : à vérifier.')
    await charger()
  } catch (err) {
    toast.error(getErrorMessage(err))
  } finally {
    envoi.value = false
  }
}

onMounted(charger)
</script>

<template>
  <AppCard v-if="donnees && (donnees.reliquat_a_justifier || donnees.preuves.length)">
    <div class="flex flex-wrap items-center justify-between gap-3 mb-3">
      <div class="flex items-center gap-3">
        <h3 class="font-display font-bold text-gray-800">Preuves de mission</h3>
        <span v-if="donnees.justifie" class="px-3 py-1 rounded-full text-[11px] font-bold bg-green-50 text-green-700">Reliquat justifié</span>
        <span v-else class="px-3 py-1 rounded-full text-[11px] font-bold bg-gold-50 text-gold-600">Reliquat retenu : preuve attendue</span>
      </div>
      <label v-if="peutGerer && donnees.reliquat_a_justifier"
             class="px-4 py-2 rounded-xl border-2 border-marque-500 text-marque-600 font-display font-semibold text-xs hover:bg-marque-500 hover:text-white transition-all duration-200 cursor-pointer"
             :class="{ 'opacity-50 pointer-events-none': envoi }">
        {{ envoi ? 'Envoi…' : 'Déposer au guichet' }}
        <input type="file" class="sr-only" multiple accept="application/pdf,image/jpeg,image/png" @change="deposer">
      </label>
    </div>

    <p v-if="!donnees.preuves.length" class="text-sm text-gray-500 font-body">
      Aucune preuve déposée. L’agent peut déposer son attestation sur le portail <strong>/preuve</strong>
      avec la référence de cet OM et son matricule ; le reliquat n’est payé qu’une fois une preuve acceptée.
    </p>

    <div v-else class="overflow-x-auto">
      <table class="w-full text-sm font-body">
        <thead>
          <tr class="text-left text-[11px] text-gray-400 uppercase border-b border-gray-100">
            <th class="py-2">Fichier</th><th>Dépôt</th><th>Référence</th><th>Statut</th><th class="text-right">Actions</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="p in donnees.preuves" :key="p.id" class="border-b border-gray-50">
            <td class="py-2 truncate max-w-[14rem]">{{ p.nom }}</td>
            <td class="text-xs text-gray-500">{{ p.depot }} · {{ date(p.deposee_le) }}</td>
            <td class="text-xs">{{ p.reference ?? '—' }}</td>
            <td>
              <span class="px-3 py-1 rounded-full text-[11px] font-bold" :class="BADGE[p.statut]">{{ STATUT_PREUVE_LABELS[p.statut] }}</span>
              <p v-if="p.motif_refus" class="text-[11px] text-red-600 mt-1">{{ p.motif_refus }}</p>
            </td>
            <td class="text-right whitespace-nowrap">
              <button class="text-xs font-display font-semibold text-marque-600 hover:underline" @click="ouverte = p">Voir</button>
              <router-link v-if="peutGerer" :to="`/preuves/${p.id}`" class="ml-3 text-xs font-display font-semibold text-gray-600 hover:underline">Vérifier</router-link>
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <AppModal :show="!!ouverte" :title="ouverte ? `Preuve ${ouverte.depot}` : ''" size="lg" @close="ouverte = null">
      <PreuveApercu v-if="ouverte" :preuve-id="ouverte.id" :mime="ouverte.mime" :nom="ouverte.nom" />
    </AppModal>
  </AppCard>
</template>
