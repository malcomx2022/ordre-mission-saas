<script setup lang="ts">
/**
 * État des reliquats : pièces jointes (bordereau A-1, A-2…), bénéficiaires
 * écartés faute de preuve acceptée, et dossier imprimable « état + preuves ».
 * Cf. docs/preuves-mission.md.
 */
import { ref } from 'vue'
import AppCard from '@/components/shared/AppCard.vue'
import AppButton from '@/components/shared/AppButton.vue'
import AppModal from '@/components/shared/AppModal.vue'
import PreuveApercu from '@/components/preuves/PreuveApercu.vue'
import { etatsService } from '@/services/etats'
import { preuvesService } from '@/services/preuves'
import { useToast } from '@/composables/useToast'
import { getErrorMessage } from '@/composables/useApi'
import { saveBlob } from '@/services/http'
import { assemblerDossier } from '@/utils/dossierPreuves'
import { symbole } from '@/composables/usePays'
import type { EtatPaiement, PieceJointe } from '@/types'

const props = defineProps<{ etat: EtatPaiement; missionId: number }>()

const toast = useToast()
const assemblage = ref(false)
const ouverte = ref<PieceJointe | null>(null)

async function dossier() {
  assemblage.value = true
  try {
    const pieces = props.etat.pieces ?? []
    const [etat, ...contenus] = await Promise.all([
      etatsService.pdf(props.missionId, 'RELIQUAT').then((b) => b.arrayBuffer()),
      ...pieces.map((p) => preuvesService.fichier(p.preuve_id).then((b) => b.arrayBuffer())),
    ])
    const octets = await assemblerDossier(etat, pieces.map((piece, i) => ({ piece, contenu: contenus[i] as ArrayBuffer })))
    const blob = new Blob([octets as BlobPart], { type: 'application/pdf' })
    const nom = `ETAT-RELIQUATS-mission-${props.missionId}-avec-preuves.pdf`
    const fenetre = window.open(URL.createObjectURL(blob), '_blank', 'noopener')
    if (!fenetre) saveBlob(blob, nom)
  } catch (e) {
    toast.error(getErrorMessage(e, 'Assemblage du dossier impossible.'))
  } finally {
    assemblage.value = false
  }
}
</script>

<template>
  <AppCard>
    <div class="flex flex-wrap items-center justify-between gap-3 mb-3">
      <div>
        <h3 class="font-display font-bold text-gray-800">Preuves de mission jointes</h3>
        <p class="text-xs text-gray-500 font-body mt-0.5">
          Seuls les bénéficiaires dont une preuve est acceptée figurent à l’état ; le bordereau est imprimé en annexe du PDF.
        </p>
      </div>
      <AppButton v-if="etat.pieces?.length" variant="outline" :loading="assemblage" @click="dossier">
        <svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect width="12" height="8" x="6" y="14"/></svg>
        Imprimer l’état + preuves
      </AppButton>
    </div>

    <div v-if="etat.pieces?.length" class="overflow-x-auto">
      <table class="w-full text-sm font-body">
        <thead>
          <tr class="text-left text-[11px] text-gray-400 uppercase border-b border-gray-100">
            <th class="py-2">Annexe</th><th>OM</th><th>Bénéficiaire</th><th>Référence</th><th>Date</th><th class="text-right">Pièce</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="p in etat.pieces" :key="p.annexe" class="border-b border-gray-50">
            <td class="py-2 font-display font-semibold text-marque-600">{{ p.annexe }}</td>
            <td>{{ p.numero }}</td>
            <td>{{ p.beneficiaire }}</td>
            <td class="text-xs">{{ p.reference }}</td>
            <td class="text-xs">{{ p.date }}</td>
            <td class="text-right"><button class="text-xs font-display font-semibold text-marque-600 hover:underline" @click="ouverte = p">Voir</button></td>
          </tr>
        </tbody>
      </table>
    </div>
    <p v-else class="text-sm text-gray-500 font-body">Aucune pièce jointe (bénéficiaires sans reliquat à justifier).</p>

    <div v-if="etat.exclus?.length" class="mt-4 bg-gold-50 border border-gold-200 rounded-xl p-4">
      <p class="text-sm font-display font-semibold text-gold-700">
        {{ etat.exclus.length }} bénéficiaire(s) écarté(s) faute de preuve acceptée
      </p>
      <ul class="mt-2 space-y-1 text-sm font-body text-gold-700">
        <li v-for="x in etat.exclus" :key="x.numero">{{ x.numero }} — {{ x.beneficiaire }} : {{ x.reliquat }} {{ symbole }}</li>
      </ul>
      <p class="text-xs text-gold-700 mt-2">
        Tant que l’état est en brouillon, une preuve acceptée l’y ajoute d’elle-même. Après signature, le reliquat reste dû hors de cet état.
      </p>
    </div>

    <AppModal :show="!!ouverte" :title="ouverte ? `Annexe ${ouverte.annexe} — ${ouverte.beneficiaire}` : ''" size="lg" @close="ouverte = null">
      <PreuveApercu v-if="ouverte" :preuve-id="ouverte.preuve_id" :mime="ouverte.mime" :nom="ouverte.nom" />
    </AppModal>
  </AppCard>
</template>
