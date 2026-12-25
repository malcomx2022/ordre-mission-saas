<script setup lang="ts">
/** Lien reçu par e-mail : ouvrir l'espace de l'organisation, ou accepter une invitation. */
import { computed, onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import PagePublique from '@/components/shared/PagePublique.vue'
import ChoixMotDePasse from '@/components/shared/ChoixMotDePasse.vue'
import AppAlert from '@/components/shared/AppAlert.vue'
import AppButton from '@/components/shared/AppButton.vue'
import { inscriptionService } from '@/services/inscription'
import { getErrorMessage, getValidationErrors } from '@/composables/useApi'
import { CHAMP, ETIQUETTE } from '@/utils/mission'

const props = defineProps<{ mode: 'inscription' | 'invitation' }>()
// Le jeton voyage dans le fragment : il n'est jamais transmis aux serveurs web ni à leurs journaux.
const jeton = useRoute().hash.slice(1)

const dossier = ref<{ organisation: string; email: string; profil?: string } | null>(null)
const nom = ref('')
const motDePasse = ref('')
const confirmation = ref('')
const choix = ref<InstanceType<typeof ChoixMotDePasse> | null>(null)
const erreurs = ref<Record<string, string[]>>({})
const echec = ref('')
const enCours = ref(false)
const fini = ref(false)
const code = ref('')

const titre = computed(() => (props.mode === 'inscription' ? 'Ouvrir votre espace' : 'Rejoindre votre organisation'))

onMounted(async () => {
  if (!jeton) { echec.value = 'Lien incomplet : ouvrez-le depuis l’e-mail que vous avez reçu.'; return }
  try {
    if (props.mode === 'inscription') {
      const d = await inscriptionService.lire(jeton)
      dossier.value = d
      nom.value = d.nom
    } else {
      dossier.value = await inscriptionService.lireInvitation(jeton)
    }
  } catch (e) {
    echec.value = getErrorMessage(e, 'Ce lien n’est plus valable.')
  }
})

async function valider() {
  if (!choix.value?.valide) return
  enCours.value = true
  erreurs.value = {}
  const acces = { jeton, password: motDePasse.value, password_confirmation: confirmation.value }
  try {
    if (props.mode === 'inscription') code.value = (await inscriptionService.confirmer(acces)).code
    else await inscriptionService.accepter({ ...acces, nom: nom.value.trim() })
    fini.value = true
  } catch (e) {
    erreurs.value = getValidationErrors(e)
    if (!erreurs.value.password && !erreurs.value.nom) echec.value = getErrorMessage(e)
  } finally {
    enCours.value = false
  }
}
</script>

<template>
  <PagePublique :titre="titre">
    <AppAlert v-if="echec" type="error" class="mb-4" role="alert">{{ echec }}</AppAlert>
    <div v-if="fini && dossier" class="space-y-4">
      <AppAlert type="success" role="status">
        <p>C’est prêt. Connectez-vous avec {{ dossier.email }}.</p>
        <p v-if="code" class="mt-1">Code de votre organisation : <strong class="font-mono">{{ code }}</strong></p>
      </AppAlert>
      <router-link to="/login" class="min-h-10 flex items-center justify-center px-5 py-2.5 rounded-xl bg-marque-500 text-white font-display font-bold text-sm hover:bg-marque-600">Se connecter</router-link>
    </div>
    <form v-else-if="dossier" class="space-y-4" @submit.prevent="valider">
      <p class="text-sm font-body text-gray-600 break-words"><strong>{{ dossier.organisation }}</strong><template v-if="dossier.profil">, profil {{ dossier.profil }}</template><br>{{ dossier.email }}</p>
      <label v-if="mode === 'invitation'" class="block"><span :class="ETIQUETTE">Votre nom *</span><input v-model="nom" required maxlength="255" autocomplete="name" name="nom" :class="CHAMP"><span v-if="erreurs.nom" class="text-[11px] text-red-600">{{ erreurs.nom[0] }}</span></label>
      <ChoixMotDePasse ref="choix" v-model:mot-de-passe="motDePasse" v-model:confirmation="confirmation" :erreur="erreurs.password?.[0]" />
      <AppButton type="submit" :loading="enCours" :disabled="!choix?.valide" class="w-full">{{ mode === 'inscription' ? 'Ouvrir l’espace' : 'Créer mon compte' }}</AppButton>
    </form>
    <p v-else-if="!echec" class="text-sm font-body text-gray-500">Chargement…</p>
    <router-link v-else to="/login" class="min-h-10 inline-flex items-center text-sm font-display font-medium text-marque-600 hover:underline">Aller à la connexion</router-link>
  </PagePublique>
</template>
