<script setup lang="ts">
/**
 * Vérification d'une preuve de mission : le fichier à gauche (visualiser,
 * imprimer), l'OM et les contrôles automatiques à droite, puis la décision.
 * Accepter justifie le reliquat de l'OM ; refuser renvoie le motif à l'agent.
 */
import { computed, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import AppLayout from '@/components/shared/AppLayout.vue'
import AppButton from '@/components/shared/AppButton.vue'
import AppModal from '@/components/shared/AppModal.vue'
import PreuveApercu from '@/components/preuves/PreuveApercu.vue'
import { preuvesService } from '@/services/preuves'
import { useToast } from '@/composables/useToast'
import { getErrorMessage } from '@/composables/useApi'
import { symbole } from '@/composables/usePays'
import { STATUT_PREUVE_LABELS, type Preuve } from '@/types'

const route = useRoute()
const router = useRouter()
const toast = useToast()

const preuve = ref<Preuve | null>(null)
const loading = ref(true)
const enCours = ref(false)
const reference = ref('')
const dateRealisation = ref('')
const lieu = ref('')
const modaleRefus = ref(false)
const modaleAcceptation = ref(false)
const motif = ref('')

const id = computed(() => Number(route.params.id))
const decidable = computed(() => preuve.value && !preuve.value.figee && !['REJETE', 'ANNULE'].includes(preuve.value.ordre_mission?.statut ?? ''))

const date = (iso: string | null) => (iso ? new Date(iso).toLocaleDateString('fr-FR') : '—')
const dateHeure = (iso: string | null) => (iso ? new Date(iso).toLocaleString('fr-FR', { dateStyle: 'short', timeStyle: 'short' }) : '—')
const fmt = (v: number) => v.toLocaleString('fr-FR')
const taille = (o: number) => (o >= 1024 * 1024 ? `${(o / 1024 / 1024).toFixed(1)} Mo` : `${Math.ceil(o / 1024)} Ko`)

async function load() {
  loading.value = true
  try {
    const p = await preuvesService.detail(id.value)
    preuve.value = p
    reference.value = p.reference ?? ''
    dateRealisation.value = p.date_realisation ?? ''
    lieu.value = p.lieu ?? ''
  } finally {
    loading.value = false
  }
}

/** Après une décision : la preuve suivante à vérifier, sinon la file. */
async function suivante() {
  const { page } = await preuvesService.file({ statut: 'SOUMISE' })
  const prochaine = page.items.find((p) => p.id !== id.value)
  router.push(prochaine ? `/preuves/${prochaine.id}` : '/preuves')
}

/** Une preuve déjà refusée ne s'accepte qu'après confirmation (revirement tracé à l'audit). */
function demanderAcceptation() {
  if (preuve.value?.statut === 'REFUSEE') modaleAcceptation.value = true
  else accepter()
}

async function accepter() {
  enCours.value = true
  try {
    await preuvesService.accepter(id.value, {
      reference: reference.value.trim() || undefined,
      date_realisation: dateRealisation.value || undefined,
      lieu: lieu.value.trim() || undefined,
    })
    modaleAcceptation.value = false
    toast.success('Preuve acceptée : le reliquat est justifié.')
    await suivante()
  } catch (e) {
    toast.error(getErrorMessage(e))
  } finally {
    enCours.value = false
  }
}

async function refuser() {
  enCours.value = true
  try {
    await preuvesService.refuser(id.value, motif.value.trim())
    modaleRefus.value = false
    motif.value = ''
    toast.success('Preuve refusée : le motif est affiché à l’agent.')
    await suivante()
  } catch (e) {
    toast.error(getErrorMessage(e))
  } finally {
    enCours.value = false
  }
}

async function supprimer() {
  if (!window.confirm('Supprimer définitivement ce fichier (dépôt erroné) ?')) return
  enCours.value = true
  try {
    await preuvesService.supprimer(id.value)
    toast.success('Preuve supprimée.')
    router.push('/preuves')
  } catch (e) {
    toast.error(getErrorMessage(e))
  } finally {
    enCours.value = false
  }
}

watch(id, load, { immediate: true })
</script>

<template>
  <AppLayout title="Vérifier une preuve" :subtitle="preuve ? `Dépôt ${preuve.depot}` : ''">
    <div class="mb-4">
      <router-link to="/preuves" class="text-sm font-display font-semibold text-marque-600 hover:text-marque-700">← File des preuves</router-link>
    </div>

    <p v-if="loading" class="text-gray-400 font-body">Chargement…</p>

    <div v-else-if="preuve" class="grid grid-cols-1 lg:grid-cols-5 gap-6">
      <div class="lg:col-span-3">
        <PreuveApercu :preuve-id="preuve.id" :mime="preuve.mime" :nom="preuve.nom" hauteur="640px" />
        <div v-if="preuve.autres?.length" class="mt-4 bg-white rounded-2xl border border-gray-100 p-4">
          <p class="text-xs font-display text-gray-500 uppercase tracking-wider mb-2">Autres pièces de cet OM</p>
          <div class="flex flex-wrap gap-2">
            <router-link
              v-for="a in preuve.autres" :key="a.id" :to="`/preuves/${a.id}`"
              class="px-3 py-1.5 rounded-lg border border-gray-200 text-xs text-gray-700 hover:border-marque-400"
            >{{ a.nom }} · {{ STATUT_PREUVE_LABELS[a.statut] }}</router-link>
          </div>
        </div>
      </div>

      <div class="lg:col-span-2 space-y-4">
        <section
          v-if="preuve.statut === 'REFUSEE'"
          class="bg-red-50 border border-red-200 rounded-2xl p-5 flex items-start gap-3"
          role="alert" data-test="preuve-refusee"
        >
          <svg class="w-5 h-5 text-red-500 shrink-0 mt-0.5" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" x2="12" y1="8" y2="12"/><line x1="12" x2="12.01" y1="16" y2="16"/></svg>
          <div class="min-w-0 text-sm">
            <p class="font-display font-bold text-red-700">Preuve refusée</p>
            <p v-if="preuve.verifiee_par_nom" class="text-red-700/80 text-xs mt-0.5">par {{ preuve.verifiee_par_nom }} le {{ dateHeure(preuve.verifiee_le) }}</p>
            <p v-if="preuve.motif_refus" class="text-red-800 mt-2">Motif : {{ preuve.motif_refus }}</p>
            <p class="text-xs text-red-700/80 mt-2">L’agent voit ce motif sur le portail. L’accepter malgré tout demande une confirmation.</p>
          </div>
        </section>

        <section class="bg-white rounded-2xl border border-gray-100 p-5">
          <div class="flex items-start justify-between gap-3">
            <div class="min-w-0">
              <p class="text-xs font-display text-gray-400 uppercase tracking-wider">Bénéficiaire</p>
              <p class="font-display font-bold text-gray-900">{{ preuve.ordre_mission?.beneficiaire }}</p>
              <p class="text-xs text-gray-500">{{ preuve.ordre_mission?.matricule }} · {{ preuve.ordre_mission?.role === 'CAV' ? 'Conducteur (CAV)' : 'Participant' }}</p>
            </div>
            <span class="px-3 py-1 rounded-full text-[11px] font-bold shrink-0"
                  :class="preuve.statut === 'ACCEPTEE' ? 'bg-green-50 text-green-700' : preuve.statut === 'REFUSEE' ? 'bg-red-50 text-red-600' : 'bg-gold-50 text-gold-600'">
              {{ STATUT_PREUVE_LABELS[preuve.statut] }}
            </span>
          </div>
          <dl class="grid grid-cols-2 gap-x-4 gap-y-3 mt-4 text-sm">
            <div>
              <dt class="text-xs text-gray-400">OM</dt>
              <dd><router-link :to="`/ordres/${preuve.ordre_mission_id}`" class="text-marque-600 hover:underline">{{ preuve.ordre_mission?.reference_om }}</router-link></dd>
            </div>
            <div>
              <dt class="text-xs text-gray-400">Reliquat</dt>
              <dd class="font-display font-semibold">{{ fmt(preuve.ordre_mission?.reliquat ?? 0) }} {{ symbole }}</dd>
            </div>
            <div class="col-span-2">
              <dt class="text-xs text-gray-400">Mission</dt>
              <dd>{{ preuve.mission?.objet }} — {{ preuve.mission?.destination }}, du {{ date(preuve.mission?.date_depart ?? null) }} au {{ date(preuve.mission?.date_retour ?? null) }}</dd>
            </div>
            <div>
              <dt class="text-xs text-gray-400">Déposée le</dt>
              <dd>{{ dateHeure(preuve.deposee_le) }}</dd>
            </div>
            <div>
              <dt class="text-xs text-gray-400">Source</dt>
              <dd>{{ preuve.source === 'AGENT' ? 'Portail agent' : 'Guichet' }} · {{ taille(preuve.taille) }}</dd>
            </div>
            <div class="col-span-2">
              <dt class="text-xs text-gray-400">Empreinte SHA-256</dt>
              <dd class="font-mono text-[11px] text-gray-500 break-all">{{ preuve.empreinte }}</dd>
            </div>
          </dl>
        </section>

        <section v-if="preuve.controles?.length" class="bg-white rounded-2xl border border-gray-100 p-5">
          <p class="text-xs font-display text-gray-500 uppercase tracking-wider mb-3">Contrôles automatiques</p>
          <ul class="space-y-2.5">
            <li v-for="c in preuve.controles" :key="c.cle" class="flex items-start gap-2.5 text-sm">
              <svg v-if="c.ok === true" class="w-4 h-4 text-marque-500 shrink-0 mt-0.5" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
              <svg v-else-if="c.ok === false" class="w-4 h-4 text-red-500 shrink-0 mt-0.5" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" x2="12" y1="9" y2="13"/><line x1="12" x2="12.01" y1="17" y2="17"/></svg>
              <svg v-else class="w-4 h-4 text-gray-300 shrink-0 mt-0.5" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="8" x2="16" y1="12" y2="12"/></svg>
              <div>
                <p class="text-gray-900">{{ c.libelle }}</p>
                <p class="text-xs text-gray-500">{{ c.detail }}</p>
              </div>
            </li>
          </ul>
        </section>

        <section class="bg-white rounded-2xl border border-gray-100 p-5">
          <p class="text-xs font-display text-gray-500 uppercase tracking-wider mb-3">Informations de la preuve</p>
          <div class="space-y-3">
            <div>
              <label for="v-ref" class="block text-xs font-display font-medium text-gray-600 mb-1">Référence</label>
              <input id="v-ref" v-model="reference" maxlength="60" :disabled="!decidable" class="w-full px-3 py-2 rounded-xl border border-gray-200 text-sm font-body focus:outline-none focus:ring-2 focus:ring-marque-500/30 focus:border-marque-500 disabled:bg-gray-50">
            </div>
            <div class="grid grid-cols-2 gap-3">
              <div>
                <label for="v-date" class="block text-xs font-display font-medium text-gray-600 mb-1">Date de réalisation</label>
                <input id="v-date" v-model="dateRealisation" type="date" :disabled="!decidable" class="w-full px-3 py-2 rounded-xl border border-gray-200 text-sm font-body focus:outline-none focus:ring-2 focus:ring-marque-500/30 focus:border-marque-500 disabled:bg-gray-50">
              </div>
              <div>
                <label for="v-lieu" class="block text-xs font-display font-medium text-gray-600 mb-1">Lieu</label>
                <input id="v-lieu" v-model="lieu" maxlength="250" :disabled="!decidable" class="w-full px-3 py-2 rounded-xl border border-gray-200 text-sm font-body focus:outline-none focus:ring-2 focus:ring-marque-500/30 focus:border-marque-500 disabled:bg-gray-50">
              </div>
            </div>
          </div>

          <div v-if="preuve.statut === 'ACCEPTEE' && preuve.verifiee_par_nom" class="mt-4 text-xs text-gray-500">
            Acceptée par {{ preuve.verifiee_par_nom }} le {{ dateHeure(preuve.verifiee_le) }}.
          </div>

          <div v-if="preuve.figee" class="mt-4 bg-blue-50 border border-blue-100 rounded-xl p-3 text-xs text-blue-800">
            Cette preuve est jointe à un état des reliquats en signature ou validé : elle ne peut plus être refusée ni supprimée.
          </div>

          <div v-if="decidable" class="flex flex-wrap gap-2 mt-5">
            <AppButton v-if="preuve.statut !== 'ACCEPTEE'" :loading="enCours" @click="demanderAcceptation">Accepter</AppButton>
            <AppButton v-else variant="outline" :loading="enCours" @click="accepter">Enregistrer</AppButton>
            <AppButton v-if="preuve.statut !== 'REFUSEE'" variant="danger" :disabled="enCours" @click="modaleRefus = true">Refuser</AppButton>
            <AppButton variant="ghost" :disabled="enCours" @click="supprimer">Supprimer</AppButton>
          </div>
        </section>
      </div>
    </div>

    <AppModal :show="modaleRefus" title="Refuser la preuve" size="sm" @close="modaleRefus = false">
      <label for="motif-refus" class="block text-sm font-display font-medium text-gray-700 mb-1.5">Motif (affiché à l’agent)</label>
      <textarea
        id="motif-refus" v-model="motif" rows="4" maxlength="500"
        placeholder="ex. Attestation d’une autre mission : déposez celle de la mission à Grand-Popo."
        class="w-full px-4 py-3 rounded-xl border border-gray-200 text-sm font-body focus:outline-none focus:ring-2 focus:ring-marque-500/30 focus:border-marque-500"
      ></textarea>
      <p class="text-xs text-gray-400 mt-1">10 caractères au moins.</p>
      <template #footer>
        <AppButton variant="ghost" @click="modaleRefus = false">Annuler</AppButton>
        <AppButton variant="danger" :loading="enCours" :disabled="motif.trim().length < 10" @click="refuser">Refuser</AppButton>
      </template>
    </AppModal>

    <AppModal :show="modaleAcceptation" title="Accepter une preuve refusée" size="sm" @close="modaleAcceptation = false">
      <div data-test="confirmation-acceptation" class="text-sm font-body text-gray-700 space-y-3">
        <p>
          Cette preuve a été refusée<template v-if="preuve?.verifiee_par_nom"> par {{ preuve.verifiee_par_nom }} le {{ dateHeure(preuve.verifiee_le) }}</template>.
        </p>
        <p v-if="preuve?.motif_refus" class="bg-red-50 border border-red-100 rounded-xl p-3 text-red-800">Motif : {{ preuve.motif_refus }}</p>
        <p>L’accepter justifiera le reliquat de l’OM et le rendra payable. Ce revirement est tracé au journal d’audit.</p>
      </div>
      <template #footer>
        <AppButton variant="ghost" :disabled="enCours" @click="modaleAcceptation = false">Annuler</AppButton>
        <AppButton :loading="enCours" data-test="confirmer-acceptation" @click="accepter">Accepter quand même</AppButton>
      </template>
    </AppModal>
  </AppLayout>
</template>
