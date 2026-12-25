import type { PieceJointe } from '@/types'

/**
 * Dossier imprimable « état des reliquats + preuves » : le PDF de l'état
 * (bordereau des pièces compris) suivi de chaque preuve, dans l'ordre du
 * bordereau (A-1, A-2…), chaque page portant son numéro d'annexe.
 *
 * Assemblé dans le navigateur (pdf-lib, chargé à la demande) : les PDF
 * produits par les téléphones ou Chrome ne sont pas toujours lisibles côté
 * serveur. Une pièce illisible est remplacée par une page qui le signale —
 * le dossier reste complet et la pièce s'imprime à part depuis sa fiche.
 */
export interface PieceChargee {
  piece: PieceJointe
  contenu: ArrayBuffer
}

const A4: [number, number] = [595.28, 841.89]

export async function assemblerDossier(etat: ArrayBuffer, pieces: PieceChargee[]): Promise<Uint8Array> {
  const { PDFDocument, StandardFonts, rgb } = await import('pdf-lib')
  const dossier = await PDFDocument.create()
  const police = await dossier.embedFont(StandardFonts.HelveticaBold)
  const vert = rgb(0.114, 0.62, 0.31)

  const source = await PDFDocument.load(etat)
  for (const page of await dossier.copyPages(source, source.getPageIndices())) dossier.addPage(page)

  /** Bandeau d'annexe en haut de page (texte ASCII : police standard WinAnsi). */
  const bandeau = (page: ReturnType<typeof dossier.addPage>, p: PieceJointe) => {
    const { width, height } = page.getSize()
    const texte = ascii(`Annexe ${p.annexe} - OM ${p.numero} - ${p.beneficiaire}`)
    page.drawRectangle({ x: 0, y: height - 22, width, height: 22, color: rgb(1, 1, 1), opacity: 0.85 })
    page.drawText(texte, { x: 14, y: height - 15, size: 9, font: police, color: vert })
  }

  for (const { piece, contenu } of pieces) {
    try {
      if (piece.mime === 'application/pdf') {
        const doc = await PDFDocument.load(contenu, { ignoreEncryption: true })
        for (const page of await dossier.copyPages(doc, doc.getPageIndices())) bandeau(dossier.addPage(page), piece)
      } else {
        const image = piece.mime === 'image/png' ? await dossier.embedPng(contenu) : await dossier.embedJpg(contenu)
        const page = dossier.addPage(A4)
        const marge = 36
        const echelle = Math.min((A4[0] - 2 * marge) / image.width, (A4[1] - 2 * marge - 24) / image.height, 1)
        const l = image.width * echelle
        const h = image.height * echelle
        page.drawImage(image, { x: (A4[0] - l) / 2, y: (A4[1] - 24 - h) / 2, width: l, height: h })
        bandeau(page, piece)
      }
    } catch {
      const page = dossier.addPage(A4)
      bandeau(page, piece)
      page.drawText(ascii(`Piece ${piece.annexe} (${piece.nom}) : fichier illisible pour l'assemblage.`), { x: 36, y: A4[1] / 2, size: 11, font: police })
      page.drawText(ascii('Imprimez-la a part depuis sa fiche (Preuves de mission).'), { x: 36, y: A4[1] / 2 - 18, size: 11, font: police })
    }
  }

  return dossier.save()
}

/** Retire les accents et caractères hors WinAnsi (police standard pdf-lib). */
export function ascii(texte: string): string {
  return texte.normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/[^\x20-\x7E]/g, '-')
}
