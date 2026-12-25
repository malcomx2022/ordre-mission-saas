<script setup lang="ts">
import AppAlert from '@/components/shared/AppAlert.vue'
import { copieDu, enLigne } from '@/composables/useConnexion'
</script>

<template>
  <AppAlert v-if="!enLigne" type="warning" role="status" data-test="hors-connexion">
    Hors connexion : vous voyez la copie gardée sur cet appareil<template v-if="copieDu">, du {{ new Date(copieDu).toLocaleString('fr-FR', { dateStyle: 'short', timeStyle: 'short' }) }}</template>.
    Signaler un passage ou envoyer un rapport demande un réseau.
  </AppAlert>
</template>
