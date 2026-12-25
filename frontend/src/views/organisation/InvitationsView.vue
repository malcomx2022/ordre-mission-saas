<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import AppLayout from '@/components/shared/AppLayout.vue'
import AppCard from '@/components/shared/AppCard.vue'
import AppBadge from '@/components/shared/AppBadge.vue'
import AppButton from '@/components/shared/AppButton.vue'
import AppCombobox from '@/components/shared/AppCombobox.vue'
import { agentsService, organisationService, rolesService } from '@/services'
import { getErrorMessage, getValidationErrors } from '@/composables/useApi'
import { useAuth } from '@/composables/useAuth'
import { useToast } from '@/composables/useToast'
import { PROFILS } from '@/utils/roles'
import { CHAMP, ETIQUETTE, dateFr } from '@/utils/mission'
import type { Invitation } from '@/types'

const toast = useToast()
const { can, isSuperAdmin } = useAuth()
const invitations = ref<Invitation[]>([])
const loading = ref(true)
const enCours = ref(false)
const erreurs = ref<Record<string, string[]>>({})
const vierge = () => ({ email: '', role: 'MISSIONNAIRE', agent_id: null as number | null })
const form = ref(vierge())
const cle = ref(0)
const profils = ref<{ value: string; label: string }[]>(PROFILS)
const proposes = computed(() => profils.value.filter((p) => p.value !== 'SUPER_ADMIN' || isSuperAdmin()))
const description = computed(() => PROFILS.find((p) => p.value === form.value.role)?.desc)

const ETATS = { EN_ATTENTE: ['En attente', 'info'], ACCEPTEE: ['Acceptée', 'success'], REVOQUEE: ['Révoquée', 'neutral'], EXPIREE: ['Expirée', 'warning'] } as const

async function charger() {
  try {
    invitations.value = await organisationService.invitations()
  } catch (e) {
    toast.error(getErrorMessage(e, 'Impossible de charger les invitations.'))
  } finally {
    loading.value = false
  }
}
onMounted(async () => {
  void charger()
  try {
    // Profils personnalisés de l'organisation compris.
    profils.value = (await rolesService.matrice()).profils.map((p) => ({ value: p.cle, label: p.libelle }))
  } catch { /* catalogue d'origine conservé */ }
})

async function agir(action: () => Promise<void>, message: string) {
  enCours.value = true
  erreurs.value = {}
  try {
    await action()
    toast.success(message)
    await charger()
    return true
  } catch (e) {
    erreurs.value = getValidationErrors(e)
    if (!Object.keys(erreurs.value).length) toast.error(getErrorMessage(e))
    return false
  } finally {
    enCours.value = false
  }
}
async function inviter() {
  if (await agir(() => organisationService.inviter({ ...form.value, email: form.value.email.trim() }), 'Invitation envoyée.')) {
    form.value = vierge()
    cle.value++
  }
}
const chercher = async (q: string) => (await agentsService.search(q)).map((a) => ({ value: a.id, label: `${a.nom} ${a.prenoms}`, hint: a.matricule }))
</script>

<template>
  <AppLayout title="Invitations" subtitle="Chaque personne choisit elle-même son mot de passe">
    <div class="max-w-5xl mx-auto space-y-5">
      <AppCard class="!overflow-visible">
        <h2 class="font-display font-bold text-gray-800 mb-4">Inviter une personne</h2>
        <form class="grid grid-cols-1 sm:grid-cols-2 gap-4" @submit.prevent="inviter">
          <label class="block"><span :class="ETIQUETTE">Adresse e-mail *</span><input v-model="form.email" type="email" required maxlength="255" name="email" :class="CHAMP"><span v-if="erreurs.email" class="text-[11px] text-red-600">{{ erreurs.email[0] }}</span></label>
          <label class="block"><span :class="ETIQUETTE">Profil *</span><select v-model="form.role" required name="role" :class="CHAMP"><option v-for="p in proposes" :key="p.value" :value="p.value">{{ p.label }}</option></select>
            <span v-if="erreurs.role" class="text-[11px] text-red-600">{{ erreurs.role[0] }}</span><span v-else-if="description" class="text-[11px] text-gray-500">{{ description }}</span></label>
          <div v-if="can('personnel.consulter')" class="sm:col-span-2"><span :class="ETIQUETTE">Sa fiche du personnel</span>
            <AppCombobox :key="cle" v-model="(form.agent_id as number | null)" :fetcher="chercher" placeholder="Nom ou matricule…" />
            <span v-if="erreurs.agent_id" class="text-[11px] text-red-600">{{ erreurs.agent_id[0] }}</span><span v-else class="text-[11px] text-gray-500">Nécessaire pour partir en mission : le carnet et le responsable hiérarchique en dépendent.</span></div>
          <div class="sm:col-span-2 flex justify-end"><AppButton type="submit" :loading="enCours">Envoyer l’invitation</AppButton></div>
        </form>
      </AppCard>
      <AppCard>
        <h2 class="font-display font-bold text-gray-800 mb-3">Invitations envoyées</h2>
        <p v-if="loading" class="text-sm text-gray-400 font-body">Chargement…</p>
        <p v-else-if="!invitations.length" class="text-sm text-gray-500 font-body">Aucune invitation pour le moment.</p>
        <ul v-else class="divide-y divide-gray-100">
          <li v-for="i in invitations" :key="i.id" class="py-3 flex flex-wrap items-center justify-between gap-2 text-sm font-body">
            <div class="min-w-0"><p class="text-gray-800 break-all">{{ i.email }}</p><p class="text-xs text-gray-500 break-words">{{ i.role_libelle }} · par {{ i.invitee_par }} le {{ dateFr(i.created_at) }}<template v-if="i.etat === 'EN_ATTENTE'"> · expire le {{ dateFr(i.expire_le) }}</template></p></div>
            <div class="flex items-center gap-2"><AppBadge :variant="ETATS[i.etat][1]">{{ ETATS[i.etat][0] }}</AppBadge>
              <button v-if="i.etat === 'EN_ATTENTE'" type="button" class="min-h-10 px-3 rounded-lg text-sm font-display font-semibold text-red-600 hover:bg-red-50" :disabled="enCours" @click="agir(() => organisationService.revoquerInvitation(i.id), 'Invitation révoquée.')">Révoquer</button></div>
          </li>
        </ul>
      </AppCard>
    </div>
  </AppLayout>
</template>
