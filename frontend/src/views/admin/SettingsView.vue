<script setup lang="ts">
import { operateurs, pays } from '@/composables/usePays'
import { ref, computed, onMounted, watch } from 'vue'
import AppLayout from '@/components/shared/AppLayout.vue'
import OrganisationIdentite from '@/components/admin/OrganisationIdentite.vue'
import { useApi, getErrorMessage, getValidationErrors } from '@/composables/useApi'
import { useToast } from '@/composables/useToast'
import { chargerPartAvance, reinitialiser as reinitialiserPartAvance } from '@/composables/usePartAvance'
import { exerciceDe } from '@/utils/exercice'
import { chargerApplication } from '@/composables/useApplication'
import ReglagesPresence from '@/components/admin/ReglagesPresence.vue'
import { PRESENCE_DEFAUT, lirePresence } from '@/utils/reglagesPresence'
import { NOTIFICATIONS_CIRCUIT } from '@/utils/notifications'

const api = useApi()
const { success: toastSuccess, error: toastError } = useToast()
const loadingData = ref(true)
const saving = ref(false)

const appName = ref('Système de paiement des missions -')
const appVersion = ref('1.0.0')
// Année fiscale : dynamique (plus de liste figée). Sans année enregistrée, le
// défaut est l'exercice EN COURS, déterminé comme le serveur
// (Parametres::anneeFiscalePour) depuis le mois de début.
const fiscalYear = ref<number>(new Date().getFullYear())
// Mois de début de l'exercice (1 = janvier). Permet de déterminer l'exercice
// quand il ne coïncide pas avec l'année civile.
const fiscalYearStartMonth = ref<number>(1)
// Vrai dès qu'une année est enregistrée ou choisie à la main : le défaut
// déterminé ne l'écrase plus.
const anneeExplicite = ref(false)
watch(fiscalYearStartMonth, (mois) => {
  if (!anneeExplicite.value) fiscalYear.value = exerciceDe(new Date(), mois)
})
const currency = computed(() => (pays.value ? `${pays.value.symbole} (${pays.value.devise})` : '—'))

/** Années proposées : de l'an prochain jusqu'à 5 ans en arrière. */
const anneeOptions = computed(() => {
  const courante = new Date().getFullYear()
  const annees: number[] = []
  for (let a = courante + 1; a >= courante - 5; a--) annees.push(a)
  // Garantit que la valeur enregistrée reste sélectionnable même hors de la plage.
  if (!annees.includes(fiscalYear.value)) annees.push(fiscalYear.value)
  return annees.sort((a, b) => b - a)
})

const MOIS = [
  'Janvier', 'Février', 'Mars', 'Avril', 'Mai', 'Juin',
  'Juillet', 'Août', 'Septembre', 'Octobre', 'Novembre', 'Décembre',
]

/** Libellé de l'exercice : « 2026 » (année civile) ou « 2026-2027 » (à cheval). */
const libelleExercice = computed(() =>
  fiscalYearStartMonth.value === 1
    ? String(fiscalYear.value)
    : `${fiscalYear.value}-${fiscalYear.value + 1}`,
)
const timezone = computed(() => pays.value?.fuseau ?? '—')
// Valeurs par défaut = celles du serveur quand le réglage n'est pas enregistré
// (App\Support\Parametres) : 480 min = SANCTUM_EXPIRATION.
const sessionDuration = ref(480)
const partAvance = ref(70)

/** Un opérateur est ouvert tant qu'il n'a pas été désactivé : clé `mtnEnabled`, `moovEnabled`… */
const ouvertures = ref<Record<string, boolean>>({})
const cleOperateur = (code: string) => `${code.toLowerCase()}Enabled`
/** Conversion d'une dépense en devise étrangère. */
const arrondiSens = ref('PROCHE')
const arrondiPas = ref(1)
/** Compte émetteur recopié en tête du fichier MTN ; sans lui, aucun fichier n'est généré. */
const mtnCompte = ref('')
const logConnections = ref(false)
const maintenanceMode = ref(false)
const presence = ref({ ...PRESENCE_DEFAUT })

// Les notifications réellement envoyées (utils/notifications, miroir de NotificationContenu) :
// une bascule coupée supprime la notification (cloche + e-mail) ; la description donne
// la permission des destinataires.
const notifications = ref(NOTIFICATIONS_CIRCUIT.map((n) => ({
  key: n.type, label: n.name, description: `Destinataires : ${n.destinataires}`, enabled: true,
})))

/** L'identité a sa propre route : le bouton « Enregistrer » de l'en-tête la sert aussi. */
const identite = ref<InstanceType<typeof OrganisationIdentite> | null>(null)
const activeSection = ref('general')
const sections = [
  { id: 'general', label: 'Général', icon: 'building' },
  { id: 'organisation', label: 'Organisation', icon: 'building' },
  { id: 'paiements', label: 'Paiements', icon: 'credit-card' },
  { id: 'presence', label: 'Présence', icon: 'map' },
  { id: 'notifications', label: 'Notifications', icon: 'bell' },
  { id: 'securite', label: 'Sécurité', icon: 'shield' },
  { id: 'maintenance', label: 'Maintenance', icon: 'wrench' },
]

onMounted(async () => {
  try {
    const { data } = await api.get('/api/admin/settings')
    const s = data.data || {}
    if (s.appName) appName.value = s.appName
    if (s.appVersion) appVersion.value = s.appVersion
    if (s.fiscalYear) {
      fiscalYear.value = Number(s.fiscalYear)
      anneeExplicite.value = true
    }
    if (s.fiscalYearStartMonth) fiscalYearStartMonth.value = Number(s.fiscalYearStartMonth)
    if (s.sessionDuration) sessionDuration.value = s.sessionDuration
    // !== undefined et non un test de vérité : une part enregistrée à 0 (avance
    // nulle, tout en reliquat) est une valeur licite qui doit être chargée.
    if (s.partAvance !== undefined) partAvance.value = s.partAvance
    if (s.arrondiSens) arrondiSens.value = s.arrondiSens
    if (s.arrondiPas) arrondiPas.value = Number(s.arrondiPas)
    ouvertures.value = Object.fromEntries(Object.entries(s).filter(([c, v]) => c.endsWith('Enabled') && typeof v === 'boolean')) as Record<string, boolean>
    if (typeof s.mtnCompte === 'string') mtnCompte.value = s.mtnCompte
    if (s.logConnections !== undefined) logConnections.value = s.logConnections
    if (s.maintenanceMode !== undefined) maintenanceMode.value = s.maintenanceMode
    presence.value = lirePresence(s)
    if (s.notifications) {
      for (const n of s.notifications) {
        const found = notifications.value.find(x => x.key === n.key)
        if (found) found.enabled = n.enabled
      }
    }
  } catch {
    // Premier chargement, pas de settings existants
  } finally {
    loadingData.value = false
  }
})

async function saveAll() {
  if (activeSection.value === 'organisation') return identite.value?.enregistrer()
  saving.value = true
  try {
    await api.put('/api/admin/settings', {
      appName: appName.value,
      appVersion: appVersion.value,
      fiscalYear: fiscalYear.value,
      fiscalYearStartMonth: fiscalYearStartMonth.value,
      sessionDuration: sessionDuration.value,
      partAvance: partAvance.value,
      ...Object.fromEntries(operateurs.value.map((o) => [cleOperateur(o.code), ouvertures.value[cleOperateur(o.code)] ?? true])),
      arrondiSens: arrondiSens.value,
      arrondiPas: arrondiPas.value,
      mtnCompte: mtnCompte.value.trim(),
      logConnections: logConnections.value,
      maintenanceMode: maintenanceMode.value,
      ...presence.value,
      notifications: notifications.value.map(n => ({ key: n.key, enabled: n.enabled })),
    })
    // Purge puis recharge le pourcentage d'avance en mémoire : la nouvelle part
    // s'applique aussitôt aux écrans, sans recharger la page.
    reinitialiserPartAvance()
    void chargerPartAvance()
    // Nouveau nom : titre de l'onglet mis à jour sans recharger.
    void chargerApplication()
    toastSuccess('Paramètres enregistrés avec succès.')
  } catch (e) {
    // Réglage refusé (422) : l'API répond « Donnees invalides. » et met le motif
    // par champ dans `errors` — c'est lui qui dit quel réglage corriger.
    toastError(Object.values(getValidationErrors(e))[0]?.[0] ?? getErrorMessage(e))
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <AppLayout title="Paramètres du système" subtitle="Configuration générale de l'application">
    <template #header-actions>
      <button :disabled="saving" class="px-4 py-2.5 bg-marque-500 text-white rounded-xl text-sm font-display font-semibold hover:bg-marque-600 flex items-center gap-2 disabled:opacity-60" @click="saveAll">
        <svg v-if="saving" class="w-4 h-4 animate-spin" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"/></svg>
        <svg v-else class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M17.593 3.322c1.1.128 1.907 1.077 1.907 2.185V21L12 17.25 4.5 21V5.507c0-1.108.806-2.057 1.907-2.185a48.507 48.507 0 0111.186 0z" /></svg>
        {{ saving ? 'Enregistrement...' : activeSection === 'organisation' ? 'Enregistrer l’identité' : 'Enregistrer tout' }}
      </button>
    </template>

    <div class="flex flex-col lg:flex-row gap-4 lg:gap-6">
      <!-- Sidebar tabs (bandeau qui défile sous lg) -->
      <div class="lg:w-56 shrink-0 min-w-0">
        <nav class="bg-white rounded-2xl border border-gray-100 p-2 flex gap-1 overflow-x-auto lg:block lg:space-y-1 lg:overflow-visible lg:sticky lg:top-20">
          <button
            v-for="section in sections" :key="section.id"
            @click="activeSection = section.id"
            :class="activeSection === section.id ? 'bg-marque-50 text-marque-700 font-semibold' : 'text-gray-600 hover:bg-gray-50'"
            class="flex shrink-0 items-center gap-3 px-4 py-2.5 rounded-xl text-sm font-display whitespace-nowrap text-left lg:w-full"
          >
            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9.594 3.94c.09-.542.56-.94 1.11-.94h2.593c.55 0 1.02.398 1.11.94l.213 1.281c.063.374.313.686.645.87.074.04.147.083.22.127.324.196.72.257 1.075.124l1.217-.456a1.125 1.125 0 011.37.49l1.296 2.247a1.125 1.125 0 01-.26 1.431l-1.003.827c-.293.24-.438.613-.431.992a6.759 6.759 0 010 .255c-.007.378.138.75.43.99l1.005.828c.424.35.534.954.26 1.43l-1.298 2.247a1.125 1.125 0 01-1.369.491l-1.217-.456c-.355-.133-.75-.072-1.076.124a6.57 6.57 0 01-.22.128c-.331.183-.581.495-.644.869l-.213 1.28c-.09.543-.56.941-1.11.941h-2.594c-.55 0-1.02-.398-1.11-.94l-.213-1.281c-.062-.374-.312-.686-.644-.87a6.52 6.52 0 01-.22-.127c-.325-.196-.72-.257-1.076-.124l-1.217.456a1.125 1.125 0 01-1.369-.49l-1.297-2.247a1.125 1.125 0 01.26-1.431l1.004-.827c.292-.24.437-.613.43-.992a6.932 6.932 0 010-.255c.007-.378-.138-.75-.43-.99l-1.004-.828a1.125 1.125 0 01-.26-1.43l1.297-2.247a1.125 1.125 0 011.37-.491l1.216.456c.356.133.751.072 1.076-.124.072-.044.146-.087.22-.128.332-.183.582-.495.644-.869l.214-1.281z" /><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" /></svg>
            {{ section.label }}
          </button>
        </nav>
      </div>

      <!-- Settings Content -->
      <div class="flex-1 min-w-0 space-y-6">
        <!-- General -->
        <div v-show="activeSection === 'general'" class="bg-white rounded-2xl border border-gray-100 p-6 animate-fade-up">
          <h3 class="text-base font-display font-bold text-gray-800 mb-5">Paramètres généraux</h3>
          <div class="space-y-4">
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <div><label class="block text-xs font-body font-medium text-gray-600 mb-1.5">Nom de l'application</label><input v-model="appName" type="text" class="w-full px-4 py-2.5 border border-gray-200 rounded-xl text-sm font-body outline-none focus:ring-2 focus:ring-marque-500/30 focus:border-marque-500 transition-all duration-200"></div>
              <div><label class="block text-xs font-body font-medium text-gray-600 mb-1.5">Version</label><input v-model="appVersion" type="text" disabled class="w-full px-4 py-2.5 border border-gray-200 rounded-xl text-sm font-body bg-gray-50 text-gray-500"></div>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <div>
                <label class="block text-xs font-body font-medium text-gray-600 mb-1.5">Année fiscale en cours</label>
                <select v-model.number="fiscalYear" @change="anneeExplicite = true" class="w-full px-4 py-2.5 border border-gray-200 rounded-xl text-sm font-body outline-none focus:ring-2 focus:ring-marque-500/30 focus:border-marque-500 transition-all duration-200">
                  <option v-for="a in anneeOptions" :key="a" :value="a">{{ a }}</option>
                </select>
              </div>
              <div>
                <label class="block text-xs font-body font-medium text-gray-600 mb-1.5">Début de l'exercice</label>
                <select v-model.number="fiscalYearStartMonth" class="w-full px-4 py-2.5 border border-gray-200 rounded-xl text-sm font-body outline-none focus:ring-2 focus:ring-marque-500/30 focus:border-marque-500 transition-all duration-200">
                  <option v-for="(nom, i) in MOIS" :key="i" :value="i + 1">{{ nom }}</option>
                </select>
              </div>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <div><label class="block text-xs font-body font-medium text-gray-600 mb-1.5">Exercice courant</label><input :value="libelleExercice" type="text" disabled class="w-full px-4 py-2.5 border border-gray-200 rounded-xl text-sm font-body bg-gray-50 text-gray-500"></div>
              <div><label class="block text-xs font-body font-medium text-gray-600 mb-1.5">Devise</label><input :value="currency" type="text" disabled class="w-full px-4 py-2.5 border border-gray-200 rounded-xl text-sm font-body bg-gray-50 text-gray-500"></div>
            </div>
            <div><label class="block text-xs font-body font-medium text-gray-600 mb-1.5">Fuseau horaire</label><input :value="timezone" type="text" disabled class="w-full px-4 py-2.5 border border-gray-200 rounded-xl text-sm font-body bg-gray-50 text-gray-500"><p class="mt-1 text-[11px] font-body text-gray-400">Réglé sur le serveur (<code>APP_TIMEZONE</code>) : horodatages et rapports à l'heure du serveur.</p></div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <div><label class="block text-xs font-body font-medium text-gray-600 mb-1.5">Part de l'avance (%)</label><input v-model.number="partAvance" type="number" min="0" max="100" class="w-full px-4 py-2.5 border border-gray-200 rounded-xl text-sm font-body outline-none focus:ring-2 focus:ring-marque-500/30 focus:border-marque-500 transition-all duration-200"></div>
              <div><label class="block text-xs font-body font-medium text-gray-600 mb-1.5">Part du reliquat (%)</label><input :value="100 - partAvance" type="text" disabled class="w-full px-4 py-2.5 border border-gray-200 rounded-xl text-sm font-body bg-gray-50 text-gray-500"></div>
            </div>
          </div>
        </div>

        <OrganisationIdentite v-show="activeSection === 'organisation'" ref="identite" />

        <!-- Payments -->
        <div v-show="activeSection === 'paiements'" class="bg-white rounded-2xl border border-gray-100 p-6 animate-fade-up">
          <h3 class="text-base font-display font-bold text-gray-800 mb-2">Configuration des paiements</h3>
          <p class="text-[12px] text-gray-500 font-body mb-5">
            L'application <strong>génère les fichiers</strong> de paiement de chaque opérateur
            à déposer sur les plateformes des opérateurs, puis lit leur relevé. Pour payer sans fichier, reliez un
            <router-link to="/admin/prestataire-paiement" class="underline text-marque-600">prestataire de paiement</router-link>. Un opérateur
            <strong>désactivé</strong> n'est plus ouvert à la génération de fichiers (l'aperçu reste consultable ; les lots
            déjà générés peuvent toujours être confirmés ou passés en erreur).
          </p>
          <div class="space-y-5">
            <template v-for="o in operateurs" :key="o.code">
              <div class="flex items-center justify-between p-4 bg-gray-50 rounded-xl">
                <div><p class="text-sm font-display font-semibold text-gray-800">{{ o.libelle }}</p><p class="text-[11px] text-gray-500 font-body">Fichier de virement <code>.{{ o.extension }}</code></p></div>
                <button type="button" role="switch" :aria-checked="ouvertures[cleOperateur(o.code)] ?? true" :aria-label="o.libelle" @click="ouvertures[cleOperateur(o.code)] = !(ouvertures[cleOperateur(o.code)] ?? true)" :class="(ouvertures[cleOperateur(o.code)] ?? true) ? 'bg-marque-500' : 'bg-gray-300'" class="w-11 h-6 rounded-full relative transition-colors duration-300">
                  <span :class="(ouvertures[cleOperateur(o.code)] ?? true) ? 'translate-x-5' : 'translate-x-0.5'" class="block w-5 h-5 bg-white rounded-full shadow transition-transform duration-300"></span>
                </button>
              </div>
              <label v-if="o.extension === 'txt' && (ouvertures[cleOperateur(o.code)] ?? true)" class="block text-xs font-body font-medium text-gray-600">Compte émetteur {{ o.libelle }}
                <input v-model="mtnCompte" type="text" maxlength="40" :placeholder="`Identifiant fourni par ${o.libelle}`" class="mt-1.5 w-full px-4 py-2.5 border border-gray-200 rounded-xl text-sm font-body outline-none focus:ring-2 focus:ring-marque-500/30 focus:border-marque-500">
                <span class="block mt-1 text-[11px] font-normal text-gray-500">Inscrit en tête du fichier de virement. Sans lui, la génération de ces fichiers est refusée.</span>
              </label>
            </template>
            <fieldset class="pt-2">
              <legend class="text-sm font-display font-semibold text-gray-800">Conversion des dépenses en devise</legend>
              <p class="text-[12px] text-gray-500 font-body mb-3">Un changement vaut pour les prochaines dépenses ; celles déjà converties ne bougent pas.</p>
              <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <label class="block text-xs font-body font-medium text-gray-600">Arrondir<select v-model="arrondiSens" name="arrondi_sens" class="mt-1.5 w-full px-4 py-2.5 border border-gray-200 bg-white rounded-xl text-sm font-body"><option value="PROCHE">Au plus proche</option><option value="INFERIEUR">À l’inférieur</option><option value="SUPERIEUR">Au supérieur</option></select></label>
                <label class="block text-xs font-body font-medium text-gray-600">Au multiple de<select v-model.number="arrondiPas" name="arrondi_pas" class="mt-1.5 w-full px-4 py-2.5 border border-gray-200 bg-white rounded-xl text-sm font-body"><option v-for="n in [1, 5, 10, 25, 50, 100]" :key="n" :value="n">{{ n }}</option></select></label>
              </div>
            </fieldset>
          </div>
        </div>

        <ReglagesPresence v-show="activeSection === 'presence'" v-model="presence" />

        <!-- Notifications -->
        <div v-show="activeSection === 'notifications'" class="bg-white rounded-2xl border border-gray-100 p-6 animate-fade-up">
          <h3 class="text-base font-display font-bold text-gray-800 mb-2">Notifications</h3>
          <p class="text-[12px] text-gray-500 font-body mb-5">
            Les notifications du circuit (validation, rejet, signature attendue, lot confirmé, trop-perçu) sont
            <strong>émises automatiquement</strong> par e-mail et dans la cloche. Une notification <strong>désactivée</strong>
            n'est plus émise du tout, ni dans la cloche ni par e-mail. L'objet des e-mails est préfixé du nom de l'application.
          </p>
          <div class="space-y-3">
            <div v-for="notif in notifications" :key="notif.label" class="flex items-center justify-between p-4 bg-gray-50 rounded-xl">
              <div><p class="text-sm font-display font-semibold text-gray-800">{{ notif.label }}</p><p class="text-[11px] text-gray-500 font-body">{{ notif.description }}</p></div>
              <button @click="notif.enabled = !notif.enabled" :class="notif.enabled ? 'bg-marque-500' : 'bg-gray-300'" class="w-11 h-6 rounded-full relative transition-colors duration-300">
                <span :class="notif.enabled ? 'translate-x-5' : 'translate-x-0.5'" class="block w-5 h-5 bg-white rounded-full shadow transition-transform duration-300"></span>
              </button>
            </div>
          </div>
        </div>

        <!-- Security -->
        <div v-show="activeSection === 'securite'" class="bg-white rounded-2xl border border-gray-100 p-6 animate-fade-up">
          <h3 class="text-base font-display font-bold text-gray-800 mb-2">Sécurité</h3>
          <p class="text-[12px] text-gray-500 font-body mb-5">
            Appliqués par le serveur dès l'enregistrement (au plus tard une minute après). Durée de session : 5 à 1440
            minutes après la connexion.
          </p>
          <div class="space-y-4">
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <div><label class="block text-xs font-body font-medium text-gray-600 mb-1.5">Durée de session (minutes)</label><input v-model.number="sessionDuration" type="number" min="5" max="1440" class="w-full px-4 py-2.5 border border-gray-200 rounded-xl text-sm font-body outline-none focus:ring-2 focus:ring-marque-500/30 focus:border-marque-500 transition-all duration-200"></div>
            </div>
            <div class="flex items-center justify-between p-4 bg-gray-50 rounded-xl">
              <div><p class="text-sm font-display font-semibold text-gray-800">Journaliser les connexions</p><p class="text-[11px] text-gray-500 font-body">Tracer aussi les connexions échouées au journal d'audit (les réussies le sont toujours)</p></div>
              <button @click="logConnections = !logConnections" :class="logConnections ? 'bg-marque-500' : 'bg-gray-300'" class="w-11 h-6 rounded-full relative transition-colors duration-300">
                <span :class="logConnections ? 'translate-x-5' : 'translate-x-0.5'" class="block w-5 h-5 bg-white rounded-full shadow transition-transform duration-300"></span>
              </button>
            </div>
          </div>
        </div>

        <!-- Maintenance -->
        <div v-show="activeSection === 'maintenance'" class="bg-white rounded-2xl border border-gray-100 p-6 animate-fade-up">
          <h3 class="text-base font-display font-bold text-gray-800 mb-5">Maintenance</h3>
          <div class="space-y-4">
            <div class="flex items-center justify-between p-4 bg-amber-50 border border-amber-200 rounded-xl">
              <div>
                <p class="text-sm font-display font-semibold text-gray-800">Mode maintenance</p>
                <p class="text-[11px] text-amber-700 font-body flex items-center gap-1">
                  <svg class="w-3 h-3" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z" /></svg>
                  L'application répond « en maintenance » à tous les comptes, sauf au super administrateur
                </p>
              </div>
              <button @click="maintenanceMode = !maintenanceMode" :class="maintenanceMode ? 'bg-marque-500' : 'bg-gray-300'" class="w-11 h-6 rounded-full relative transition-colors duration-300">
                <span :class="maintenanceMode ? 'translate-x-5' : 'translate-x-0.5'" class="block w-5 h-5 bg-white rounded-full shadow transition-transform duration-300"></span>
              </button>
            </div>
          </div>
        </div>
      </div>
    </div>
  </AppLayout>
</template>
