<script setup lang="ts">
/**
 * Aperçu d'une preuve de mission (PDF ou photo), servi par l'API avec le jeton
 * du compte : chargé en Blob, affiché via une URL locale, imprimable tel quel.
 */
import { onBeforeUnmount, ref, watch } from 'vue'
import { preuvesService } from '@/services/preuves'
import { getErrorMessage } from '@/composables/useApi'

const props = defineProps<{ preuveId: number; mime: string; nom: string; hauteur?: string }>()

const url = ref<string | null>(null)
const erreur = ref('')

function liberer() {
  if (url.value) URL.revokeObjectURL(url.value)
  url.value = null
}

async function charger() {
  liberer()
  erreur.value = ''
  try {
    url.value = URL.createObjectURL(await preuvesService.fichier(props.preuveId))
  } catch (e) {
    erreur.value = getErrorMessage(e, 'Fichier indisponible.')
  }
}

function ouvrir() {
  if (url.value) window.open(url.value, '_blank', 'noopener')
}

/** Imprime le seul fichier, dans un cadre caché (la page reste en place). */
function imprimer() {
  if (!url.value) return
  const cadre = document.createElement('iframe')
  cadre.style.cssText = 'position:fixed;right:0;bottom:0;width:0;height:0;border:0'
  cadre.src = props.mime.startsWith('image/')
    ? 'about:blank'
    : url.value
  document.body.appendChild(cadre)
  cadre.onload = () => {
    if (props.mime.startsWith('image/') && cadre.contentDocument) {
      cadre.contentDocument.body.innerHTML = `<img src="${url.value}" style="max-width:100%">`
      const img = cadre.contentDocument.querySelector('img')
      img?.addEventListener('load', () => cadre.contentWindow?.print())
    } else {
      cadre.contentWindow?.print()
    }
    setTimeout(() => cadre.remove(), 60_000)
  }
}

watch(() => props.preuveId, charger, { immediate: true })
onBeforeUnmount(liberer)

defineExpose({ imprimer, ouvrir })
</script>

<template>
  <div class="bg-gray-100 rounded-2xl overflow-hidden flex flex-col">
    <div class="flex items-center justify-between gap-3 px-4 py-2.5 bg-white border-b border-gray-100">
      <span class="text-sm font-body text-gray-700 truncate">{{ nom }}</span>
      <div class="flex items-center gap-2 shrink-0">
        <button class="min-h-10 lg:min-h-0 px-3 py-1.5 rounded-lg text-xs font-display font-semibold text-gray-600 hover:bg-gray-100" :disabled="!url" @click="ouvrir">Ouvrir</button>
        <button class="min-h-10 lg:min-h-0 px-3 py-1.5 rounded-lg text-xs font-display font-semibold text-marque-600 hover:bg-marque-50 inline-flex items-center gap-1.5" :disabled="!url" @click="imprimer">
          <svg class="w-3.5 h-3.5" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect width="12" height="8" x="6" y="14"/></svg>
          Imprimer
        </button>
      </div>
    </div>
    <div class="flex-1 flex items-center justify-center" :style="{ minHeight: hauteur ?? '520px' }">
      <p v-if="erreur" class="text-sm text-red-600 p-6">{{ erreur }}</p>
      <p v-else-if="!url" class="text-sm text-gray-400 p-6">Chargement du fichier…</p>
      <img v-else-if="mime.startsWith('image/')" :src="url" :alt="nom" class="max-w-full max-h-[70vh] object-contain">
      <iframe v-else :src="url" :title="nom" class="w-full border-0" :style="{ height: hauteur ?? '520px' }"></iframe>
    </div>
  </div>
</template>
