const COTE_MAX = 1600

/**
 * Réduit une photo de téléphone, souvent au-delà de la limite d'envoi. Rend le fichier d'origine
 * s'il est déjà petit ou si le navigateur ne sait pas le redimensionner.
 */
export async function reduirePhoto(fichier: File): Promise<File> {
  if (fichier.size <= 1024 * 1024 || typeof createImageBitmap !== 'function') return fichier
  try {
    const image = await createImageBitmap(fichier)
    const echelle = Math.min(1, COTE_MAX / Math.max(image.width, image.height))
    const toile = document.createElement('canvas')
    toile.width = Math.round(image.width * echelle)
    toile.height = Math.round(image.height * echelle)
    toile.getContext('2d')?.drawImage(image, 0, 0, toile.width, toile.height)
    const blob = await new Promise<Blob | null>((ok) => toile.toBlob(ok, 'image/jpeg', 0.85))
    return blob ? new File([blob], fichier.name.replace(/\.\w+$/, '.jpg'), { type: 'image/jpeg' }) : fichier
  } catch {
    return fichier
  }
}
