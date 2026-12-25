<script setup lang="ts">
/** Présence sur le terrain : la collecte de la position reste coupée tant que l'organisation ne la demande pas. */
import type { ReglagesPresence } from '@/utils/reglagesPresence'

const r = defineModel<ReglagesPresence>({ required: true })
const BASCULES = [
  ['presenceActive', 'Constater les présences', 'Le dossier exige alors qu’une arrivée soit constatée, par code, attestation, position ou validation motivée'],
  ['presenceDepart', 'Constater aussi le départ', 'Un second passage est attendu à la fin de la mission'],
  ['presencePosition', 'Proposer de joindre la position', 'Une seule mesure, à l’arrivée ou au départ, si la personne l’accepte. Son absence ne bloque jamais rien'],
] as const
const NOMBRES = [
  ['presenceValiditeVisa', 'Validité d’un lien d’accueil (jours)', 1, 90],
  ['presenceRayon', 'Périmètre admis autour d’un site (mètres)', 50, 50000],
  ['presencePrecision', 'Imprécision admise de la mesure (mètres)', 10, 5000],
  ['presenceConservation', 'Conservation des positions (jours)', 1, 3650],
] as const
</script>

<template>
  <div class="bg-white rounded-2xl border border-gray-100 p-6">
    <h3 class="text-base font-display font-bold text-gray-800 mb-2">Présence sur le terrain</h3>
    <p class="text-[12px] text-gray-500 font-body mb-5">Avant d’activer la position, informez vos agents : usage, personnes autorisées à la voir, durée de conservation, droit de contester. Passé ce délai, les coordonnées sont effacées chaque nuit.</p>
    <div class="space-y-4">
      <div v-for="[cle, titre, aide] in BASCULES" :key="cle" class="flex items-center justify-between gap-3 p-4 bg-gray-50 rounded-xl">
        <div class="min-w-0"><p class="text-sm font-display font-semibold text-gray-800">{{ titre }}</p><p class="text-[11px] text-gray-500 font-body">{{ aide }}</p></div>
        <button type="button" role="switch" :aria-checked="r[cle]" :aria-label="titre" :data-test="cle" class="shrink-0 w-11 h-6 rounded-full relative transition-colors duration-300" :class="r[cle] ? 'bg-marque-500' : 'bg-gray-300'" @click="r = { ...r, [cle]: !r[cle] }">
          <span class="block w-5 h-5 bg-white rounded-full shadow transition-transform duration-300" :class="r[cle] ? 'translate-x-5' : 'translate-x-0.5'"></span>
        </button>
      </div>
      <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <label v-for="[cle, titre, min, max] in NOMBRES" :key="cle" class="block text-xs font-body font-medium text-gray-600">{{ titre }}
          <input :value="r[cle]" type="number" :min="min" :max="max" :name="cle" class="mt-1.5 w-full px-4 py-2.5 border border-gray-200 rounded-xl text-sm font-body outline-none focus:ring-2 focus:ring-marque-500/30 focus:border-marque-500" @input="r = { ...r, [cle]: Number(($event.target as HTMLInputElement).value) }">
        </label>
      </div>
    </div>
  </div>
</template>
