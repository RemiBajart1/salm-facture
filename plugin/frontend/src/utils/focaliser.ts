/** `ref` d'un titre qui prend le focus à son apparition. Identité stable : appelé au montage seulement. */
export const focaliser = (el: HTMLElement | null) => el?.focus()
