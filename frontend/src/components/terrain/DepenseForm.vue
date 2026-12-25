<script setup lang="ts">
/** Saisie d'une dépense, par la personne en mission ou au guichet de la comptabilité. */
import { computed, ref } from 'vue'
import AppAlert from '@/components/shared/AppAlert.vue'
import AppButton from '@/components/shared/AppButton.vue'
import { useActions } from '@/composables/useActions'
import { CHAMP, ETIQUETTE, aujourdhui } from '@/utils/mission'
import { FICHIERS, TAILLE_MAX } from '@/utils/terrain'
import type { DepenseSaisie } from '@/types'

const props = defineProps<{ natures: Record<string, string>; envoyer: (d: DepenseSaisie) => Promise<void> }>()
const emit = defineEmits<{ enregistree: []; annuler: [] }>()
const { enCours, erreurs, agir, toast } = useActions()

const vide = () => ({ nature: '', libelle: '', date_depense: aujourdhui(), montant: null as number | null, sans_justificatif: '' })
const form = ref(vide())
const fichier = ref<File | null>(null)
const sansPiece = ref(false)
const complet = computed(() => !!fichier.value || (sansPiece.value && form.value.sans_justificatif.trim().length >= 5))

function choisir(e: Event) {
  const champ = e.target as HTMLInputElement
  const f = champ.files?.[0]
  champ.value = ''
  if (!f) return
  if (f.size > TAILLE_MAX) { toast.warning('Le fichier dépasse 5 Mo.'); return }
  fichier.value = f
}
async function enregistrer() {
  const f = form.value
  const ok = await agir('depense', () => props.envoyer({
    nature: f.nature, libelle: f.libelle.trim(), date_depense: f.date_depense, montant: Number(f.montant),
    fichier: sansPiece.value ? null : fichier.value, sans_justificatif: sansPiece.value ? f.sans_justificatif.trim() : null,
  }), 'Dépense enregistrée.')
  if (ok) emit('enregistree')
}
</script>

<template>
  <form class="space-y-4 rounded-xl bg-gray-50 p-4" data-test="form-depense" @submit.prevent="enregistrer">
    <AppAlert v-if="Object.keys(erreurs).length" type="error" role="alert"><p v-for="m in Object.values(erreurs).flat()" :key="m">{{ m }}</p></AppAlert>
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
      <label class="block"><span :class="ETIQUETTE">Nature *</span>
        <select v-model="form.nature" required :class="CHAMP" name="nature"><option value="" disabled>Choisir…</option><option v-for="(l, code) in natures" :key="code" :value="code">{{ l }}</option></select>
      </label>
      <label class="block"><span :class="ETIQUETTE">Montant (FCFA) *</span><input v-model.number="form.montant" type="number" inputmode="numeric" min="1" step="1" required :class="CHAMP" name="montant"></label>
      <label class="block"><span :class="ETIQUETTE">Objet de la dépense *</span><input v-model="form.libelle" required maxlength="200" :class="CHAMP" name="libelle"></label>
      <label class="block"><span :class="ETIQUETTE">Date *</span><input v-model="form.date_depense" type="date" required :max="aujourdhui()" :class="CHAMP" name="date_depense"></label>
    </div>
    <div v-if="!sansPiece" class="flex flex-wrap items-center gap-3">
      <label class="min-h-10 inline-flex items-center px-4 py-2 rounded-xl border-2 border-marque-500 text-sm font-display font-semibold text-marque-600 cursor-pointer">{{ fichier ? 'Changer la pièce' : 'Photo ou PDF de la pièce *' }}<input type="file" class="sr-only" :accept="FICHIERS" @change="choisir"></label>
      <span v-if="fichier" class="text-xs text-gray-600 font-body break-all">{{ fichier.name }}</span>
    </div>
    <label v-else class="block"><span :class="ETIQUETTE">Pourquoi la pièce manque *</span><input v-model="form.sans_justificatif" required minlength="5" maxlength="500" :class="CHAMP" name="sans_justificatif"></label>
    <label class="min-h-10 flex items-center gap-2 text-sm font-body text-gray-700"><input v-model="sansPiece" type="checkbox" class="w-4 h-4 rounded border-gray-300 text-marque-500" name="sans_piece"> Je n’ai pas de pièce justificative</label>
    <div class="flex flex-wrap justify-end gap-3">
      <AppButton type="button" variant="ghost" :disabled="!!enCours" @click="emit('annuler')">Annuler</AppButton>
      <AppButton type="submit" :loading="enCours === 'depense'" :disabled="!complet">Enregistrer la dépense</AppButton>
    </div>
  </form>
</template>
