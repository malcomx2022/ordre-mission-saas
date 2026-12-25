import { createApp } from 'vue'
import { createPinia } from 'pinia'

import App from './App.vue'
import router from './router'
import { vPermission } from './directives/permission'
import './composables/useInstallation'
import '@fontsource-variable/sora/wght.css'
import '@fontsource-variable/dm-sans/opsz.css'
import './assets/globals.css'

const app = createApp(App)

app.use(createPinia())
app.use(router)
app.directive('permission', vPermission)

/*
 * Après un déploiement, un onglet resté ouvert réclame des fragments (chunks) dont
 * le nom haché n'existe plus : la navigation vers un écran chargé à la demande
 * échouerait sans message. On recharge alors la page une fois, pour prendre la
 * nouvelle version (le drapeau de session évite une boucle si le fichier manque
 * vraiment). Revue du 07/12/2026.
 */
window.addEventListener('vite:preloadError', (event) => {
  const cle = 'app:rechargement-version'
  try {
    if (sessionStorage.getItem(cle)) return
    sessionStorage.setItem(cle, '1')
  } catch {
    // Stockage indisponible : on recharge quand même.
  }
  event.preventDefault()
  window.location.reload()
})
// Une navigation réussie lève le drapeau : un prochain déploiement pourra recharger.
router.afterEach(() => {
  try { sessionStorage.removeItem('app:rechargement-version') } catch { /* ignoré */ }
})

// Application installable et carnet hors connexion (public/sw.js). Pas en développement :
// une page servie depuis la copie masquerait les modifications.
if (import.meta.env.PROD && 'serviceWorker' in navigator) {
  window.addEventListener('load', () => { navigator.serviceWorker.register('/sw.js').catch(() => {}) })
}

app.mount('#app')
