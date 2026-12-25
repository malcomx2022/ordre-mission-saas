<script setup lang="ts">
import { computed, onUnmounted, ref, watch } from 'vue'
import { useApi, getErrorMessage, getValidationErrors } from '@/composables/useApi'
import { useToast } from '@/composables/useToast'
import { chargerApplication, organisation } from '@/composables/useApplication'
import { appliquerTheme, COULEUR_DEFAUT } from '@/utils/theme'

/** Identité de l'organisation : interface, en-tête et couleur de ses documents PDF. */
const api = useApi()
const { success, error: toastError } = useToast()

const form = ref({ nom: '', sigle: '', mention: '', adresse: '', telephone: '', email: '', couleur: COULEUR_DEFAUT })
const erreurs = ref<Record<string, string[]>>({})
const enCours = ref(false)

// Lue au démarrage de la session par chargerApplication() ; relue après enregistrement.
watch(organisation, (o) => {
  if (!o) return
  form.value = {
    nom: o.nom, sigle: o.sigle ?? '', mention: o.mention ?? '', adresse: o.adresse ?? '',
    telephone: o.telephone ?? '', email: o.email ?? '', couleur: o.couleur ?? COULEUR_DEFAUT,
  }
}, { immediate: true })

// Aperçu immédiat de la couleur ; quitter sans enregistrer rend celle en vigueur.
watch(() => form.value.couleur, (c) => appliquerTheme(c))
onUnmounted(() => appliquerTheme(organisation.value?.couleur))

const CHAMPS = [
  { cle: 'nom', libelle: 'Nom', max: 150, requis: true, type: 'text' },
  { cle: 'sigle', libelle: 'Sigle', max: 30, requis: false, type: 'text' },
  { cle: 'mention', libelle: 'Mention sous le nom (tutelle, devise…)', max: 150, requis: false, type: 'text' },
  { cle: 'adresse', libelle: 'Adresse', max: 250, requis: false, type: 'text' },
  { cle: 'telephone', libelle: 'Téléphone', max: 60, requis: false, type: 'text' },
  { cle: 'email', libelle: 'E-mail', max: 150, requis: false, type: 'email' },
] as const

const code = computed(() => organisation.value?.code ?? '')

async function enregistrer() {
  if (enCours.value) return
  enCours.value = true
  erreurs.value = {}
  try {
    await api.put('/api/admin/organisation', Object.fromEntries(Object.entries(form.value).map(([k, v]) => [k, v.trim() || null])))
    await chargerApplication()
    success('Identité de l’organisation enregistrée.')
  } catch (e) {
    erreurs.value = getValidationErrors(e)
    toastError(Object.values(erreurs.value)[0]?.[0] ?? getErrorMessage(e))
  } finally {
    enCours.value = false
  }
}
defineExpose({ enregistrer })
</script>

<template>
  <form class="bg-white rounded-2xl border border-gray-100 p-6" @submit.prevent="enregistrer">
    <h3 class="text-base font-display font-bold text-gray-800 mb-2">Identité de l’organisation</h3>
    <p class="text-[12px] text-gray-500 font-body mb-5">
      Affichée dans l’application et en tête de vos ordres de mission, états et reçus. Code des agents sur le portail des preuves :
      <strong class="font-mono text-gray-700">{{ code }}</strong>
    </p>
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
      <label v-for="c in CHAMPS" :key="c.cle" class="block text-xs font-body font-medium text-gray-600">{{ c.libelle }}
        <input v-model="form[c.cle]" :type="c.type" :name="c.cle" :maxlength="c.max" :required="c.requis" class="mt-1.5 w-full px-4 py-2.5 border border-gray-200 rounded-xl text-sm font-body outline-none focus:ring-2 focus:ring-marque-500/30 focus:border-marque-500">
        <span v-if="erreurs[c.cle]" class="text-red-600">{{ erreurs[c.cle]![0] }}</span>
      </label>
      <label class="block text-xs font-body font-medium text-gray-600">Couleur principale
        <span class="mt-1.5 flex items-center gap-3">
          <input v-model="form.couleur" type="color" name="couleur" class="h-11 w-16 rounded-xl border border-gray-200 bg-white p-1 cursor-pointer">
          <span class="font-mono text-sm text-gray-700 uppercase">{{ form.couleur }}</span>
        </span>
        <span class="block mt-1 text-[11px] font-normal text-gray-500">Une couleur trop claire est assombrie à l’écran pour rester lisible.</span>
      </label>
    </div>
  </form>
</template>
