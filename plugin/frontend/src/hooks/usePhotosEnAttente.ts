import { useEffect, useRef, useState } from 'react'
import { FormatPhotoError, reduirePhoto } from '../utils/photo'
import { messageLimite } from '../utils/limites'

export interface PhotoEnAttente {
  id: number
  image: Blob
  url: string
}

/** Photos choisies mais pas encore envoyées : réduites dès le choix, avec un aperçu. */
export function usePhotosEnAttente(maximum = Infinity) {
  const [photos, setPhotos] = useState<PhotoEnAttente[]>([])
  const [preparation, setPreparation] = useState(false)
  const [erreur, setErreur] = useState<string | null>(null)
  const [annonce, setAnnonce] = useState('')
  const apercus = useRef(new Map<number, string>())
  const prochainId = useRef(0)
  const monte = useRef(true)

  useEffect(() => {
    monte.current = true
    const urls = apercus.current
    return () => {
      monte.current = false
      urls.forEach((url) => URL.revokeObjectURL(url))
    }
  }, [])

  const annoncer = (nombre: number) => setAnnonce(nombre ? `${nombre} photo(s) à envoyer` : 'Aucune photo')

  const ajouter = async (fichiers: File[]) => {
    setErreur(null)
    setPreparation(true)
    // Une à la fois (mémoire du téléphone) ; un fichier illisible n'écarte pas les autres.
    const retenus = fichiers.slice(0, Math.max(0, maximum - apercus.current.size))
    if (retenus.length < fichiers.length) setErreur(messageLimite(fichiers.length - retenus.length))
    for (const fichier of retenus) {
      try {
        const image = await reduirePhoto(fichier)
        if (!monte.current) return
        const photo = { id: prochainId.current++, image, url: URL.createObjectURL(image) }
        apercus.current.set(photo.id, photo.url)
        setPhotos((deja) => [...deja, photo])
      } catch (err) {
        setErreur(err instanceof FormatPhotoError ? err.message : "Une photo n'a pas pu être traitée, veuillez réessayer.")
      }
    }
    annoncer(apercus.current.size)
    setPreparation(false)
  }

  const retirer = (id: number) => {
    URL.revokeObjectURL(apercus.current.get(id) ?? '')
    apercus.current.delete(id)
    setPhotos((deja) => deja.filter((p) => p.id !== id))
    annoncer(apercus.current.size)
  }

  /** Après un enregistrement : les photos envoyées ne sont plus en attente. */
  const vider = () => {
    apercus.current.forEach((url) => URL.revokeObjectURL(url))
    apercus.current.clear()
    setPhotos([])
    setErreur(null)
    setAnnonce('')
  }

  return { vider, photos, plein: photos.length >= maximum, maximum, images: photos.map((p) => p.image), preparation, erreur, annonce, ajouter, retirer }
}
