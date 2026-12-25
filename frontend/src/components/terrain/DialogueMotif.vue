<script setup lang="ts">
/** Une décision et sa raison écrite. */
import { ref, watch } from 'vue'
import AppButton from '@/components/shared/AppButton.vue'
import AppModal from '@/components/shared/AppModal.vue'
import { CHAMP, ETIQUETTE } from '@/utils/mission'

const props = defineProps<{ show: boolean; titre: string; question: string; action: string; danger?: boolean; min?: number; facultatif?: boolean; enCours?: boolean; erreurs?: Record<string, string[]> }>()
const emit = defineEmits<{ close: []; envoyer: [motif: string] }>()
const motif = ref('')
watch(() => props.show, (oui) => { if (oui) motif.value = '' })
</script>

<template>
  <AppModal :show="show" :title="titre" size="sm" @close="emit('close')">
    <form id="form-motif" class="space-y-3" @submit.prevent="emit('envoyer', motif.trim())">
      <slot />
      <label class="block"><span :class="ETIQUETTE">{{ question }}{{ facultatif ? '' : ' *' }}</span><textarea v-model="motif" :required="!facultatif" :minlength="facultatif ? undefined : (min ?? 5)" maxlength="1000" rows="3" :class="CHAMP" name="motif"></textarea></label>
      <div v-if="erreurs && Object.keys(erreurs).length" class="text-sm text-red-700 font-body" role="alert"><p v-for="m in Object.values(erreurs).flat()" :key="m">{{ m }}</p></div>
    </form>
    <template #footer>
      <AppButton type="button" variant="ghost" @click="emit('close')">Annuler</AppButton>
      <AppButton type="submit" form="form-motif" :variant="danger ? 'danger' : 'primary'" :loading="enCours">{{ action }}</AppButton>
    </template>
  </AppModal>
</template>
