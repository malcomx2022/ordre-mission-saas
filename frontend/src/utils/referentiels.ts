import { computed, shallowRef } from 'vue'

/** Entrée d'une liste de référence de l'organisation. */
export interface Reference {
  id: number
  code: string
  libelle: string
  libelle_court?: string | null
  actif?: boolean
  rang?: number
}
export interface CategorieRef extends Reference { indice_min?: number | null; salaire_min?: number | null }
export interface ZoneRef extends Reference { portee: 'INTERIEUR' | 'EXTERIEUR'; mots_cles?: string[]; jumelle?: string | null }
export interface TypeRef extends Reference { portee: 'INTERIEUR' | 'EXTERIEUR' | 'TOUTES' }
export interface ProjetRef extends Reference { bailleur_id?: number | null; budget?: number | null; date_debut?: string | null; date_fin?: string | null }
/** Règles d'un financeur : ce qu'il prend en charge et ce qu'il exige. */
export interface BailleurRef extends Reference { natures: string[]; pieces: string[]; indemnites: boolean; justificatif_obligatoire: boolean; consignes?: string | null }
export interface SiteRef extends Reference { adresse?: string | null; contact_nom?: string | null; contact_telephone?: string | null }
export interface VehiculeRef extends Reference { places?: number | null }
export interface ModeleOmRef { id: number; nom: string; par_defaut: boolean; champs_obligatoires: string[] }

export interface Referentiels {
  categories: CategorieRef[]
  zones: ZoneRef[]
  types: TypeRef[]
  centres: Reference[]
  projets: ProjetRef[]
  bailleurs: BailleurRef[]
  sites: SiteRef[]
  vehicules: VehiculeRef[]
  modeles_om: ModeleOmRef[]
  /** La catégorie d'un agent se déduit-elle de son indice ou de son salaire ? */
  categorie_par_seuils: boolean
}

const VIDES: Referentiels = {
  categories: [], zones: [], types: [], centres: [], projets: [], bailleurs: [], sites: [], vehicules: [], modeles_om: [],
  categorie_par_seuils: false,
}

/** Listes de l'organisation connectée : chacune a ses catégories, ses zones et ses prises en charge. */
export const referentiels = shallowRef<Referentiels>(VIDES)

export function definirReferentiels(r: Partial<Referentiels>): void {
  referentiels.value = { ...VIDES, ...r }
}

function libelle(liste: Reference[], code?: string | null): string {
  if (!code) return '—'
  const entree = liste.find((e) => e.code === code)
  return entree?.libelle_court || entree?.libelle || code
}

/** Libellés lisibles ; un code inconnu (entrée désactivée, journal) est rendu tel quel. */
export const categorieLabel = (code?: string | null) => libelle(referentiels.value.categories, code)
export const zoneLabel = (code?: string | null) => libelle(referentiels.value.zones, code)
export const typeLabel = (code?: string | null) => libelle(referentiels.value.types, code)

/** Prises en charge admises dans une zone. */
export function typesPourZone(code?: string | null): string[] {
  const zone = referentiels.value.zones.find((z) => z.code === code)
  return zone ? referentiels.value.types.filter((t) => t.portee === 'TOUTES' || t.portee === zone.portee).map((t) => t.code) : []
}

/** Zone proposée par défaut : la première zone intérieure. */
export function zoneParDefaut(): string {
  const { zones } = referentiels.value
  return (zones.find((z) => z.portee === 'INTERIEUR') ?? zones[0])?.code ?? ''
}

export function useReferentiels() {
  const liste = <K extends keyof Referentiels>(cle: K) => computed(() => referentiels.value[cle])
  return {
    referentiels,
    categories: liste('categories'),
    zones: liste('zones'),
    types: liste('types'),
    centres: liste('centres'),
    projets: liste('projets'),
    sites: liste('sites'),
    vehicules: liste('vehicules'),
    modelesOm: liste('modeles_om'),
    parSeuils: liste('categorie_par_seuils'),
    categorieLabel, zoneLabel, typeLabel, typesPourZone,
  }
}
