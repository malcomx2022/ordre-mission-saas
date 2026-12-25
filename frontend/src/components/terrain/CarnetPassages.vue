<script setup lang="ts">
/**
 * Présence sur place, depuis le carnet. La position est un indice parmi d'autres : un code, un
 * lien remis à l'hôte, une attestation papier ou un signalement après coup conviennent aussi.
 */
import { computed, ref } from 'vue'
import { useRoute } from 'vue-router'
import AppCard from '@/components/shared/AppCard.vue'
import AppAlert from '@/components/shared/AppAlert.vue'
import AppButton from '@/components/shared/AppButton.vue'
import AppModal from '@/components/shared/AppModal.vue'
import LienAPartager from './LienAPartager.vue'
import PassageLigne from './PassageLigne.vue'
import { passagesService } from '@/services/terrain'
import { useActions } from '@/composables/useActions'
import { enLigne } from '@/composables/useConnexion'
import { deposer, sansReponse } from '@/composables/useSaisies'
import { LANGUES, type Langue } from '@/utils/langue'
import { CHAMP, ETIQUETTE, aujourdhui } from '@/utils/mission'
import { FICHIERS, SENS, TAILLE_MAX, passageOuvert } from '@/utils/terrain'
import type { Carnet, Passage, PassageSaisie, SensPassage, VisaAccueil } from '@/types'

const props = defineProps<{ carnet: Carnet }>()
const emit = defineEmits<{ change: [] }>()
const { enCours, erreurs, agir, toast } = useActions()

// QR code scanné sur place : il ouvre le carnet, code compris.
const codeScanne = String(useRoute().query?.code ?? '').slice(0, 40)
const signalable = computed(() => props.carnet.presence.ouverte)
/** Joindre, contester, demander une attestation : le serveur est nécessaire. */
const ouverte = computed(() => signalable.value && enLigne.value)
const partie = computed(() => props.carnet.date_depart <= aujourdhui())

// ── Signaler ──
const signale = (s: SensPassage) => props.carnet.passages.some((p) => p.sens === s && p.resultat !== 'ECARTE')
/** Un seul lieu, passage constaté : il n'y a plus rien à signaler. */
const termine = (s: SensPassage) => props.carnet.etapes.length < 2 && props.carnet.passages.some((p) => p.sens === s && p.resultat === 'CORROBORE')
const dejaArrive = props.carnet.presence.depart && props.carnet.passages.some((p) => p.sens === 'ARRIVEE')
const sens = ref<SensPassage | null>(codeScanne ? (dejaArrive ? 'DEPART' : 'ARRIVEE') : null)
const etape = ref<number | null>(null)
const date = ref(aujourdhui())
const code = ref(codeScanne)
const note = ref('')
const joindrePosition = ref(false)
const positionPossible = computed(() => enLigne.value && props.carnet.presence.position && date.value === aujourdhui() && !code.value.trim() && 'geolocation' in navigator)

/** Étape où l'on se trouve à cette date, sinon la première. */
const etapeDu = (jour: string) => (props.carnet.etapes.find((e) => e.date_arrivee <= jour && e.date_depart >= jour) ?? props.carnet.etapes[0])?.id ?? null
etape.value = etapeDu(date.value)
function ouvrir(s: SensPassage) {
  sens.value = s
  date.value = aujourdhui() > props.carnet.date_retour ? (s === 'ARRIVEE' ? props.carnet.date_depart : props.carnet.date_retour) : aujourdhui()
  etape.value = etapeDu(date.value)
  erreurs.value = {}
}

/** Une seule mesure, à cet instant ; refusée ou trop longue, le signalement part sans elle. */
const mesurer = () => new Promise<GeolocationPosition | null>((ok) => {
  navigator.geolocation.getCurrentPosition(ok, () => ok(null), { enableHighAccuracy: true, timeout: 15000, maximumAge: 0 })
})
async function signaler() {
  await agir('signaler', async () => {
    const p: PassageSaisie = { sens: sens.value!, etape_id: etape.value, date: date.value }
    if (code.value.trim()) p.code = code.value.trim()
    if (note.value.trim()) p.note = note.value.trim()
    if (joindrePosition.value && positionPossible.value) {
      const mesure = await mesurer()
      if (mesure) Object.assign(p, { latitude: mesure.coords.latitude, longitude: mesure.coords.longitude, precision: mesure.coords.accuracy })
      else toast.warning('Position indisponible : votre passage est signalé sans elle.')
    }
    const cle = crypto.randomUUID()
    const refermer = () => { sens.value = null; code.value = ''; note.value = '' }
    const garder = async () => {
      // Jamais de coordonnées sur l'appareil : la position ne se joint qu'en ligne.
      const { sens: s, etape_id, date: d, code: c, note: n } = p
      await deposer({ type: 'passage', mission: props.carnet.id, titre: props.carnet.objet, donnees: { sens: s, etape_id, date: d, ...(c ? { code: c } : {}), ...(n ? { note: n } : {}) } }, { cle })
      toast.success('Passage gardé sur cet appareil. Il partira au retour du réseau.')
      refermer()
    }
    if (!enLigne.value) return garder()
    let passage: Passage
    try {
      passage = await passagesService.signaler(props.carnet.id, { ...p, cle_saisie: cle })
    } catch (e) {
      // Pas de réponse : reçu ou non, la même clé empêchera un doublon.
      if (sansReponse(e)) return garder()
      throw e
    }
    if (passage.resultat === 'CORROBORE') toast.success('Passage constaté.')
    else toast.warning(`Passage enregistré. ${passage.explication}`)
    refermer()
    emit('change')
  })
}

// ── Justifier, contester ──
async function joindre(e: Event, p: Passage) {
  const champ = e.target as HTMLInputElement
  const fichier = champ.files?.[0]
  champ.value = ''
  if (!fichier) return
  if (fichier.size > TAILLE_MAX) { toast.warning('Le fichier dépasse 5 Mo.'); return }
  if (await agir(`piece-${p.id}`, () => passagesService.joindre(props.carnet.id, p.id, fichier), 'Justificatif envoyé : un responsable l’examinera.')) emit('change')
}
const conteste = ref<Passage | null>(null)
const motif = ref('')
async function contester() {
  if (await agir('contester', () => passagesService.contester(props.carnet.id, conteste.value!.id, motif.value.trim()), 'Contestation transmise.')) {
    conteste.value = null
    motif.value = ''
    emit('change')
  }
}

// ── Attestation de l'hôte ──
const visa = ref<VisaAccueil | null>(null)
const demanderLien = () => agir('lien', async () => { visa.value = await passagesService.lienAccueil(props.carnet.id, etape.value) })
const langueFeuille = ref<Langue>('fr')
const imprimer = () => agir('vierge', () => passagesService.attestationVierge(props.carnet.id, langueFeuille.value))
</script>

<template>
  <AppCard v-if="carnet.presence.active || carnet.passages.length">
    <h2 class="font-display font-bold text-gray-800">Présence sur place</h2>
    <p class="text-xs text-gray-500 font-body mt-1 mb-3">Une seule fois à l’arrivée{{ carnet.presence.depart ? ' et au départ' : '' }}, jamais de suivi. Sans réseau, elle est gardée ici et présentée comme déclarée hors connexion.</p>

    <ul v-if="carnet.passages.length" class="divide-y divide-gray-100 mb-3">
      <li v-for="p in carnet.passages" :key="p.id" class="py-3">
        <PassageLigne :passage="p" />
        <div v-if="ouverte" class="flex flex-wrap gap-2 mt-1">
          <label v-if="passageOuvert(p, carnet.passages)" class="min-h-10 inline-flex items-center px-3 rounded-lg text-sm font-display font-semibold text-marque-600 hover:bg-marque-50 cursor-pointer">
            {{ enCours === `piece-${p.id}` ? 'Envoi…' : p.piece ? 'Remplacer le justificatif' : 'Joindre un justificatif' }}
            <input type="file" class="sr-only" :accept="FICHIERS" :disabled="!!enCours" @change="joindre($event, p)">
          </label>
          <button v-if="p.resultat === 'ECARTE' || (p.decide_par && !p.contestation)" type="button" class="min-h-10 px-3 rounded-lg text-sm font-display font-semibold text-gray-600 hover:bg-gray-100" @click="conteste = p">Contester</button>
        </div>
      </li>
    </ul>
    <AppAlert v-if="erreurs.fichier" type="error" role="alert" class="mb-3">{{ erreurs.fichier[0] }}</AppAlert>

    <template v-if="signalable && carnet.presence.active">
      <p v-if="!partie" class="text-sm font-body text-gray-500">Vous signalerez votre arrivée une fois la mission commencée.</p>
      <div v-else-if="!sens" class="flex flex-wrap gap-2">
        <AppButton v-if="!termine('ARRIVEE')" type="button" :variant="signale('ARRIVEE') ? 'outline' : 'primary'" data-test="signaler-arrivee" @click="ouvrir('ARRIVEE')">{{ signale('ARRIVEE') ? 'Signaler une autre arrivée' : 'Signaler mon arrivée' }}</AppButton>
        <AppButton v-if="carnet.presence.depart && !termine('DEPART')" type="button" variant="outline" data-test="signaler-depart" @click="ouvrir('DEPART')">{{ signale('DEPART') ? 'Signaler un autre départ' : 'Signaler mon départ' }}</AppButton>
      </div>
      <form v-else class="space-y-4 rounded-xl bg-gray-50 p-4" @submit.prevent="signaler">
        <h3 class="font-display font-semibold text-gray-800 text-sm">{{ SENS[sens] }}</h3>
        <AppAlert v-if="Object.keys(erreurs).length" type="error" role="alert"><p v-for="m in Object.values(erreurs).flat()" :key="m">{{ m }}</p></AppAlert>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
          <label class="block"><span :class="ETIQUETTE">Date *</span><input v-model="date" type="date" required :max="aujourdhui()" :class="CHAMP" name="date"></label>
          <label v-if="carnet.etapes.length > 1" class="block"><span :class="ETIQUETTE">Étape *</span>
            <select v-model="etape" :class="CHAMP" name="etape"><option v-for="e in carnet.etapes" :key="e.id" :value="e.id">{{ e.lieu }}</option></select>
          </label>
          <label class="block"><span :class="ETIQUETTE">Code affiché sur place, s’il y en a un</span><input v-model="code" maxlength="40" autocomplete="off" autocapitalize="characters" :class="CHAMP" name="code"></label>
          <label class="block"><span :class="ETIQUETTE">Note (facultatif)</span><input v-model="note" maxlength="1000" :class="CHAMP" name="note"></label>
        </div>
        <label v-if="positionPossible" class="min-h-10 flex items-start gap-3 text-sm font-body text-gray-700">
          <input v-model="joindrePosition" type="checkbox" name="position" class="mt-1 w-4 h-4 shrink-0 rounded border-gray-300 text-marque-500">
          <span>Joindre ma position. Elle est relevée une seule fois, maintenant, montrée aux seules personnes qui constatent les présences, puis effacée après {{ carnet.presence.conservation }} jours. Vous pouvez vous en passer.</span>
        </label>
        <div class="flex flex-wrap justify-end gap-3">
          <AppButton type="button" variant="ghost" :disabled="!!enCours" @click="sens = null">Annuler</AppButton>
          <AppButton type="submit" :loading="enCours === 'signaler'" data-test="envoyer-passage">{{ enLigne ? 'Signaler' : 'Garder sur l’appareil' }}</AppButton>
        </div>
      </form>

      <div v-if="enLigne" class="mt-5 pt-4 border-t border-gray-100">
        <h3 class="font-display font-semibold text-gray-800 text-sm">Attestation de votre hôte</h3>
        <p class="text-xs text-gray-500 font-body mt-1">Un lien à lui envoyer, ou une feuille à faire signer et tamponner si le lieu n’a pas de réseau.</p>
        <label v-if="carnet.etapes.length > 1" class="block mt-3 sm:max-w-xs"><span :class="ETIQUETTE">Étape</span>
          <select v-model="etape" :class="CHAMP"><option v-for="e in carnet.etapes" :key="e.id" :value="e.id">{{ e.lieu }}</option></select>
        </label>
        <LienAPartager v-if="visa?.lien" :lien="visa.lien" :expire="visa.expire_le" class="mt-3" />
        <div class="flex flex-wrap gap-2 mt-3">
          <AppButton type="button" size="sm" variant="outline" :loading="enCours === 'lien'" data-test="demander-lien" @click="demanderLien">Créer un lien</AppButton>
          <AppButton type="button" size="sm" variant="outline" :loading="enCours === 'vierge'" @click="imprimer">Feuille à faire signer</AppButton>
          <select v-model="langueFeuille" name="langue" aria-label="Langue de la feuille" class="min-h-10 px-3 rounded-lg border border-gray-200 bg-white text-sm font-body text-gray-800"><option v-for="(nom, code) in LANGUES" :key="code" :value="code">{{ nom }}</option></select>
        </div>
      </div>
    </template>
    <p v-else-if="!enLigne" class="text-sm font-body text-gray-500">Hors connexion : faites signer la feuille d’attestation si vous l’avez.</p>

    <AppModal :show="!!conteste" title="Contester ce constat" size="sm" @close="conteste = null">
      <form id="form-contester" @submit.prevent="contester">
        <label class="block"><span :class="ETIQUETTE">Ce qui s’est réellement passé *</span><textarea v-model="motif" required minlength="5" maxlength="1000" rows="4" :class="CHAMP" name="motif"></textarea></label>
        <p v-if="erreurs.motif" class="text-[11px] text-red-600">{{ erreurs.motif[0] }}</p>
      </form>
      <template #footer>
        <AppButton variant="ghost" @click="conteste = null">Annuler</AppButton>
        <AppButton type="submit" form="form-contester" :loading="enCours === 'contester'">Contester</AppButton>
      </template>
    </AppModal>
  </AppCard>
</template>
