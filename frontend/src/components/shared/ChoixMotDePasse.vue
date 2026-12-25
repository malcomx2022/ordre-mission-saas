<script setup lang="ts">
import { computed } from 'vue'
import { CHAMP, ETIQUETTE } from '@/utils/mission'

const motDePasse = defineModel<string>('motDePasse', { required: true })
const confirmation = defineModel<string>('confirmation', { required: true })
defineProps<{ erreur?: string }>()

/** Mêmes exigences que le serveur (Password::defaults). */
const regles = computed(() => [
  { label: '12 caractères au moins', ok: motDePasse.value.length >= 12 },
  { label: 'Une majuscule et une minuscule', ok: /\p{Lu}/u.test(motDePasse.value) && /\p{Ll}/u.test(motDePasse.value) },
  { label: 'Un chiffre et un symbole', ok: /\d/.test(motDePasse.value) && /[^\p{L}\p{N}]/u.test(motDePasse.value) },
])
const valide = computed(() => regles.value.every((r) => r.ok) && motDePasse.value === confirmation.value)
defineExpose({ valide })
</script>

<template>
  <div class="space-y-4">
    <label class="block"><span :class="ETIQUETTE">Mot de passe *</span><input v-model="motDePasse" type="password" autocomplete="new-password" required name="password" :class="CHAMP"></label>
    <ul class="text-[11px] font-body space-y-0.5"><li v-for="r in regles" :key="r.label" :class="r.ok ? 'text-green-700' : 'text-gray-500'">{{ r.ok ? '✓' : '○' }} {{ r.label }}</li></ul>
    <label class="block"><span :class="ETIQUETTE">Confirmez le mot de passe *</span><input v-model="confirmation" type="password" autocomplete="new-password" required name="password_confirmation" :class="CHAMP">
      <span v-if="confirmation && confirmation !== motDePasse" class="text-[11px] text-red-600">Les deux mots de passe diffèrent.</span></label>
    <p v-if="erreur" class="text-[11px] text-red-600" role="alert">{{ erreur }}</p>
  </div>
</template>
