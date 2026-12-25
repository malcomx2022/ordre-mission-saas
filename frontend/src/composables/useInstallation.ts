import { computed, ref, shallowRef } from 'vue'

interface InvitationInstallation extends Event {
  prompt(): Promise<void>
  userChoice: Promise<{ outcome: 'accepted' | 'dismissed' }>
}

// Chrome et Edge émettent cet événement une seule fois, souvent avant le premier écran :
// ce module est chargé dès main.ts.
const invitation = shallowRef<InvitationInstallation | null>(null)
const autonome = typeof window !== 'undefined'
  && (window.matchMedia?.('(display-mode: standalone)').matches || (navigator as { standalone?: boolean }).standalone === true)
const installee = ref(!!autonome)
/** iPhone et iPad (qui se présente comme un Mac tactile) : aucune installation par bouton. */
const ios = typeof navigator !== 'undefined'
  && (/iPhone|iPad|iPod/.test(navigator.userAgent) || (/Macintosh/.test(navigator.userAgent) && navigator.maxTouchPoints > 1))

if (typeof window !== 'undefined') {
  window.addEventListener('beforeinstallprompt', (e) => {
    e.preventDefault()
    invitation.value = e as InvitationInstallation
  })
  window.addEventListener('appinstalled', () => { installee.value = true; invitation.value = null })
}

export function useInstallation() {
  async function installer() {
    const e = invitation.value
    if (!e) return
    invitation.value = null // une invitation ne sert qu'une fois
    await e.prompt()
  }
  return { installer, ios, proposable: computed(() => !installee.value && (!!invitation.value || ios)) }
}
