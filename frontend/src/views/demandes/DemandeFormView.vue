<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import AppLayout from '@/components/shared/AppLayout.vue'
import AppCard from '@/components/shared/AppCard.vue'
import AppAlert from '@/components/shared/AppAlert.vue'
import AppButton from '@/components/shared/AppButton.vue'
import AppCombobox from '@/components/shared/AppCombobox.vue'
import AlerteChevauchement from '@/components/demandes/AlerteChevauchement.vue'
import { demandesService } from '@/services/demandes'
import { getErrorMessage, getValidationErrors } from '@/composables/useApi'
import { useAuth } from '@/composables/useAuth'
import { useReferentiels, zoneParDefaut } from '@/composables/useReferentiels'
import { useChevauchements } from '@/composables/useChevauchements'
import { useToast } from '@/composables/useToast'
import { CHAMP, ETIQUETTE } from '@/utils/mission'
import type { ComboOption } from '@/components/shared/combobox'
import { enDevise } from '@/composables/usePays'
import type { DemandeDetail, DemandeSaisie } from '@/types'

const route = useRoute()
const router = useRouter()
const toast = useToast()
const { user } = useAuth()
const { zones, centres, projets, sites, vehicules, modelesOm, typeLabel, typesPourZone } = useReferentiels()

const id = ref<number | null>(route.params.id ? Number(route.params.id) : null)
const demande = ref<DemandeDetail | null>(null)
const motifCorrection = computed(() => [...(demande.value?.approbations ?? [])].reverse().find((a) => a.statut === 'CORRECTION')?.commentaire)
const avenant = computed(() => demande.value?.type === 'AVENANT')

const vierge = (): DemandeSaisie => ({
  objet: '', contexte: '', destination: '', zone_code: zoneParDefaut(), date_depart: '', date_retour: '',
  projet_id: null, centre_cout_id: null, vehicule_id: null, modele_om_id: null, moyen_transport: '',
  prise_en_charge_tiers: false, autres_frais: 0, motif: '', participants: [], etapes: [], livrables: [],
})
const form = ref<DemandeSaisie>(vierge())
const loading = ref(id.value !== null)
const enCours = ref<'enregistrer' | 'envoyer' | null>(null)
const erreurs = ref<Record<string, string[]>>({})

function reprendre(d: DemandeDetail) {
  demande.value = d
  id.value = d.id
  const { objet, contexte, destination, zone_code, date_depart, date_retour, projet_id, centre_cout_id, vehicule_id, modele_om_id,
    moyen_transport, prise_en_charge_tiers, autres_frais, motif, participants, etapes, livrables } = d
  form.value = { objet, contexte, destination, zone_code, date_depart, date_retour, projet_id, centre_cout_id, vehicule_id, modele_om_id,
    moyen_transport, prise_en_charge_tiers, autres_frais, motif, participants, etapes, livrables }
}

async function initialiser() {
  if (id.value === null) {
    // Le cas courant : on demande pour soi.
    const moi = user.value?.agent
    if (moi) ajouterPersonne({ value: moi.id, label: moi.nom_complet, hint: moi.matricule })
    return
  }
  try {
    const d = await demandesService.get(id.value)
    if (!d.modifiable) {
      await router.replace(`/demandes/${d.id}`)
      return
    }
    reprendre(d)
  } catch (e) {
    toast.error(getErrorMessage(e, 'Demande introuvable.'))
    await router.replace('/demandes')
  } finally {
    loading.value = false
  }
}
onMounted(initialiser)
// « Nouvelle demande » choisie depuis une autre : Vue garde la même instance d'écran.
watch(() => route.fullPath, () => {
  const demandee = route.params.id ? Number(route.params.id) : null
  if (!['demande-nouvelle', 'demande-modifier'].includes(String(route.name)) || demandee === id.value) return
  id.value = demandee
  demande.value = null
  form.value = vierge()
  erreurs.value = {}
  loading.value = demandee !== null
  void initialiser()
})

// ── Personnes ──
const types = computed(() => typesPourZone(form.value.zone_code))
const typeSeul = computed(() => (types.value.includes('JOURNEE_COMPLETE') ? 'JOURNEE_COMPLETE' : types.value[0]) ?? '')
const cleRecherche = ref(0)

const chercher = async (q: string): Promise<ComboOption[]> =>
  (await demandesService.agents(q)).map((a) => ({ value: a.id, label: a.nom, hint: a.matricule }))

function ajouterPersonne(o: ComboOption | null) {
  cleRecherche.value++ // champ de recherche remis à vide
  if (!o || form.value.participants.some((p) => p.agent_id === o.value)) return
  form.value.participants.push({
    agent_id: Number(o.value), nom: o.label, matricule: o.hint ?? '', role: 'PARTICIPANT',
    type_prise_en_charge: typeSeul.value, nb_jours: null, montant_transport: 0,
  })
}
// Une prise en charge qui n'existe pas dans la nouvelle zone est remplacée.
watch(() => form.value.zone_code, () => {
  for (const p of form.value.participants) if (!types.value.includes(p.type_prise_en_charge)) p.type_prise_en_charge = typeSeul.value
})

// ── Itinéraire et livrables ──
function ajouterEtape() {
  const precedente = form.value.etapes[form.value.etapes.length - 1]
  form.value.etapes.push({
    lieu: precedente ? '' : form.value.destination, site_id: null,
    date_arrivee: precedente?.date_depart || form.value.date_depart, date_depart: form.value.date_retour,
    activites: '', contact_nom: '', contact_telephone: '',
  })
}
/** Un site connu apporte son lieu et son contact. */
function choisirSite(i: number, valeur: string) {
  const etape = form.value.etapes[i]!
  const site = sites.value.find((s) => s.id === Number(valeur))
  etape.site_id = site?.id ?? null
  if (!site) return
  etape.lieu = site.libelle
  etape.contact_nom = site.contact_nom ?? etape.contact_nom
  etape.contact_telephone = site.contact_telephone ?? etape.contact_telephone
}

/** Champs que le modèle d'ordre exige avant l'envoi. */
const exiges = computed(() => {
  const modele = modelesOm.value.find((m) => m.id === form.value.modele_om_id) ?? modelesOm.value.find((m) => m.par_defaut) ?? modelesOm.value[0]
  return new Set(avenant.value ? [] : modele?.champs_obligatoires ?? [])
})
const requis = (champ: string) => (exiges.value.has(champ) ? ' *' : '')

const { chevauchements } = useChevauchements(() => ({
  agents: form.value.participants.map((p) => p.agent_id), date_depart: form.value.date_depart, date_retour: form.value.date_retour, demande_id: id.value,
}))

// ── Enregistrement ──
function saisie(): DemandeSaisie {
  const f = form.value
  const vide = <T,>(v: T) => (v === '' ? null : v)
  // L'avenant ne porte que sur les dates, le lieu et l'itinéraire : le reste vient de la mission.
  const reste = avenant.value ? { projet_id: null, centre_cout_id: null, vehicule_id: null, modele_om_id: null } : {}
  return {
    ...f, ...reste, autres_frais: Number(f.autres_frais) || 0,
    participants: f.participants.map((p) => ({ ...p, nb_jours: Number(p.nb_jours) || null, montant_transport: Number(p.montant_transport) || 0 })),
    etapes: f.etapes.map((e) => ({ ...e, activites: vide(e.activites), contact_nom: vide(e.contact_nom), contact_telephone: vide(e.contact_telephone) })),
    livrables: f.livrables.filter((l) => l.intitule.trim()).map((l) => ({ intitule: l.intitule.trim(), echeance: l.echeance || null })),
  }
}

async function enregistrer(envoyer: boolean) {
  enCours.value = envoyer ? 'envoyer' : 'enregistrer'
  erreurs.value = {}
  try {
    const neuve = id.value === null
    const d = await demandesService.enregistrer(id.value, saisie())
    reprendre(d)
    if (envoyer) {
      await demandesService.soumettre(d.id)
      toast.success('Demande envoyée.')
      await router.push(`/demandes/${d.id}`)
      return
    }
    toast.success('Brouillon enregistré.')
    if (neuve) await router.replace(`/demandes/${d.id}/modifier`)
  } catch (e) {
    erreurs.value = getValidationErrors(e)
    if (!Object.keys(erreurs.value).length) toast.error(getErrorMessage(e, 'Échec de l’enregistrement.'))
    window.scrollTo?.({ top: 0, behavior: 'smooth' })
  } finally {
    enCours.value = null
  }
}
const motifs = computed(() => [...new Set(Object.values(erreurs.value).flat())])
const LIEN_AJOUT = 'min-h-10 inline-flex items-center px-3 -ml-3 rounded-lg text-sm font-display font-semibold text-marque-600 hover:bg-marque-50'
const LIEN_RETRAIT = 'shrink-0 w-10 h-10 rounded-lg flex items-center justify-center text-gray-400 hover:text-red-600 hover:bg-red-50'
</script>

<template>
  <AppLayout :title="avenant ? 'Avenant à la mission' : id ? 'Modifier la demande' : 'Nouvelle demande de mission'" :subtitle="demande?.numero ?? 'Brouillon modifiable jusqu’à l’envoi'">
    <p v-if="loading" class="text-center text-sm text-gray-400 font-body py-10">Chargement…</p>
    <form v-else class="max-w-4xl mx-auto space-y-5" @submit.prevent="enregistrer(false)">
      <AppAlert v-if="motifs.length" type="error" role="alert">
        <p v-for="m in motifs" :key="m">{{ m }}</p>
      </AppAlert>
      <AppAlert v-if="demande?.statut === 'A_CORRIGER'" type="warning">
        À corriger : « {{ motifCorrection }} »
      </AppAlert>
      <AppAlert v-if="avenant" type="info">L’ordre signé reste en vigueur jusqu’à l’approbation de cet avenant, qui émettra une nouvelle version. Modifiez les dates, le lieu et l’itinéraire.</AppAlert>

      <AppCard>
        <h2 class="font-display font-bold text-gray-800 mb-4">La mission</h2>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
          <label v-if="avenant" class="sm:col-span-2 block"><span :class="ETIQUETTE">Motif de l’avenant *</span>
            <textarea v-model="form.motif" rows="2" maxlength="1000" :class="CHAMP" name="motif"></textarea>
          </label>
          <label class="sm:col-span-2 block"><span :class="ETIQUETTE">Objet *</span>
            <input v-model="form.objet" required maxlength="255" :disabled="avenant" :class="CHAMP" name="objet">
          </label>
          <label class="block"><span :class="ETIQUETTE">Destination *</span>
            <input v-model="form.destination" required maxlength="255" :class="CHAMP" name="destination">
          </label>
          <label class="block"><span :class="ETIQUETTE">Zone *</span>
            <select v-model="form.zone_code" required :class="CHAMP" name="zone_code">
              <option v-for="z in zones" :key="z.code" :value="z.code">{{ z.libelle_court || z.libelle }}</option>
            </select>
          </label>
          <label class="block"><span :class="ETIQUETTE">Départ *</span>
            <input v-model="form.date_depart" type="date" required :class="CHAMP" name="date_depart">
          </label>
          <label class="block"><span :class="ETIQUETTE">Retour *</span>
            <input v-model="form.date_retour" type="date" required :min="form.date_depart" :class="CHAMP" name="date_retour">
          </label>
          <template v-if="!avenant">
            <label class="sm:col-span-2 block"><span :class="ETIQUETTE">Contexte et justification{{ requis('contexte') }}</span>
              <textarea v-model="form.contexte" rows="3" maxlength="5000" :class="CHAMP" name="contexte"></textarea>
            </label>
            <label v-if="projets.length" class="block"><span :class="ETIQUETTE">Projet{{ requis('projet') }}</span>
              <select v-model="form.projet_id" :class="CHAMP"><option :value="null">Aucun</option><option v-for="p in projets" :key="p.id" :value="p.id">{{ p.libelle }}</option></select>
            </label>
            <label v-if="centres.length" class="block"><span :class="ETIQUETTE">Centre de coûts{{ requis('centre_cout') }}</span>
              <select v-model="form.centre_cout_id" :class="CHAMP"><option :value="null">Aucun</option><option v-for="c in centres" :key="c.id" :value="c.id">{{ c.code }} — {{ c.libelle }}</option></select>
            </label>
            <label class="block"><span :class="ETIQUETTE">Moyen de transport{{ requis('moyen_transport') }}</span>
              <input v-model="form.moyen_transport" maxlength="120" placeholder="Véhicule de service, bus, avion…" :class="CHAMP">
            </label>
            <label v-if="vehicules.length" class="block"><span :class="ETIQUETTE">Véhicule{{ requis('vehicule') }}</span>
              <select v-model="form.vehicule_id" :class="CHAMP"><option :value="null">Aucun</option><option v-for="v in vehicules" :key="v.id" :value="v.id">{{ v.libelle }} ({{ v.code }})</option></select>
            </label>
            <label v-if="modelesOm.length > 1" class="block"><span :class="ETIQUETTE">Modèle d’ordre de mission</span>
              <select v-model="form.modele_om_id" :class="CHAMP"><option :value="null">Modèle par défaut</option><option v-for="m in modelesOm" :key="m.id" :value="m.id">{{ m.nom }}</option></select>
            </label>
            <label class="block"><span :class="ETIQUETTE">Autres frais prévus {{ enDevise }}</span>
              <input v-model.number="form.autres_frais" type="number" min="0" :disabled="form.prise_en_charge_tiers" :class="CHAMP">
            </label>
            <label class="sm:col-span-2 min-h-10 flex items-center gap-2 text-sm font-body text-gray-700">
              <input v-model="form.prise_en_charge_tiers" type="checkbox" class="w-4 h-4 rounded border-gray-300 text-marque-500 focus:ring-marque-500">
              Mission prise en charge par un tiers (aucune indemnité versée)
            </label>
          </template>
        </div>
      </AppCard>

      <!-- `overflow-visible` : la liste de recherche dépasse de la carte. -->
      <AppCard class="!overflow-visible">
        <h2 class="font-display font-bold text-gray-800 mb-4">Personnes en mission *</h2>
        <AlerteChevauchement :alertes="chevauchements" class="mb-4" />
        <ul class="space-y-3">
          <li v-for="(p, i) in form.participants" :key="p.agent_id" class="border border-gray-200 rounded-xl p-4">
            <div class="flex items-start justify-between gap-3 mb-3">
              <p class="min-w-0 text-sm font-display font-semibold text-gray-800 break-words">{{ p.nom }} <span class="text-xs font-body font-normal text-gray-500">{{ p.matricule }}</span></p>
              <button v-if="!avenant" type="button" :class="LIEN_RETRAIT" class="-mt-2 -mr-2" :aria-label="`Retirer ${p.nom}`" @click="form.participants.splice(i, 1)">✕</button>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
              <label class="block"><span :class="ETIQUETTE">Rôle</span>
                <select v-model="p.role" :disabled="avenant" :class="CHAMP"><option value="PARTICIPANT">Participant</option><option value="CAV">Conducteur</option></select>
              </label>
              <label class="block"><span :class="ETIQUETTE">Prise en charge</span>
                <select v-model="p.type_prise_en_charge" :class="CHAMP"><option v-for="t in types" :key="t" :value="t">{{ typeLabel(t) }}</option></select>
              </label>
              <label class="block"><span :class="ETIQUETTE">Jours indemnisés</span>
                <input v-model.number="p.nb_jours" type="number" min="1" max="366" placeholder="Toute la durée" :class="CHAMP">
              </label>
              <label class="block"><span :class="ETIQUETTE">Transport {{ enDevise }}</span>
                <input v-model.number="p.montant_transport" type="number" min="0" :class="CHAMP">
              </label>
            </div>
          </li>
        </ul>
        <div v-if="!avenant" class="mt-3">
          <span :class="ETIQUETTE">Ajouter une personne</span>
          <AppCombobox :key="cleRecherche" :model-value="null" :fetcher="chercher" placeholder="Nom ou matricule…" @change="ajouterPersonne" />
        </div>
      </AppCard>

      <AppCard>
        <h2 class="font-display font-bold text-gray-800">Itinéraire{{ requis('activites') || requis('contact') }}</h2>
        <p class="text-xs text-gray-500 font-body mb-4">Une étape par lieu où la mission s’arrête.</p>
        <ol class="space-y-3">
          <li v-for="(e, i) in form.etapes" :key="i" class="border border-gray-200 rounded-xl p-4">
            <div class="flex items-center justify-between gap-3 mb-2">
              <p class="text-sm font-display font-semibold text-gray-800">Étape {{ i + 1 }}</p>
              <button type="button" :class="LIEN_RETRAIT" class="-mr-2" :aria-label="`Retirer l’étape ${i + 1}`" @click="form.etapes.splice(i, 1)">✕</button>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
              <label v-if="sites.length" class="sm:col-span-2 block"><span :class="ETIQUETTE">Site connu</span>
                <select :value="e.site_id ?? ''" :class="CHAMP" @change="choisirSite(i, ($event.target as HTMLSelectElement).value)"><option value="">Autre lieu</option><option v-for="s in sites" :key="s.id" :value="s.id">{{ s.libelle }}</option></select>
              </label>
              <label class="sm:col-span-2 block"><span :class="ETIQUETTE">Lieu *</span><input v-model="e.lieu" required maxlength="200" :class="CHAMP"></label>
              <label class="block"><span :class="ETIQUETTE">Arrivée *</span><input v-model="e.date_arrivee" type="date" required :min="form.date_depart" :max="form.date_retour" :class="CHAMP"></label>
              <label class="block"><span :class="ETIQUETTE">Départ *</span><input v-model="e.date_depart" type="date" required :min="e.date_arrivee" :max="form.date_retour" :class="CHAMP"></label>
              <label class="sm:col-span-2 block"><span :class="ETIQUETTE">Activités{{ requis('activites') }}</span><textarea v-model="e.activites" rows="2" maxlength="3000" :class="CHAMP"></textarea></label>
              <label class="block"><span :class="ETIQUETTE">Contact sur place{{ requis('contact') }}</span><input v-model="e.contact_nom" maxlength="150" :class="CHAMP"></label>
              <label class="block"><span :class="ETIQUETTE">Téléphone du contact</span><input v-model="e.contact_telephone" type="tel" maxlength="60" :class="CHAMP"></label>
            </div>
          </li>
        </ol>
        <button type="button" :class="LIEN_AJOUT" class="mt-2" data-test="ajouter-etape" @click="ajouterEtape">+ Ajouter une étape</button>
      </AppCard>

      <AppCard v-if="!avenant">
        <h2 class="font-display font-bold text-gray-800">Livrables attendus{{ requis('livrables') }}</h2>
        <p class="text-xs text-gray-500 font-body mb-4">Ce que la mission doit rapporter : compte rendu, relevé, liste de présence…</p>
        <ul class="space-y-3">
          <li v-for="(l, i) in form.livrables" :key="i" class="flex flex-wrap items-end gap-2 sm:gap-3">
            <label class="w-full sm:w-auto sm:flex-1 min-w-0 block"><span :class="ETIQUETTE">Intitulé</span><input v-model="l.intitule" maxlength="200" :class="CHAMP"></label>
            <label class="flex-1 sm:flex-none sm:w-40 block"><span :class="ETIQUETTE">Échéance</span><input v-model="l.echeance" type="date" :class="CHAMP" class="!px-2"></label>
            <button type="button" :class="LIEN_RETRAIT" :aria-label="`Retirer le livrable ${i + 1}`" @click="form.livrables.splice(i, 1)">✕</button>
          </li>
        </ul>
        <button type="button" :class="LIEN_AJOUT" class="mt-2" @click="form.livrables.push({ intitule: '', echeance: null })">+ Ajouter un livrable</button>
      </AppCard>

      <div class="flex flex-wrap justify-end gap-3">
        <AppButton type="button" variant="ghost" @click="router.push(id ? `/demandes/${id}` : '/demandes')">Fermer</AppButton>
        <AppButton type="submit" variant="outline" :loading="enCours === 'enregistrer'" :disabled="enCours !== null">Enregistrer le brouillon</AppButton>
        <AppButton type="button" :loading="enCours === 'envoyer'" :disabled="enCours !== null" data-test="envoyer" @click="($event.currentTarget as HTMLButtonElement).form!.reportValidity() && enregistrer(true)">Envoyer la demande</AppButton>
      </div>
    </form>
  </AppLayout>
</template>
