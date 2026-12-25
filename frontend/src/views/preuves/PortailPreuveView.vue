<script setup lang="ts">
/**
 * Portail PUBLIC de dépôt des preuves de mission (sans compte).
 *
 * L'agent s'identifie par le code de son organisation et la référence de son OM
 * (imprimés sur l'OM remis) et son matricule, puis dépose son attestation de présence (PDF ou photo). La
 * comptabilité vérifie ; le reliquat n'est payé que sur preuve acceptée.
 * Le jeton (2 h, limité à cet OM) reste dans l'onglet (sessionStorage).
 * Cf. docs/preuves-mission.md.
 */
import { computed, onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import axios from 'axios'
import AppLogo from '@/components/shared/AppLogo.vue'
import { portailService } from '@/services/preuves'
import { getErrorMessage, diagnosticApiInjoignable } from '@/composables/useApi'
import { STATUT_PREUVE_LABELS, type EtapeReliquat, type PortailOrdre, type SuiviReliquat } from '@/types'

const CLE_SESSION = 'portail_preuve'
const TAILLE_MAX = 5 * 1024 * 1024
const FICHIERS_MAX = 5
const TYPES = ['application/pdf', 'image/jpeg', 'image/png']

const route = useRoute()

/** Code de l'organisation : donné par le lien imprimé sur l'OM, sinon saisi. */
const organisation = ref(typeof route.params.organisation === 'string' ? route.params.organisation : '')
const reference = ref(typeof route.query.om === 'string' ? route.query.om : '')
const matricule = ref('')
const jeton = ref<string | null>(null)
const ordre = ref<PortailOrdre | null>(null)

const fichiers = ref<File[]>([])
const refPreuve = ref('')
const dateRealisation = ref('')
const lieu = ref('')
const certification = ref(false)

const chargement = ref(false)
const erreur = ref('')
const recu = ref<{ depot: string; nb: number } | null>(null)
/** Reliquat déjà justifié : le formulaire reste replié derrière « Ajouter une pièce ». */
const ajoutOuvert = ref(false)
const anneeCourante = new Date().getFullYear()

const SUIVI: Record<SuiviReliquat, { libelle: string; classe: string; texte: string }> = {
  A_JUSTIFIER: { libelle: 'Preuve attendue', classe: 'bg-gold-50 text-gold-700', texte: 'Déposez votre attestation de mission pour recevoir le reliquat.' },
  EN_VERIFICATION: { libelle: 'En vérification', classe: 'bg-blue-50 text-blue-700', texte: 'Votre dépôt est en cours de vérification par la comptabilité.' },
  JUSTIFIE: { libelle: 'Preuve acceptée', classe: 'bg-green-50 text-green-700', texte: 'Votre reliquat est justifié. Il sera versé une fois l’état des reliquats de la mission signé (contrôle, visa du DAF, validation du DG).' },
  PAYE: { libelle: 'Reliquat payé', classe: 'bg-green-50 text-green-700', texte: 'Le reliquat a été versé sur votre compte Mobile Money.' },
  SANS_RELIQUAT: { libelle: 'Aucun reliquat', classe: 'bg-gray-100 text-gray-600', texte: 'Cet ordre de mission ne comporte pas de reliquat à justifier.' },
}

/**
 * Reliquat justifié : texte propre à l'étape exacte de l'état des reliquats
 * (`reliquat.etape`, calculée par le serveur) au lieu d'un message générique.
 */
const ETAPE_TEXTE: Record<EtapeReliquat, string> = {
  EN_PREPARATION: 'Votre reliquat est justifié. La comptabilité prépare l’état des reliquats de la mission ; il sera ensuite contrôlé, visé par le DAF puis validé par le DG.',
  CONTROLE: 'Votre reliquat est justifié. L’état des reliquats de la mission a été contrôlé ; il attend le visa du DAF.',
  VISE_DAF: 'Votre reliquat est justifié. L’état des reliquats de la mission a été visé par le DAF ; il attend la validation du DG.',
  AVANCE_A_VERSER: 'Votre reliquat est justifié et l’état des reliquats est validé. Il sera mis en paiement après le versement de votre avance.',
  VALIDE: 'Votre reliquat est justifié et son paiement est ouvert : la comptabilité va préparer le fichier de paiement.',
  FICHIER_TRANSMIS: 'Le fichier de paiement de votre reliquat est prêt : il est en cours de dépôt auprès de l’opérateur Mobile Money.',
  HORS_ETAT: 'Votre preuve a été acceptée après l’établissement de l’état des reliquats de la mission : votre reliquat n’y figure pas. La comptabilité doit reprendre l’état pour vous y inscrire ; rapprochez-vous d’elle.',
}

/** Étapes du parcours, dans l'ordre ; `fait` = nombre d'étapes franchies pour chaque code. */
const ETAPES = ['Preuve acceptée', 'Contrôle de l’état', 'Visa du DAF', 'Validation du DG', 'Fichier de paiement', 'Versement'] as const
const FRANCHIES: Record<Exclude<EtapeReliquat, 'HORS_ETAT'>, number> = {
  EN_PREPARATION: 1, CONTROLE: 2, VISE_DAF: 3, AVANCE_A_VERSER: 4, VALIDE: 4, FICHIER_TRANSMIS: 5,
}

const etape = computed<EtapeReliquat | null>(() =>
  ordre.value?.reliquat.statut === 'JUSTIFIE' ? (ordre.value.reliquat.etape ?? null) : null)
const suivi = computed(() => {
  if (!ordre.value) return null
  const base = SUIVI[ordre.value.reliquat.statut]
  return etape.value ? { ...base, texte: ETAPE_TEXTE[etape.value] } : base
})
/** Reliquat versé : le parcours reste affiché, toutes étapes franchies. */
const parcours = computed(() => {
  const paye = ordre.value?.reliquat.statut === 'PAYE'
  if (!paye && (!etape.value || etape.value === 'HORS_ETAT')) return null
  const fait = paye ? ETAPES.length : FRANCHIES[etape.value as Exclude<EtapeReliquat, 'HORS_ETAT'>]
  return ETAPES.map((libelle, i) => ({ libelle, etat: i < fait ? 'fait' : i === fait ? 'encours' : 'avenir' }))
})
const dejaJustifie = computed(() => ordre.value?.reliquat.statut === 'JUSTIFIE')
const formulaireVisible = computed(() => !!ordre.value?.peut_deposer && (!dejaJustifie.value || ajoutOuvert.value))
/**
 * Dernier refus encore « actif » : le reliquat attend une preuve et aucune
 * n'est en vérification ni acceptée. Affiché en tête pour que l'agent lise
 * le motif avant de redéposer (il figurait seulement en bas, dans ses dépôts).
 */
const dernierRefus = computed(() => {
  if (ordre.value?.reliquat.statut !== 'A_JUSTIFIER') return null
  const refus = ordre.value.preuves.filter((p) => p.statut === 'REFUSEE' && p.motif_refus)
  if (!refus.length) return null
  return refus.reduce((a, b) => (Date.parse(b.deposee_le) > Date.parse(a.deposee_le) ? b : a))
})
const peutEnvoyer = computed(() => fichiers.value.length > 0 && certification.value && !chargement.value)

const fmt = (v: number) => v.toLocaleString('fr-FR')
const date = (iso: string | null) => (iso ? new Date(iso).toLocaleDateString('fr-FR') : '—')
const taille = (o: number) => (o >= 1024 * 1024 ? `${(o / 1024 / 1024).toFixed(1)} Mo` : `${Math.ceil(o / 1024)} Ko`)

function messageErreur(e: unknown): string {
  if (axios.isAxiosError(e) && !e.response) return diagnosticApiInjoignable()
  if (axios.isAxiosError(e) && e.response?.status === 429) return 'Trop de tentatives : patientez une minute avant de réessayer.'
  return getErrorMessage(e)
}

function memoriser(j: string, expireDans: number) {
  try {
    sessionStorage.setItem(CLE_SESSION, JSON.stringify({ jeton: j, exp: Date.now() + expireDans * 1000 }))
  } catch { /* stockage indisponible : la session vit le temps de la page */ }
}

function quitter() {
  try { sessionStorage.removeItem(CLE_SESSION) } catch { /* rien */ }
  jeton.value = null
  ordre.value = null
  recu.value = null
  matricule.value = ''
}

async function identifier() {
  chargement.value = true
  erreur.value = ''
  try {
    const r = await portailService.acces(organisation.value.trim(), reference.value.trim(), matricule.value.trim())
    jeton.value = r.jeton
    ordre.value = r.ordre
    memoriser(r.jeton, r.expire_dans)
  } catch (e) {
    erreur.value = messageErreur(e)
  } finally {
    chargement.value = false
  }
}

function ajouter(liste: FileList | null) {
  erreur.value = ''
  for (const f of Array.from(liste ?? [])) {
    if (!TYPES.includes(f.type)) { erreur.value = `« ${f.name} » : seuls les fichiers PDF, JPG et PNG sont acceptés.`; continue }
    if (f.size > TAILLE_MAX) { erreur.value = `« ${f.name} » dépasse 5 Mo.`; continue }
    if (fichiers.value.length >= FICHIERS_MAX) { erreur.value = `Au plus ${FICHIERS_MAX} fichiers par dépôt.`; break }
    fichiers.value.push(f)
  }
}

function surDepot(e: DragEvent) {
  ajouter(e.dataTransfer?.files ?? null)
}

function surChoix(e: Event) {
  const input = e.target as HTMLInputElement
  ajouter(input.files)
  input.value = ''
}

async function envoyer() {
  if (!jeton.value) return
  chargement.value = true
  erreur.value = ''
  try {
    const r = await portailService.deposer(jeton.value, fichiers.value, {
      reference: refPreuve.value.trim() || undefined,
      date_realisation: dateRealisation.value || undefined,
      lieu: lieu.value.trim() || undefined,
    })
    ordre.value = r.ordre
    recu.value = { depot: r.depot, nb: r.nb_fichiers }
    fichiers.value = []
    refPreuve.value = ''
    dateRealisation.value = ''
    lieu.value = ''
    certification.value = false
    ajoutOuvert.value = false
  } catch (e) {
    if (axios.isAxiosError(e) && e.response?.status === 401) quitter()
    erreur.value = messageErreur(e)
  } finally {
    chargement.value = false
  }
}

onMounted(async () => {
  try {
    const brut = sessionStorage.getItem(CLE_SESSION)
    const memo = brut ? (JSON.parse(brut) as { jeton: string; exp: number }) : null
    if (memo && memo.exp > Date.now()) {
      jeton.value = memo.jeton
      ordre.value = await portailService.ordre(memo.jeton)
    }
  } catch {
    quitter()
  }
})
</script>

<template>
  <div class="font-body min-h-screen bg-gray-50 flex flex-col">
    <div class="h-1.5 bg-marque-500"></div>

    <header class="bg-marque-900 text-white">
      <div class="max-w-2xl mx-auto px-4 py-5 flex flex-col items-start sm:flex-row sm:items-center gap-3 sm:gap-4">
        <div class="bg-white rounded-xl px-4 py-2 shrink-0"><AppLogo size="sm" /></div>
        <div class="min-w-0">
          <h1 class="font-display font-bold text-lg leading-tight">Preuves de mission</h1>
          <p class="text-marque-100 text-sm">Déposez votre attestation pour recevoir le reliquat de vos frais de mission.</p>
        </div>
      </div>
    </header>

    <main class="flex-1 max-w-2xl w-full mx-auto px-4 py-6 space-y-5">
      <div v-if="erreur" class="bg-red-50 border border-red-200 rounded-xl p-3 flex items-start gap-2" role="alert">
        <svg class="w-4 h-4 text-red-500 shrink-0 mt-0.5" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" x2="12" y1="8" y2="12"/><line x1="12" x2="12.01" y1="16" y2="16"/></svg>
        <span class="text-sm text-red-700">{{ erreur }}</span>
      </div>

      <!-- 1. Identification -->
      <section v-if="!ordre" class="bg-white rounded-2xl border border-gray-100 p-6 animate-fade-up">
        <h2 class="font-display font-bold text-gray-900">Identifiez-vous</h2>
        <p class="text-sm text-gray-500 mt-1">
          Le code et la référence figurent sur votre ordre de mission ; le matricule est celui de votre fiche agent.
        </p>
        <form class="mt-5 space-y-4" @submit.prevent="identifier">
          <div>
            <label for="organisation" class="block text-sm font-display font-medium text-gray-700 mb-1.5">Code de l’organisation</label>
            <input id="organisation" v-model="organisation" required autocomplete="off" autocapitalize="none" maxlength="40" placeholder="ex. mon-organisation"
                   class="w-full px-4 py-3 rounded-xl border border-gray-200 text-sm font-body focus:outline-none focus:ring-2 focus:ring-marque-500/30 focus:border-marque-500">
          </div>
          <div>
            <label for="ref-om" class="block text-sm font-display font-medium text-gray-700 mb-1.5">Référence de l’ordre de mission</label>
            <input id="ref-om" v-model="reference" required autocomplete="off" placeholder="ex. 0000000101"
                   class="w-full px-4 py-3 rounded-xl border border-gray-200 text-sm font-body focus:outline-none focus:ring-2 focus:ring-marque-500/30 focus:border-marque-500">
          </div>
          <div>
            <label for="matricule" class="block text-sm font-display font-medium text-gray-700 mb-1.5">Matricule</label>
            <input id="matricule" v-model="matricule" required autocomplete="off" placeholder="ex. EMP-1001"
                   class="w-full px-4 py-3 rounded-xl border border-gray-200 text-sm font-body focus:outline-none focus:ring-2 focus:ring-marque-500/30 focus:border-marque-500">
          </div>
          <button type="submit" :disabled="chargement"
                  class="w-full px-6 py-3 rounded-xl bg-marque-500 text-white font-display font-bold text-sm hover:bg-marque-600 shadow-[0_4px_12px_rgb(var(--marque-500)/0.25)] transition-all duration-200 active:scale-95 disabled:opacity-50">
            {{ chargement ? 'Vérification…' : 'Accéder à mon ordre de mission' }}
          </button>
        </form>
      </section>

      <template v-else>
        <!-- 2. Mon ordre de mission -->
        <section class="bg-white rounded-2xl border border-gray-100 p-6 animate-fade-up">
          <div class="flex items-start justify-between gap-3">
            <div class="min-w-0">
              <p class="text-xs font-display text-gray-400 uppercase tracking-wider">OM {{ ordre.reference_om }}</p>
              <h2 class="font-display font-bold text-gray-900 mt-0.5">{{ ordre.beneficiaire }}</h2>
              <p class="text-sm text-gray-500 mt-1">
                {{ ordre.mission.objet }} — {{ ordre.mission.destination }},
                du {{ date(ordre.mission.date_depart) }} au {{ date(ordre.mission.date_retour) }} ({{ ordre.nb_jours }} j)
              </p>
            </div>
            <button class="-my-2.5 lg:my-0 min-h-10 lg:min-h-0 text-sm font-display font-semibold text-gray-500 hover:text-gray-700 shrink-0" @click="quitter">Quitter</button>
          </div>

          <div class="grid grid-cols-2 gap-3 mt-5">
            <div class="rounded-xl bg-gray-50 p-4">
              <p class="text-xs font-display text-gray-500">Avance</p>
              <p class="font-display font-bold text-gray-900 mt-1">{{ fmt(ordre.avance.montant) }} {{ ordre.symbole }}</p>
              <p class="text-xs mt-1" :class="ordre.avance.paye ? 'text-marque-600' : 'text-gray-400'">{{ ordre.avance.paye ? 'Versée' : 'Non encore versée' }}</p>
            </div>
            <div class="rounded-xl bg-gray-50 p-4">
              <p class="text-xs font-display text-gray-500">Reliquat</p>
              <p class="font-display font-bold text-gray-900 mt-1">{{ fmt(ordre.reliquat.montant) }} {{ ordre.symbole }}</p>
              <span v-if="suivi" class="inline-block mt-1 px-2.5 py-0.5 rounded-full text-[11px] font-bold" :class="suivi.classe">{{ suivi.libelle }}</span>
            </div>
          </div>
          <p v-if="suivi" class="text-sm text-gray-600 mt-4">
            {{ suivi.texte }}
            <span v-if="ordre.telephone_fin && ordre.reliquat.statut !== 'SANS_RELIQUAT'">
              Paiement sur votre numéro {{ ordre.operateur }} se terminant par {{ ordre.telephone_fin }}.
            </span>
          </p>

          <!-- Étape exacte du reliquat justifié -->
          <ol v-if="parcours" class="mt-5 space-y-0" data-test="parcours-reliquat" aria-label="Avancement du reliquat">
            <li
              v-for="(e, i) in parcours"
              :key="e.libelle"
              class="flex items-start gap-3"
              :data-etat="e.etat"
              :aria-current="e.etat === 'encours' ? 'step' : undefined"
            >
              <div class="flex flex-col items-center">
                <span
                  class="w-6 h-6 rounded-full flex items-center justify-center shrink-0"
                  :class="{
                    'bg-marque-500 text-white': e.etat === 'fait',
                    'border-2 border-gold-400 bg-gold-50 text-gold-600': e.etat === 'encours',
                    'border-2 border-gray-200 bg-white text-gray-300': e.etat === 'avenir',
                  }"
                >
                  <svg v-if="e.etat === 'fait'" class="w-3.5 h-3.5" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
                  <svg v-else-if="e.etat === 'encours'" class="w-3.5 h-3.5" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                  <span v-else class="w-1.5 h-1.5 rounded-full bg-gray-300"></span>
                </span>
                <span v-if="i < parcours.length - 1" class="w-0.5 h-5" :class="e.etat === 'fait' ? 'bg-marque-500' : 'bg-gray-200'"></span>
              </div>
              <p
                class="text-sm pt-0.5"
                :class="{
                  'text-gray-700': e.etat === 'fait',
                  'font-display font-semibold text-gold-700': e.etat === 'encours',
                  'text-gray-400': e.etat === 'avenir',
                }"
              >
                {{ e.libelle }}<span v-if="e.etat === 'encours'" class="font-body font-normal text-gold-600"> — en cours</span>
              </p>
            </li>
          </ol>
          <div
            v-else-if="etape === 'HORS_ETAT'"
            class="mt-4 rounded-xl bg-gold-50 border border-gold-200 p-4 flex items-start gap-3 text-sm text-gold-700"
            data-test="hors-etat"
          >
            <svg class="w-5 h-5 shrink-0 mt-0.5" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
            <p>Reliquat hors de l’état signé : il sera versé quand la comptabilité l’aura repris.</p>
          </div>
        </section>

        <!-- Motif du dernier refus : en tête, avant le formulaire de redépôt -->
        <section
          v-if="dernierRefus && !recu"
          class="bg-red-50 border border-red-200 rounded-2xl p-5 flex items-start gap-3"
          role="alert"
          data-test="refus-motif"
        >
          <svg class="w-5 h-5 text-red-600 shrink-0 mt-0.5" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
          <div class="text-sm text-red-800 min-w-0">
            <p class="font-display font-bold">Votre preuve a été refusée — dépôt {{ dernierRefus.depot }}</p>
            <p class="mt-1 break-words">Motif : {{ dernierRefus.motif_refus }}</p>
            <p class="mt-2 text-red-700">Corrigez ce point puis déposez une nouvelle preuve ci-dessous.</p>
          </div>
        </section>

        <!-- Accusé de réception -->
        <section v-if="recu" class="bg-marque-50 border border-marque-100 rounded-2xl p-5 flex items-start gap-3" role="status">
          <svg class="w-5 h-5 text-marque-600 shrink-0 mt-0.5" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
          <div class="text-sm text-marque-800">
            <p class="font-display font-bold">Preuves bien reçues — dépôt {{ recu.depot }}</p>
            <p class="mt-0.5">{{ recu.nb }} fichier(s) transmis à la comptabilité. Notez ce numéro : il identifie votre dépôt.</p>
          </div>
        </section>

        <!-- 3. Dépôt — replié quand le reliquat est déjà justifié -->
        <section
          v-if="ordre.peut_deposer && dejaJustifie && !ajoutOuvert"
          class="bg-white rounded-2xl border border-gray-100 p-5 flex items-center justify-between gap-4"
          data-test="ajout-replie"
        >
          <p class="text-sm text-gray-600">Aucune autre pièce n’est nécessaire. Ajoutez-en une seulement si la comptabilité vous le demande.</p>
          <button
            class="shrink-0 px-4 py-2.5 rounded-xl border-2 border-marque-500 text-marque-600 font-display font-semibold text-sm hover:bg-marque-500 hover:text-white transition-all duration-200"
            @click="ajoutOuvert = true"
          >Ajouter une pièce</button>
        </section>

        <section v-if="formulaireVisible" class="bg-white rounded-2xl border border-gray-100 p-6" data-test="formulaire-depot">
          <div class="flex items-start justify-between gap-3">
            <h2 class="font-display font-bold text-gray-900">{{ dejaJustifie ? 'Ajouter une pièce' : 'Déposer une preuve' }}</h2>
            <button v-if="dejaJustifie" class="text-sm font-display font-semibold text-gray-500 hover:text-gray-700" @click="ajoutOuvert = false">Annuler</button>
          </div>
          <p class="text-sm text-gray-500 mt-1">Attestation de présence, compte rendu signé, photos… PDF, JPG ou PNG, 5 Mo maximum, jusqu’à 5 fichiers.</p>

          <label
            class="mt-4 flex flex-col items-center justify-center gap-2 border-2 border-dashed border-gray-200 rounded-2xl p-6 text-center cursor-pointer hover:border-marque-400 hover:bg-marque-50/40 transition-colors"
            @dragover.prevent @drop.prevent="surDepot"
          >
            <svg class="w-8 h-8 text-marque-500" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" x2="12" y1="3" y2="15"/></svg>
            <span class="text-sm font-display font-semibold text-gray-700">Choisir des fichiers ou prendre une photo</span>
            <span class="text-xs text-gray-400">ou glissez-les ici</span>
            <input type="file" class="sr-only" multiple accept="application/pdf,image/jpeg,image/png" @change="surChoix">
          </label>

          <ul v-if="fichiers.length" class="mt-3 divide-y divide-gray-100 border border-gray-100 rounded-xl">
            <li v-for="(f, i) in fichiers" :key="i" class="flex items-center justify-between gap-3 px-4 py-2.5 text-sm">
              <span class="truncate">{{ f.name }} <span class="text-gray-400">· {{ taille(f.size) }}</span></span>
              <button class="text-red-600 text-xs font-display font-semibold shrink-0" @click="fichiers.splice(i, 1)">Retirer</button>
            </li>
          </ul>

          <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 mt-5">
            <div class="sm:col-span-2">
              <label for="ref-preuve" class="block text-sm font-display font-medium text-gray-700 mb-1.5">Référence de l’attestation <span class="text-gray-400 font-normal">(facultatif)</span></label>
              <input id="ref-preuve" v-model="refPreuve" maxlength="60" placeholder="ex. PDM-2026-342552145483"
                     class="w-full px-4 py-3 rounded-xl border border-gray-200 text-sm font-body focus:outline-none focus:ring-2 focus:ring-marque-500/30 focus:border-marque-500">
            </div>
            <div>
              <label for="date-real" class="block text-sm font-display font-medium text-gray-700 mb-1.5">Date de réalisation</label>
              <input id="date-real" v-model="dateRealisation" type="date"
                     class="w-full px-4 py-3 rounded-xl border border-gray-200 text-sm font-body focus:outline-none focus:ring-2 focus:ring-marque-500/30 focus:border-marque-500">
            </div>
            <div>
              <label for="lieu" class="block text-sm font-display font-medium text-gray-700 mb-1.5">Lieu</label>
              <input id="lieu" v-model="lieu" maxlength="250" placeholder="ex. Grand-Popo"
                     class="w-full px-4 py-3 rounded-xl border border-gray-200 text-sm font-body focus:outline-none focus:ring-2 focus:ring-marque-500/30 focus:border-marque-500">
            </div>
          </div>

          <label class="flex items-start gap-3 mt-5 text-sm text-gray-700">
            <input v-model="certification" type="checkbox" class="mt-0.5 w-4 h-4 rounded border-gray-300 text-marque-500 focus:ring-marque-500">
            <span>Je certifie que ces documents sont authentiques et se rapportent à cette mission.</span>
          </label>

          <button :disabled="!peutEnvoyer" @click="envoyer"
                  class="mt-5 w-full px-6 py-3 rounded-xl bg-marque-500 text-white font-display font-bold text-sm hover:bg-marque-600 shadow-[0_4px_12px_rgb(var(--marque-500)/0.25)] transition-all duration-200 active:scale-95 disabled:opacity-50 disabled:cursor-not-allowed">
            {{ chargement ? 'Envoi…' : 'Envoyer mes preuves' }}
          </button>
        </section>

        <!-- 4. Suivi -->
        <section v-if="ordre.preuves.length" class="bg-white rounded-2xl border border-gray-100 p-6">
          <h2 class="font-display font-bold text-gray-900">Mes dépôts</h2>
          <ul class="mt-3 divide-y divide-gray-100">
            <li v-for="(p, i) in ordre.preuves" :key="i" class="py-3">
              <div class="flex items-center justify-between gap-3">
                <div class="min-w-0">
                  <p class="text-sm text-gray-900 truncate">{{ p.nom }}</p>
                  <p class="text-xs text-gray-400">{{ p.depot }} · {{ date(p.deposee_le) }}</p>
                </div>
                <span class="px-3 py-1 rounded-full text-[11px] font-bold shrink-0"
                      :class="p.statut === 'ACCEPTEE' ? 'bg-green-50 text-green-700' : p.statut === 'REFUSEE' ? 'bg-red-50 text-red-600' : 'bg-gold-50 text-gold-600'">
                  {{ STATUT_PREUVE_LABELS[p.statut] }}
                </span>
              </div>
              <p v-if="p.motif_refus" class="text-xs text-red-600 mt-1.5">Motif : {{ p.motif_refus }}</p>
            </li>
          </ul>
        </section>
      </template>
    </main>

    <footer class="mt-8">
      <div class="barre-marque"></div>
      <p class="text-center text-xs text-gray-400 py-4">
        © {{ anneeCourante }} Ordres de mission
      </p>
    </footer>
  </div>
</template>
