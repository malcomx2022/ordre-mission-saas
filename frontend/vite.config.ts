import { createHash } from 'node:crypto'
import { readFileSync, writeFileSync } from 'node:fs'
import { fileURLToPath, URL } from 'node:url'

import { defineConfig, type Plugin } from 'vite'
import vue from '@vitejs/plugin-vue'
import vueDevTools from 'vite-plugin-vue-devtools'

/** Écrans utilisables sans réseau : eux seuls sont enregistrés d'avance (les données mobiles coûtent). */
const HORS_CONNEXION = ['CarnetListView.vue', 'CarnetDetailView.vue', 'DemandeHorsConnexionView.vue']
const FICHIERS_FIXES = ['/', '/runtime-config.js', '/site.webmanifest', '/icone.svg', '/icone-192.png']

/** Renseigne dans dist/sw.js la version compilée et les fichiers de la coquille. */
function serviceWorker(): Plugin {
  let fichiers: string[] = []
  let sortie = 'dist'
  return {
    name: 'service-worker',
    apply: 'build',
    writeBundle(options, bundle) {
      sortie = options.dir ?? sortie
      const vus = new Set<string>()
      const suivre = (nom: string) => {
        const f = bundle[nom]
        if (!f || f.type !== 'chunk' || vus.has(nom)) return
        vus.add(nom)
        const meta = (f as { viteMetadata?: { importedCss: Set<string>; importedAssets: Set<string> } }).viteMetadata
        meta?.importedCss.forEach((a) => vus.add(a))
        f.imports.forEach(suivre)
      }
      for (const [nom, f] of Object.entries(bundle)) {
        if (f.type === 'chunk' && (f.isEntry || HORS_CONNEXION.some((v) => f.facadeModuleId?.endsWith(v)))) suivre(nom)
      }
      // Polices : jeu latin seulement.
      for (const nom of Object.keys(bundle)) if (/-latin-(wght|opsz)-normal-.*\.woff2$/.test(nom)) vus.add(nom)
      fichiers = [...FICHIERS_FIXES, ...[...vus].sort().map((n) => `/${n}`)]
    },
    closeBundle() {
      if (!fichiers.length) return
      const chemin = `${sortie}/sw.js`
      const source = readFileSync(chemin, 'utf8')
      const version = createHash('sha256').update(source + fichiers.join() + readFileSync(`${sortie}/index.html`, 'utf8')).digest('hex').slice(0, 12)
      writeFileSync(chemin, source
        .replace("const VERSION = 'dev'", `const VERSION = '${version}'`)
        .replace("const COQUILLE = ['/']", `const COQUILLE = ${JSON.stringify(fichiers)}`))
    },
  }
}

// https://vite.dev/config/
export default defineConfig({
  plugins: [
    vue(),
    vueDevTools(),
    serviceWorker(),
  ],
  resolve: {
    alias: {
      '@': fileURLToPath(new URL('./src', import.meta.url))
    },
  },
})
