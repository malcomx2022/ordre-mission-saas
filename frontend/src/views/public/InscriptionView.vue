<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import PagePublique from '@/components/shared/PagePublique.vue'
import AppAlert from '@/components/shared/AppAlert.vue'
import AppButton from '@/components/shared/AppButton.vue'
import { inscriptionService, modelesPour, type ModeleOrganisation, type PaysOuvert } from '@/services/inscription'
import { getErrorMessage, getValidationErrors } from '@/composables/useApi'
import { CHAMP, ETIQUETTE } from '@/utils/mission'

const ouverte = ref<boolean | null>(null)
const modeles = ref<ModeleOrganisation[]>([])
const pays = ref<PaysOuvert[]>([])
const form = ref({ organisation: '', sigle: '', pays: '', modele: '', nom: '', email: '' })
const proposes = computed(() => modelesPour(modeles.value, form.value.pays))
watch(proposes, (l) => { if (!l.some((m) => m.code === form.value.modele)) form.value.modele = l[0]?.code ?? '' })
const erreurs = ref<Record<string, string[]>>({})
const echec = ref('')
const enCours = ref(false)
const envoyee = ref(false)

onMounted(async () => {
  try {
    const r = await inscriptionService.modeles()
    modeles.value = r.modeles
    ouverte.value = r.ouverte
    pays.value = r.pays
    form.value.pays = r.pays_defaut
  } catch (e) {
    echec.value = getErrorMessage(e, 'Le service ne répond pas. Réessayez dans un instant.')
  }
})

async function envoyer() {
  enCours.value = true
  erreurs.value = {}
  echec.value = ''
  try {
    await inscriptionService.demander({ ...form.value, sigle: form.value.sigle.trim() || null })
    envoyee.value = true
  } catch (e) {
    erreurs.value = getValidationErrors(e)
    if (!Object.keys(erreurs.value).length) echec.value = getErrorMessage(e)
  } finally {
    enCours.value = false
  }
}
</script>

<template>
  <PagePublique titre="Inscrire mon organisation" large>
    <AppAlert v-if="echec" type="error" class="mb-4" role="alert">{{ echec }}</AppAlert>
    <AppAlert v-if="envoyee" type="success" role="status">
      <p><strong>Consultez votre messagerie.</strong> Si l’adresse {{ form.email }} peut être utilisée, vous y trouverez un lien pour choisir votre mot de passe et ouvrir votre espace.</p>
    </AppAlert>
    <p v-else-if="ouverte === false" class="text-sm font-body text-gray-600">Les inscriptions en ligne ne sont pas ouvertes. Adressez-vous à l’exploitant du service pour créer votre espace.</p>
    <p v-else-if="ouverte === null && !echec" class="text-sm font-body text-gray-500">Chargement…</p>
    <form v-else-if="ouverte" class="space-y-4" @submit.prevent="envoyer">
      <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <label class="block"><span :class="ETIQUETTE">Nom de l’organisation *</span><input v-model="form.organisation" required maxlength="150" autocomplete="organization" name="organisation" :class="CHAMP"><span v-if="erreurs.organisation" class="text-[11px] text-red-600">{{ erreurs.organisation[0] }}</span></label>
        <label class="block"><span :class="ETIQUETTE">Sigle (repris dans les références)</span><input v-model="form.sigle" maxlength="30" name="sigle" :class="CHAMP"><span v-if="erreurs.sigle" class="text-[11px] text-red-600">{{ erreurs.sigle[0] }}</span></label>
        <label class="block"><span :class="ETIQUETTE">Votre nom *</span><input v-model="form.nom" required maxlength="255" autocomplete="name" name="nom" :class="CHAMP"><span v-if="erreurs.nom" class="text-[11px] text-red-600">{{ erreurs.nom[0] }}</span></label>
        <label class="block"><span :class="ETIQUETTE">Votre adresse e-mail *</span><input v-model="form.email" type="email" required maxlength="255" autocomplete="email" name="email" :class="CHAMP"><span v-if="erreurs.email" class="text-[11px] text-red-600">{{ erreurs.email[0] }}</span></label>
      </div>
      <label v-if="pays.length > 1" class="block"><span :class="ETIQUETTE">Pays *</span>
        <select v-model="form.pays" required name="pays" :class="CHAMP"><option v-for="p in pays" :key="p.code" :value="p.code">{{ p.nom }} ({{ p.devise }})</option></select>
        <span v-if="erreurs.pays" class="text-[11px] text-red-600">{{ erreurs.pays[0] }}</span><span v-else class="text-[11px] text-gray-500">Il fixe la devise, les numéros de téléphone et les opérateurs. Il ne pourra plus changer.</span>
      </label>
      <fieldset>
        <legend :class="ETIQUETTE">Point de départ (tout se modifie ensuite) *</legend>
        <div class="space-y-2">
          <label v-for="m in proposes" :key="m.code" class="flex items-start gap-3 border rounded-xl p-3 cursor-pointer" :class="form.modele === m.code ? 'border-marque-500 bg-marque-50' : 'border-gray-200'">
            <input v-model="form.modele" type="radio" name="modele" :value="m.code" required class="mt-1 text-marque-500">
            <span class="min-w-0"><span class="block text-sm font-display font-semibold text-gray-800">{{ m.libelle }}</span><span class="block text-xs font-body text-gray-500">{{ m.description }}</span></span>
          </label>
        </div>
        <span v-if="erreurs.modele" class="text-[11px] text-red-600">{{ erreurs.modele[0] }}</span>
      </fieldset>
      <AppButton type="submit" :loading="enCours" class="w-full">Recevoir le lien d’ouverture</AppButton>
    </form>
    <router-link to="/login" class="mt-4 min-h-10 inline-flex items-center text-sm font-display font-medium text-marque-600 hover:underline">J’ai déjà un compte</router-link>
  </PagePublique>
</template>
