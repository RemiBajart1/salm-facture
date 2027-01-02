const COTE_MAX = 1600

export class FormatPhotoError extends Error {
  constructor(nom: string) {
    super(`Format non reconnu pour « ${nom} » : choisissez une photo JPG ou PNG.`)
  }
}

/** Réduit une photo à 1600 px au plus (JPEG) avant envoi : les originaux de téléphone sont trop lourds. */
export async function reduirePhoto(fichier: File): Promise<Blob> {
  const image = await createImageBitmap(fichier, { imageOrientation: 'from-image' })
    .catch(() => { throw new FormatPhotoError(fichier.name) })
  const echelle = Math.min(1, COTE_MAX / Math.max(image.width, image.height))
  const canvas = document.createElement('canvas')
  canvas.width = Math.round(image.width * echelle)
  canvas.height = Math.round(image.height * echelle)
  canvas.getContext('2d')!.drawImage(image, 0, 0, canvas.width, canvas.height)
  image.close()
  return new Promise((resolve, reject) =>
    canvas.toBlob((blob) => (blob ? resolve(blob) : reject(new Error('Conversion impossible'))), 'image/jpeg', 0.85),
  )
}

/**
 * Une photo à la fois : décoder toute une galerie d'un coup saturerait la mémoire du téléphone.
 * Une photo illisible n'écarte pas les autres : son erreur est renvoyée avec les images réussies.
 */
export async function reduirePhotos(fichiers: File[]): Promise<{ images: Blob[]; erreur?: unknown }> {
  const images: Blob[] = []
  let erreur: unknown
  for (const fichier of fichiers) {
    await reduirePhoto(fichier).then((image) => images.push(image), (err: unknown) => { erreur = err })
  }
  return { images, erreur }
}
