/** Estimation montrée avant l'envoi : le serveur convertit, arrondit et fait foi. */
export const convertir = (montant: number, taux: string): number => Math.round(montant * Number(taux))

export const tauxFr = (taux: string) => Number(taux).toLocaleString('fr-FR', { maximumFractionDigits: 6 })

export const origineFr = (montant: string, devise: string) => `${Number(montant).toLocaleString('fr-FR', { minimumFractionDigits: 0, maximumFractionDigits: 2 })} ${devise}`
