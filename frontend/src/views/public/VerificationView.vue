<script setup lang="ts">
/** Contrôle d'un ordre par son QR code, sans compte : l'authenticité, jamais les personnes ni les montants. */
import { onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import PagePublique from '@/components/shared/PagePublique.vue'
import ChoixLangue from '@/components/shared/ChoixLangue.vue'
import AppAlert from '@/components/shared/AppAlert.vue'
import { inscriptionService } from '@/services/inscription'
import { getErrorMessage } from '@/composables/useApi'
import { t } from '@/utils/langue'
import type { Verification } from '@/types'

const { organisation, code } = useRoute().params as { organisation: string; code: string }
const v = ref<Verification | null>(null)
const echec = ref('')

const ETATS: Record<Verification['etat'], { titre: string; texte: string; type: 'success' | 'warning' | 'error' | 'info' }> = {
  VALIDE: { titre: 'Ordre authentique, en vigueur', texte: 'Comparez la référence et les dates avec le document présenté.', type: 'success' },
  TERMINE: { titre: 'Ordre authentique, mission terminée', texte: 'La période de la mission est passée.', type: 'info' },
  REMPLACE: { titre: 'Version remplacée', texte: 'Une version plus récente existe : demandez-la au porteur.', type: 'warning' },
  REVOQUE: { titre: 'Ordre révoqué', texte: 'La mission a été annulée : ce document ne vaut plus rien.', type: 'error' },
  NON_CONFORME: { titre: 'Document non conforme', texte: 'Son contenu ne correspond plus à son sceau. Contactez l’organisation.', type: 'error' },
}

onMounted(async () => {
  try {
    v.value = await inscriptionService.verifier(organisation, code)
  } catch (e) {
    echec.value = (e as { response?: { status?: number } }).response?.status === 404
      ? 'Aucun ordre ne correspond à ce code : ce document n’a pas été émis par ce service.'
      : getErrorMessage(e, 'La vérification n’a pas pu se faire. Réessayez.')
  }
})
</script>

<template>
  <PagePublique :titre="t('Vérification d’un ordre de mission')">
    <ChoixLangue />
    <AppAlert v-if="echec" type="error" role="alert">{{ t(echec) }}</AppAlert>
    <p v-else-if="!v" class="text-sm font-body text-gray-500">{{ t('Vérification…') }}</p>
    <template v-else>
      <AppAlert :type="ETATS[v.etat].type" role="status"><p class="font-display font-bold text-base">{{ t(ETATS[v.etat].titre) }}</p><p>{{ t(ETATS[v.etat].texte) }}</p></AppAlert>
      <dl class="mt-5 grid grid-cols-1 gap-3 text-sm font-body [&_dt]:text-[11px] [&_dt]:text-gray-500 [&_dd]:text-gray-800 [&_dd]:break-words">
        <div><dt>{{ t('Organisation') }}</dt><dd>{{ v.organisation }}</dd></div>
        <div><dt>{{ t('Référence') }}</dt><dd class="font-semibold">{{ v.reference }} ({{ t('version') }} {{ v.version }})</dd></div>
        <div><dt>{{ t('Période') }}</dt><dd>{{ t('du {du} au {au}', { du: v.du, au: v.au }) }}</dd></div>
        <div><dt>{{ t('Émis le') }}</dt><dd>{{ v.emis_le }}</dd></div>
        <div v-if="v.retire_le"><dt>{{ t('Retiré le') }}</dt><dd>{{ v.retire_le }}</dd></div>
      </dl>
    </template>
  </PagePublique>
</template>
