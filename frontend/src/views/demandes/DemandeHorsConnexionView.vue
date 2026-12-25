<script setup lang="ts">
/** L'essentiel d'une demande, sans réseau. Ni barème, ni montant, ni liste du personnel : ils ne sont pas sur l'appareil. */
import { ref } from 'vue'
import { useRouter } from 'vue-router'
import AppLayout from '@/components/shared/AppLayout.vue'
import AppAlert from '@/components/shared/AppAlert.vue'
import AppButton from '@/components/shared/AppButton.vue'
import AppCard from '@/components/shared/AppCard.vue'
import { useActions } from '@/composables/useActions'
import { deposer, transmettre } from '@/composables/useSaisies'
import { CHAMP, ETIQUETTE } from '@/utils/mission'

const router = useRouter()
const { enCours, agir } = useActions()
const form = ref({ objet: '', destination: '', date_depart: '', date_retour: '', contexte: '', moyen_transport: '' })

async function garder() {
  const f = form.value
  const ok = await agir('garder', () => deposer({
    type: 'demande', mission: null, titre: f.objet.trim(),
    donnees: { objet: f.objet.trim(), destination: f.destination.trim(), date_depart: f.date_depart, date_retour: f.date_retour, contexte: f.contexte.trim() || null, moyen_transport: f.moyen_transport.trim() || null },
  }), 'Brouillon gardé sur cet appareil.')
  if (!ok) return
  void transmettre()
  await router.push('/carnet')
}
</script>

<template>
  <AppLayout title="Préparer une demande" subtitle="Sans réseau">
    <form class="max-w-3xl mx-auto space-y-5" @submit.prevent="garder">
      <AppAlert type="info">Notez l’essentiel. Au retour du réseau, un brouillon sera créé : vous y ajouterez l’équipe, l’itinéraire et les frais avant de l’envoyer.</AppAlert>
      <AppCard>
        <div class="space-y-4">
          <label class="block"><span :class="ETIQUETTE">Objet de la mission *</span><input v-model="form.objet" required maxlength="255" name="objet" :class="CHAMP"></label>
          <label class="block"><span :class="ETIQUETTE">Destination *</span><input v-model="form.destination" required maxlength="255" name="destination" :class="CHAMP"></label>
          <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <label class="block"><span :class="ETIQUETTE">Départ *</span><input v-model="form.date_depart" type="date" required name="date_depart" :class="CHAMP"></label>
            <label class="block"><span :class="ETIQUETTE">Retour *</span><input v-model="form.date_retour" type="date" required :min="form.date_depart || undefined" name="date_retour" :class="CHAMP"></label>
          </div>
          <label class="block"><span :class="ETIQUETTE">Moyen de transport</span><input v-model="form.moyen_transport" maxlength="120" name="moyen_transport" :class="CHAMP"></label>
          <label class="block"><span :class="ETIQUETTE">Contexte</span><textarea v-model="form.contexte" rows="4" maxlength="5000" name="contexte" :class="CHAMP"></textarea></label>
        </div>
      </AppCard>
      <div class="flex flex-wrap justify-end gap-3">
        <AppButton type="button" variant="ghost" @click="router.push('/carnet')">Annuler</AppButton>
        <AppButton type="submit" :loading="enCours === 'garder'">Garder ce brouillon</AppButton>
      </div>
    </form>
  </AppLayout>
</template>
