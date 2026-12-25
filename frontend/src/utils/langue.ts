import { ref, watch } from 'vue'

/**
 * Pages remises à des personnes extérieures (contrôle d'un ordre, attestation de l'hôte).
 * L'interface de gestion reste en français. Le français est la clé, comme côté serveur.
 */
export const LANGUES = { fr: 'Français', en: 'English', pt: 'Português' } as const
export type Langue = keyof typeof LANGUES

const TEXTES: Record<string, { en: string; pt: string }> = {
  'Langue': { en: 'Language', pt: 'Idioma' },
  'Chargement…': { en: 'Loading…', pt: 'A carregar…' },
  // Contrôle d'un ordre
  'Vérification d’un ordre de mission': { en: 'Mission order verification', pt: 'Verificação de uma ordem de missão' },
  'Vérification…': { en: 'Checking…', pt: 'A verificar…' },
  'Ordre authentique, en vigueur': { en: 'Genuine order, in force', pt: 'Ordem autêntica, em vigor' },
  'Comparez la référence et les dates avec le document présenté.': { en: 'Compare the reference and dates with the document shown to you.', pt: 'Compare a referência e as datas com o documento apresentado.' },
  'Ordre authentique, mission terminée': { en: 'Genuine order, mission ended', pt: 'Ordem autêntica, missão terminada' },
  'La période de la mission est passée.': { en: 'The mission period is over.', pt: 'O período da missão já passou.' },
  'Version remplacée': { en: 'Superseded version', pt: 'Versão substituída' },
  'Une version plus récente existe : demandez-la au porteur.': { en: 'A newer version exists: ask the bearer for it.', pt: 'Existe uma versão mais recente: peça-a ao portador.' },
  'Ordre révoqué': { en: 'Order revoked', pt: 'Ordem revogada' },
  'La mission a été annulée : ce document ne vaut plus rien.': { en: 'The mission was cancelled: this document is no longer valid.', pt: 'A missão foi anulada: este documento já não é válido.' },
  'Document non conforme': { en: 'Document does not match', pt: 'Documento não conforme' },
  'Son contenu ne correspond plus à son sceau. Contactez l’organisation.': { en: 'Its content no longer matches its seal. Contact the organisation.', pt: 'O conteúdo já não corresponde ao selo. Contacte a organização.' },
  'Aucun ordre ne correspond à ce code : ce document n’a pas été émis par ce service.': { en: 'No order matches this code: this document was not issued by this service.', pt: 'Nenhuma ordem corresponde a este código: este documento não foi emitido por este serviço.' },
  'La vérification n’a pas pu se faire. Réessayez.': { en: 'The check could not be completed. Please try again.', pt: 'Não foi possível verificar. Tente novamente.' },
  'Organisation': { en: 'Organisation', pt: 'Organização' },
  'Référence': { en: 'Reference', pt: 'Referência' },
  'version': { en: 'version', pt: 'versão' },
  'Période': { en: 'Period', pt: 'Período' },
  'du {du} au {au}': { en: '{du} to {au}', pt: 'de {du} a {au}' },
  'Émis le': { en: 'Issued on', pt: 'Emitida em' },
  'Retiré le': { en: 'Withdrawn on', pt: 'Retirada em' },
  // Attestation de l'hôte
  'Attester un passage': { en: 'Certify attendance', pt: 'Atestar uma presença' },
  'Ce lien est incomplet : ouvrez-le tel qu’il vous a été remis.': { en: 'This link is incomplete: open it exactly as it was given to you.', pt: 'Esta ligação está incompleta: abra-a tal como lhe foi entregue.' },
  'Ce lien n’a pas pu être ouvert. Réessayez.': { en: 'This link could not be opened. Please try again.', pt: 'Não foi possível abrir esta ligação. Tente novamente.' },
  'Mission': { en: 'Mission', pt: 'Missão' },
  'Lieu': { en: 'Place', pt: 'Local' },
  'Passage prévu': { en: 'Planned dates', pt: 'Datas previstas' },
  'Attestation signée': { en: 'Certificate signed', pt: 'Declaração assinada' },
  '{nom}, {fonction}, le {le}. Arrivée le {arrivee}': { en: '{nom}, {fonction}, on {le}. Arrived on {arrivee}', pt: '{nom}, {fonction}, em {le}. Chegada em {arrivee}' },
  'départ le {depart}': { en: 'left on {depart}', pt: 'partida em {depart}' },
  'Télécharger l’attestation': { en: 'Download the certificate', pt: 'Descarregar a declaração' },
  'Personnes que vous avez reçues': { en: 'People you received', pt: 'Pessoas que recebeu' },
  'Votre nom': { en: 'Your name', pt: 'O seu nome' },
  'Votre fonction': { en: 'Your position', pt: 'A sua função' },
  'Arrivée le': { en: 'Arrived on', pt: 'Chegada em' },
  'Départ le': { en: 'Left on', pt: 'Partida em' },
  '(si la mission est repartie)': { en: '(if they have left)', pt: '(se a missão já partiu)' },
  'Le départ n’était pas encore connu : vous pouvez l’ajouter.': { en: 'The departure was not known yet: you can add it.', pt: 'A partida ainda não era conhecida: pode acrescentá-la.' },
  'Observation (facultatif)': { en: 'Remarks (optional)', pt: 'Observação (facultativo)' },
  'Je certifie l’exactitude de ces informations. Mon nom, ma fonction et l’heure de signature sont conservés au dossier de la mission.': { en: 'I certify that this information is correct. My name, position and signing time are kept in the mission file.', pt: 'Certifico que estas informações são exatas. O meu nome, a minha função e a hora da assinatura são conservados no processo da missão.' },
  'Ajouter le départ': { en: 'Add the departure', pt: 'Acrescentar a partida' },
  'Signer l’attestation': { en: 'Sign the certificate', pt: 'Assinar a declaração' },
  'Merci : l’attestation est signée.': { en: 'Thank you: the certificate is signed.', pt: 'Obrigado: a declaração está assinada.' },
  'Lien valable jusqu’au {le}.': { en: 'Link valid until {le}.', pt: 'Ligação válida até {le}.' },
  'Le dossier de cette mission est clos.': { en: 'This mission file is closed.', pt: 'O processo desta missão está encerrado.' },
}

const duNavigateur = (): Langue => {
  for (const l of typeof navigator === 'undefined' ? [] : navigator.languages ?? []) {
    const code = l.slice(0, 2).toLowerCase()
    if (code in LANGUES) return code as Langue
  }
  return 'fr'
}

/** Langue du navigateur au premier affichage, puis celle que la personne choisit. */
export const langue = ref<Langue>(duNavigateur())

export function t(texte: string, valeurs: Record<string, string> = {}): string {
  const dit = langue.value === 'fr' ? texte : TEXTES[texte]?.[langue.value] ?? texte
  return dit.replace(/\{(\w+)\}/g, (_, c: string) => valeurs[c] ?? '')
}
export const traduit = (texte: string) => texte in TEXTES

/** Le lecteur d'écran lit la page dans la langue affichée, puis retrouve le français en la quittant. */
export function suivreLangue(): () => void {
  const arreter = watch(langue, (l) => { document.documentElement.lang = l }, { immediate: true })
  return () => { arreter(); document.documentElement.lang = 'fr' }
}
