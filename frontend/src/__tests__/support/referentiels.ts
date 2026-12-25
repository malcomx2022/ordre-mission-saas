import { beforeEach } from 'vitest'
import { pays } from '../../composables/usePays'
import { BENIN } from '../../../e2e/donnees-pays'
import { definirReferentiels } from '../../utils/referentiels'

/** Référentiels du modèle « Administration béninoise », chargés avant chaque test. */
export const REFERENTIELS = {
  categorie_par_seuils: true,
  categories: [
    { id: 1, code: 'INDICE_SUP_800', libelle: 'Indice ≥ 800', indice_min: 800, salaire_min: 372000 },
    { id: 2, code: 'INDICE_400_799', libelle: 'Indice 400-799', indice_min: 400, salaire_min: 186000 },
    { id: 3, code: 'INDICE_INF_400', libelle: 'Indice < 400', indice_min: 0, salaire_min: 0 },
  ],
  zones: [
    { id: 1, code: 'INTERIEUR', libelle: 'Intérieur (Bénin)', portee: 'INTERIEUR' as const },
    { id: 2, code: 'EXT_ZONE_I', libelle: 'Extérieur — Zone I', portee: 'EXTERIEUR' as const },
    { id: 3, code: 'EXT_ZONE_II', libelle: 'Extérieur — Zone II', portee: 'EXTERIEUR' as const, jumelle: 'EXT_ZONE_III' },
    { id: 4, code: 'EXT_ZONE_III', libelle: 'Extérieur — Zone III', portee: 'EXTERIEUR' as const, jumelle: 'EXT_ZONE_II' },
  ],
  centres: [], projets: [], bailleurs: [], sites: [], vehicules: [], modeles_om: [],
  types: [
    { id: 1, code: 'UN_REPAS', libelle: 'Un repas', portee: 'INTERIEUR' as const },
    { id: 2, code: 'DEUX_REPAS', libelle: 'Deux repas', portee: 'INTERIEUR' as const },
    { id: 3, code: 'JOURNEE_COMPLETE', libelle: 'Journée complète', portee: 'TOUTES' as const },
    { id: 4, code: 'LOGE_NOURRI', libelle: 'Logé + nourri', portee: 'EXTERIEUR' as const },
    { id: 5, code: 'LOGE_SEUL', libelle: 'Logé seul', portee: 'EXTERIEUR' as const },
    { id: 6, code: 'NOURRI_SEUL', libelle: 'Nourri seul', portee: 'EXTERIEUR' as const },
  ],
}

beforeEach(() => {
  definirReferentiels(REFERENTIELS)
  pays.value = BENIN
})
