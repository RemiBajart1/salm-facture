declare global {
  interface Window {
    locagestConfig?: {
      apiBase: string
      token?: string
      roles?: string[]
      userEmail?: string
      username?: string
      /** Renseigné quand l'application est affichée dans une page du site (shortcode) */
      embarque?: string
      /** Vrai quand le serveur peut créer une issue GitHub */
      signalement?: boolean
    }
  }
}

export {}
