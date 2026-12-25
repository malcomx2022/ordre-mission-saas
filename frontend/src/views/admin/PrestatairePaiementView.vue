<script setup lang="ts">
import { onMounted, ref } from 'vue'
import AppLayout from '@/components/shared/AppLayout.vue'
import AppAlert from '@/components/shared/AppAlert.vue'
import AppBadge from '@/components/shared/AppBadge.vue'
import AppButton from '@/components/shared/AppButton.vue'
import AppCard from '@/components/shared/AppCard.vue'
import EcranListe from '@/components/terrain/EcranListe.vue'
import { prestatairesService } from '@/services/finance'
import { getErrorMessage } from '@/composables/useApi'
import { useActions } from '@/composables/useActions'
import { heureFr } from '@/utils/finance'
import { CHAMP, ETIQUETTE } from '@/utils/mission'
import type { ConnexionPaiement } from '@/types'

type Saisie = ConnexionPaiement & { cle_api: string; secret_webhook: string }
const { enCours, erreurs, agir, toast } = useActions()
const prestataires = ref<Saisie[]>([])
const testsAutorises = ref(false)
const loading = ref(true)
const echec = ref('')
const fautif = ref('')
const saisir = (c: ConnexionPaiement): Saisie => ({ ...c, cle_api: '', secret_webhook: '' })

async function charger() {
  echec.value = ''
  try {
    const r = await prestatairesService.connexions()
    prestataires.value = r.prestataires.map(saisir)
    testsAutorises.value = r.tests_autorises
  } catch (e) {
    echec.value = getErrorMessage(e, 'Impossible de charger les prestataires.')
  } finally {
    loading.value = false
  }
}
onMounted(charger)

async function envoyer(p: Saisie, n: number, action: () => Promise<ConnexionPaiement>, message: string) {
  fautif.value = p.prestataire
  await agir(p.prestataire, async () => { prestataires.value[n] = saisir(await action()) }, message)
}
const enregistrer = (p: Saisie, n: number) => envoyer(p, n, () => prestatairesService.enregistrer(p.prestataire, {
  environnement: p.environnement, operateurs: p.operateurs, actif: p.actif, double_controle: p.double_controle,
  cle_api: p.cle_api.trim() || undefined, secret_webhook: p.secret_webhook.trim() || undefined,
}), 'Prestataire enregistré.')

async function copier(texte: string) {
  await navigator.clipboard?.writeText(texte)
  toast.success('Adresse copiée.')
}
</script>

<template>
  <AppLayout title="Prestataire de paiement" subtitle="Payer un lot sans déposer de fichier">
    <div class="max-w-4xl mx-auto space-y-5">
      <AppCard>
        <div class="space-y-2 text-sm font-body text-gray-700">
          <p>L’argent part de <strong>votre compte chez le prestataire</strong> : la plateforme ne détient jamais de fonds. Sans prestataire, les fichiers MTN et Moov fonctionnent comme avant.</p>
          <p>Commencez par l’environnement d’essai, avec un petit lot, puis passez en réel.</p>
        </div>
      </AppCard>
      <EcranListe :echec="echec" :loading="loading" :vide="!prestataires.length" texte-vide="Aucun prestataire disponible." @recharger="charger">
        <form v-for="(p, n) in prestataires" :key="p.prestataire" class="bg-white rounded-2xl border border-gray-100 p-5 sm:p-6 space-y-4" :data-test="p.prestataire" @submit.prevent="enregistrer(p, n)">
          <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 class="font-display font-bold text-gray-800">{{ p.libelle }}</h2>
            <AppBadge v-if="p.prestataire !== 'SIMULATION'" :variant="p.verifiee_le ? 'success' : 'neutral'">{{ p.verifiee_le ? `Clé acceptée le ${heureFr(p.verifiee_le)}` : 'Clé non vérifiée' }}</AppBadge>
          </div>
          <AppAlert v-if="p.en_suspens" type="warning">{{ p.en_suspens }} paiement(s) sans réponse définitive : l’environnement et la clé ne changent pas de compte tant qu’ils ne sont pas réglés.</AppAlert>
          <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <label class="block"><span :class="ETIQUETTE">Environnement</span>
              <select v-model="p.environnement" :class="CHAMP" name="environnement"><option v-if="testsAutorises || p.environnement === 'TEST'" value="TEST">Essai — aucun argent versé</option><option v-if="p.prestataire !== 'SIMULATION'" value="REEL">Réel</option></select>
            </label>
            <fieldset><legend :class="ETIQUETTE">Opérateurs payés par ce prestataire</legend>
              <div class="flex flex-wrap gap-4"><label v-for="o in p.operateurs_possibles" :key="o" class="flex items-center gap-2 min-h-10 min-w-10 text-sm font-body text-gray-700"><input v-model="p.operateurs" type="checkbox" :value="o" class="w-4 h-4 rounded border-gray-300"> {{ o }}</label></div>
            </fieldset>
          </div>
          <template v-if="p.prestataire !== 'SIMULATION'">
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <label class="block"><span :class="ETIQUETTE">Clé secrète</span><input v-model="p.cle_api" type="password" autocomplete="off" maxlength="500" :class="CHAMP" name="cle_api" :placeholder="p.cle_api_definie ? 'Enregistrée — laisser vide pour la garder' : ''"></label>
              <label class="block"><span :class="ETIQUETTE">Secret des notifications</span><input v-model="p.secret_webhook" type="password" autocomplete="off" maxlength="500" :class="CHAMP" name="secret_webhook" :placeholder="p.secret_webhook_defini ? 'Enregistré — laisser vide pour le garder' : ''"></label>
            </div>
            <div class="rounded-xl bg-gray-50 p-4 text-sm font-body text-gray-700 space-y-2">
              <p>Dans le tableau de bord du prestataire :</p>
              <ol class="list-decimal pl-5 space-y-1">
                <li>autorisez l’adresse IP du serveur de cette plateforme (demandez-la à l’exploitant) ;</li>
                <li>déclarez cette adresse de notification :<span class="block font-mono text-xs break-all mt-1">{{ p.adresse_notifications }}</span></li>
              </ol>
              <button type="button" class="min-h-10 font-display font-semibold text-marque-600" @click="copier(p.adresse_notifications)">Copier l’adresse</button>
            </div>
          </template>
          <label class="flex items-start gap-3 min-h-10 text-sm font-body text-gray-700"><input v-model="p.double_controle" type="checkbox" name="double_controle" class="mt-0.5 w-4 h-4 shrink-0 rounded border-gray-300"><span>Deux personnes par lot<span class="block text-xs text-gray-500">Celle qui génère le lot ne peut pas le transmettre.</span></span></label>
          <label class="flex items-start gap-3 min-h-10 text-sm font-body text-gray-700"><input v-model="p.actif" type="checkbox" name="actif" class="mt-0.5 w-4 h-4 shrink-0 rounded border-gray-300"><span>Actif<span class="block text-xs text-gray-500">Désactivé, plus aucun lot ne part ; les paiements déjà transmis restent suivis.</span></span></label>
          <div v-if="fautif === p.prestataire && Object.keys(erreurs).length" class="text-sm text-red-700 font-body" role="alert"><p v-for="m in Object.values(erreurs).flat()" :key="m">{{ m }}</p></div>
          <div class="flex flex-wrap justify-end gap-3">
            <AppButton v-if="p.cle_api_definie" type="button" variant="outline" :disabled="!!enCours" @click="envoyer(p, n, () => prestatairesService.verifier(p.prestataire), 'Le prestataire a accepté la clé.')">Vérifier la clé</AppButton>
            <AppButton type="submit" :loading="enCours === p.prestataire">Enregistrer</AppButton>
          </div>
        </form>
      </EcranListe>
    </div>
  </AppLayout>
</template>
