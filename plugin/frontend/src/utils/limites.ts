/** Photos par signalement et par compte-rendu (même limite côté serveur : PhotoService::MAX_PAR_OBJET). */
export const MAX_PHOTOS = 20

export const messageLimite = (ecartees: number) =>
  `Limite de ${MAX_PHOTOS} photos : ${ecartees} photo(s) non ajoutée(s).`
