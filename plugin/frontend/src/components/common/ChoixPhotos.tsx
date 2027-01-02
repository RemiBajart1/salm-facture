import styles from '../gardien/Gardien.module.css'

/**
 * Appareil photo ou galerie : deux boutons, car un champ unique ne propose pas
 * l'appareil photo sur tous les téléphones Android.
 */
export function ChoixPhotos({ envoi, onChoisir }: { envoi: boolean; onChoisir: (fichiers: File[]) => void }) {
  const champ = (camera: boolean) => (
    <label className={styles.libreBtn} style={{ justifyContent: 'center' }}>
      <span aria-hidden="true">{camera ? '📷' : '🖼️'}</span> {camera ? 'Prendre une photo' : 'Choisir dans la galerie'}
      <input
        type="file"
        accept="image/*"
        capture={camera ? 'environment' : undefined}
        multiple={!camera}
        className="sr-only"
        disabled={envoi}
        onChange={(e) => {
          const fichiers = Array.from(e.target.files ?? [])
          e.target.value = ''
          if (fichiers.length) onChoisir(fichiers)
        }}
      />
    </label>
  )
  return <>{champ(true)}{champ(false)}</>
}
