<script setup lang="ts">
/** Saisie d'une dépense, par la personne en mission ou au guichet de la comptabilité. */
import { computed, ref } from 'vue'
import AppAlert from '@/components/shared/AppAlert.vue'
import AppButton from '@/components/shared/AppButton.vue'
import { useActions } from '@/composables/useActions'
import { CHAMP, ETIQUETTE, aujourdhui, montantFr } from '@/utils/mission'
import { FICHIERS, TAILLE_MAX } from '@/utils/terrain'
import { pays } from '@/composables/usePays'
import { convertir, tauxFr } from '@/utils/devise'
import type { BailleurMission, DepenseSaisie, DeviseUtilisable } from '@/types'

const props = defineProps<{ natures: Record<string, string>; devises?: DeviseUtilisable[]; bailleur?: BailleurMission | null; envoyer: (d: DepenseSaisie) => Promise<void> }>()
const emit = defineEmits<{ enregistree: []; annuler: [] }>()
const { enCours, erreurs, agir, toast } = useActions()

const vide = () => ({ nature: '', libelle: '', date_depense: aujourdhui(), montant: null as number | null, devise: '', sans_justificatif: '' })
const form = ref(vide())
const fichier = ref<File | null>(null)
const sansPiece = ref(false)
const etrangere = computed(() => props.devises?.find((d) => d.code === form.value.devise) ?? null)
const estimation = computed(() => (etrangere.value && form.value.montant ? convertir(form.value.montant, etrangere.value.taux) : null))
/** Prévenir avant la dépense, sans l'empêcher : hors des règles, elle revient à l'organisation. */
const horsRegles = computed(() => {
  const b = props.bailleur
  if (!b) return ''
  if (form.value.nature && b.natures.length && !b.natures.includes(form.value.nature)) return `${b.libelle} ne finance pas cette nature de dépense : elle restera à la charge de votre organisation.`
  return sansPiece.value && b.justificatif_obligatoire ? `${b.libelle} exige une pièce : sans elle, la dépense restera à la charge de votre organisation.` : ''
})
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
    nature: f.nature, libelle: f.libelle.trim(), date_depense: f.date_depense, ...(etrangere.value ? { montant: 0, devise: f.devise, montant_origine: String(f.montant) } : { montant: Number(f.montant) }),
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
      <div class="grid gap-2" :class="devises?.length ? 'grid-cols-2' : 'grid-cols-1'">
        <label class="block"><span :class="ETIQUETTE">Montant *</span><input v-model.number="form.montant" type="number" :inputmode="etrangere ? 'decimal' : 'numeric'" :min="etrangere ? 0.01 : 1" :step="etrangere ? 0.01 : 1" required :class="CHAMP" name="montant"></label>
        <label v-if="devises?.length" class="block"><span :class="ETIQUETTE">Devise *</span><select v-model="form.devise" :class="CHAMP" name="devise"><option value="">{{ pays?.symbole || 'Locale' }}</option><option v-for="x in devises" :key="x.code" :value="x.code">{{ x.code }}</option></select></label>
      </div>
      <label class="block"><span :class="ETIQUETTE">Objet de la dépense *</span><input v-model="form.libelle" required maxlength="200" :class="CHAMP" name="libelle"></label>
      <label class="block"><span :class="ETIQUETTE">Date *</span><input v-model="form.date_depense" type="date" required :max="aujourdhui()" :class="CHAMP" name="date_depense"></label>
    </div>
    <p v-if="etrangere" class="text-xs font-body text-gray-600" data-test="conversion"><template v-if="estimation != null">Environ {{ montantFr(estimation) }}. </template>1 {{ etrangere.code }} = {{ tauxFr(etrangere.taux) }} {{ pays?.symbole }}, {{ etrangere.source }}. Le cours retenu est celui de la date de la dépense.</p>
    <AppAlert v-if="horsRegles" type="warning" role="status">{{ horsRegles }}</AppAlert>
    <p v-if="bailleur?.consignes" class="text-xs font-body text-gray-600 whitespace-pre-line break-words">{{ bailleur.libelle }} : {{ bailleur.consignes }}</p>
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
