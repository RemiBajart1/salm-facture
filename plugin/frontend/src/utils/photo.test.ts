import { describe, expect, it, vi } from 'vitest'
import { FormatPhotoError, reduirePhotos } from './photo'

describe('reduirePhotos', () => {
  it('garde les photos lisibles et signale celle qui ne l’est pas', async () => {
    vi.stubGlobal('createImageBitmap', async (f: File) => {
      if (f.name === 'a.heic') throw new Error('illisible')
      return { width: 10, height: 10, close: () => {} }
    })
    const contexte = vi.spyOn(HTMLCanvasElement.prototype, 'getContext').mockReturnValue({ drawImage: () => {} } as never)
    const blob = vi.spyOn(HTMLCanvasElement.prototype, 'toBlob').mockImplementation((rendre) => rendre(new Blob(['x'])))

    const { images, erreur } = await reduirePhotos([new File(['x'], 'a.heic'), new File(['x'], 'b.jpg')])

    expect(images).toHaveLength(1)
    expect(erreur).toBeInstanceOf(FormatPhotoError)
    contexte.mockRestore()
    blob.mockRestore()
    vi.unstubAllGlobals()
  })
})
