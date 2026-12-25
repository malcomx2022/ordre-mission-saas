/**
 * Couleur de l'organisation → nuances `marque-50…950` (variables CSS lues par
 * tailwind.config.js). Les écrans n'emploient que ces nuances : changer de couleur
 * ne demande donc ni reconstruction ni feuille de style par organisation.
 */
export const COULEUR_DEFAUT = '#1F5F8B' // miroir de App\Models\Organisation::COULEUR

type Rvb = [number, number, number]

/** Part de blanc (clair) ou de noir (foncé) mêlée à la couleur, par nuance. */
const NUANCES: Record<number, { avec: Rvb; part: number }> = {
  50: { avec: [255, 255, 255], part: 0.93 },
  100: { avec: [255, 255, 255], part: 0.82 },
  200: { avec: [255, 255, 255], part: 0.62 },
  300: { avec: [255, 255, 255], part: 0.42 },
  400: { avec: [255, 255, 255], part: 0.2 },
  500: { avec: [0, 0, 0], part: 0 },
  600: { avec: [0, 0, 0], part: 0.12 },
  700: { avec: [0, 0, 0], part: 0.28 },
  800: { avec: [0, 0, 0], part: 0.45 },
  900: { avec: [0, 0, 0], part: 0.62 },
  950: { avec: [0, 0, 0], part: 0.74 },
}

function versRvb(hex: string): Rvb {
  return [1, 3, 5].map((i) => parseInt(hex.slice(i, i + 2), 16)) as Rvb
}

function meler(c: Rvb, avec: Rvb, part: number): Rvb {
  return c.map((v, i) => Math.round(v * (1 - part) + avec[i]! * part)) as Rvb
}

/** Contraste WCAG d'un texte blanc posé sur la couleur. */
export function contrasteBlanc(c: Rvb): number {
  const [r, v, b] = c.map((x) => {
    const s = x / 255
    return s <= 0.04045 ? s / 12.92 : ((s + 0.055) / 1.055) ** 2.4
  }) as Rvb
  return 1.05 / (0.2126 * r + 0.7152 * v + 0.0722 * b + 0.05)
}

/**
 * Nuances d'une couleur. Une couleur trop claire est assombrie jusqu'à ce que le
 * texte blanc des boutons reste lisible (4,5:1), quelle que soit celle choisie.
 */
export function nuances(hex: string | null | undefined): Record<number, Rvb> {
  let base = versRvb(/^#[0-9A-Fa-f]{6}$/.test(hex ?? '') ? hex! : COULEUR_DEFAUT)
  while (contrasteBlanc(base) < 4.5) base = meler(base, [0, 0, 0], 0.05)
  return Object.fromEntries(Object.entries(NUANCES).map(([n, { avec, part }]) => [n, meler(base, avec, part)]))
}

export function appliquerTheme(hex: string | null | undefined): void {
  const palette = nuances(hex)
  const racine = document.documentElement
  for (const [n, rvb] of Object.entries(palette)) racine.style.setProperty(`--marque-${n}`, rvb.join(' '))
  document.querySelector('meta[name="theme-color"]')?.setAttribute('content', `rgb(${palette[500]!.join(', ')})`)
}

/** Couleur d'une nuance pour un canevas (graphiques), qui ne lit pas les variables CSS. */
export function couleurMarque(nuance = 500): string {
  const valeur = getComputedStyle(document.documentElement).getPropertyValue(`--marque-${nuance}`).trim()
  return valeur ? `rgb(${valeur.split(/\s+/).join(', ')})` : COULEUR_DEFAUT
}
