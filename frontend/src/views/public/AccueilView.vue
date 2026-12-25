<script setup lang="ts">
/** La personne qui reçoit la mission atteste le passage, sans compte. Ni montant, ni coordonnée. */
import { computed, onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import PagePublique from '@/components/shared/PagePublique.vue'
import ChoixLangue from '@/components/shared/ChoixLangue.vue'
import AppAlert from '@/components/shared/AppAlert.vue'
import AppButton from '@/components/shared/AppButton.vue'
import { accueilService } from '@/services/terrain'
import { saveBlob } from '@/services/http'
import { getErrorMessage } from '@/composables/useApi'
import { useActions } from '@/composables/useActions'
import { CHAMP, ETIQUETTE, aujourdhui, dateFr } from '@/utils/mission'
import { instantFr } from '@/utils/terrain'
import { t } from '@/utils/langue'
import type { Accueil } from '@/types'

const route = useRoute()
const organisation = String(route.params.organisation)
const jeton = route.hash.slice(1)
const a = ref<Accueil | null>(null)
const echec = ref('')
const { enCours, erreurs, agir } = useActions()
const form = ref({ nom: '', fonction: '', ordres: [] as number[], arrivee: '', depart: '', observation: '', certification: false })

/** La date prévue, ramenée à aujourd'hui : on n'atteste pas l'avenir. */
const plausible = (iso: string) => (iso > aujourdhui() ? aujourdhui() : iso)
function reprendre(x: Accueil) {
  a.value = x
  form.value = {
    nom: x.contact ?? '', fonction: x.contact_fonction ?? '', ordres: x.personnes.length === 1 ? [x.personnes[0]!.id] : [],
    arrivee: plausible(x.date_arrivee), depart: x.date_depart <= aujourdhui() ? x.date_depart : '', observation: '', certification: false,
  }
}
onMounted(async () => {
  if (!jeton) { echec.value = 'Ce lien est incomplet : ouvrez-le tel qu’il vous a été remis.'; return }
  try { reprendre(await accueilService.lire(organisation, jeton)) } catch (e) { echec.value = getErrorMessage(e, 'Ce lien n’a pas pu être ouvert. Réessayez.') }
})

const signature = computed(() => a.value?.signature ?? null)
const signer = () => agir('signer', async () => {
  const f = form.value
  const suite = { depart: f.depart || null, observation: f.observation.trim() || null, certification: f.certification }
  // Déjà signée : seul le départ, encore inconnu à l'arrivée, peut s'ajouter.
  reprendre(await accueilService.signer(organisation, jeton, signature.value ? suite : { nom: f.nom.trim(), fonction: f.fonction.trim(), ordres: f.ordres, arrivee: f.arrivee, ...suite }))
}, t('Merci : l’attestation est signée.'))
const telecharger = () => agir('pdf', async () => saveBlob(await accueilService.attestation(organisation, jeton), 'attestation-de-passage.pdf'))
</script>

<template>
  <PagePublique :titre="t('Attester un passage')">
    <ChoixLangue />
    <AppAlert v-if="echec" type="error" role="alert">{{ t(echec) }}</AppAlert>
    <p v-else-if="!a" class="text-sm font-body text-gray-500">{{ t('Chargement…') }}</p>
    <div v-else class="space-y-5">
      <dl class="grid grid-cols-1 gap-3 text-sm font-body [&_dt]:text-[11px] [&_dt]:text-gray-500 [&_dd]:text-gray-800 [&_dd]:break-words">
        <div><dt>{{ t('Mission') }}</dt><dd class="font-semibold">{{ a.objet }}</dd></div>
        <div><dt>{{ t('Lieu') }}</dt><dd>{{ a.lieu }}</dd></div>
        <div><dt>{{ t('Passage prévu') }}</dt><dd>{{ t('du {du} au {au}', { du: dateFr(a.date_arrivee), au: dateFr(a.date_depart) }) }}</dd></div>
      </dl>

      <AppAlert v-if="signature" type="success" role="status">
        <p class="font-display font-bold">{{ t('Attestation signée') }}</p>
        <p>{{ t('{nom}, {fonction}, le {le}. Arrivée le {arrivee}', { nom: signature.nom, fonction: signature.fonction, le: instantFr(signature.le), arrivee: dateFr(signature.arrivee) }) }}<template v-if="signature.depart">, {{ t('départ le {depart}', { depart: dateFr(signature.depart) }) }}</template>.</p>
        <p class="mt-1">{{ a.personnes.filter((p) => signature!.ordres.includes(p.id)).map((p) => p.nom).join(', ') }}</p>
      </AppAlert>
      <AppButton v-if="signature" type="button" variant="outline" class="w-full" :loading="enCours === 'pdf'" @click="telecharger">{{ t('Télécharger l’attestation') }}</AppButton>

      <form v-if="!a.close && (!signature || !signature.depart)" class="space-y-4" @submit.prevent="signer">
        <AppAlert v-if="Object.keys(erreurs).length" type="error" role="alert"><p v-for="m in Object.values(erreurs).flat()" :key="m">{{ m }}</p></AppAlert>
        <template v-if="!signature">
          <fieldset>
            <legend :class="ETIQUETTE">{{ t('Personnes que vous avez reçues') }} *</legend>
            <label v-for="p in a.personnes" :key="p.id" class="min-h-10 flex items-center gap-3 text-sm font-body text-gray-800"><input v-model="form.ordres" type="checkbox" :value="p.id" name="ordres" class="w-4 h-4 shrink-0 rounded border-gray-300 text-marque-500"><span class="min-w-0 break-words">{{ p.nom }} <span class="text-xs text-gray-500">{{ p.reference }}</span></span></label>
          </fieldset>
          <label class="block"><span :class="ETIQUETTE">{{ t('Votre nom') }} *</span><input v-model="form.nom" required maxlength="150" autocomplete="name" :class="CHAMP" name="nom"></label>
          <label class="block"><span :class="ETIQUETTE">{{ t('Votre fonction') }} *</span><input v-model="form.fonction" required maxlength="150" autocomplete="organization-title" :class="CHAMP" name="fonction"></label>
          <label class="block"><span :class="ETIQUETTE">{{ t('Arrivée le') }} *</span><input v-model="form.arrivee" type="date" required :max="aujourdhui()" :class="CHAMP" name="arrivee"></label>
        </template>
        <p v-else class="text-sm font-body text-gray-600">{{ t('Le départ n’était pas encore connu : vous pouvez l’ajouter.') }}</p>
        <label class="block"><span :class="ETIQUETTE">{{ t('Départ le') }} {{ signature ? '*' : t('(si la mission est repartie)') }}</span><input v-model="form.depart" type="date" :required="!!signature" :max="aujourdhui()" :class="CHAMP" name="depart"></label>
        <label v-if="!signature" class="block"><span :class="ETIQUETTE">{{ t('Observation (facultatif)') }}</span><textarea v-model="form.observation" rows="3" maxlength="2000" :class="CHAMP" name="observation"></textarea></label>
        <label class="min-h-10 flex items-start gap-3 text-sm font-body text-gray-700"><input v-model="form.certification" type="checkbox" required name="certification" class="mt-1 w-4 h-4 shrink-0 rounded border-gray-300 text-marque-500"><span>{{ t('Je certifie l’exactitude de ces informations. Mon nom, ma fonction et l’heure de signature sont conservés au dossier de la mission.') }}</span></label>
        <AppButton type="submit" class="w-full" :loading="enCours === 'signer'">{{ t(signature ? 'Ajouter le départ' : 'Signer l’attestation') }}</AppButton>
      </form>
      <p v-if="!signature && !a.close" class="text-xs text-gray-500 font-body">{{ t('Lien valable jusqu’au {le}.', { le: instantFr(a.expire_le) }) }}</p>
      <AppAlert v-if="a.close" type="info">{{ t('Le dossier de cette mission est clos.') }}</AppAlert>
    </div>
  </PagePublique>
</template>
