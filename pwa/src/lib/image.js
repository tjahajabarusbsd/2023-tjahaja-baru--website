// Kompres gambar di browser sebelum diunggah (foto profil, foto iklan, nanti KTP/swafoto).
// Memakai canvas -> JPEG supaya foto kamera HP 3-6 MB tidak ditolak batas server.

function loadImage(file) {
  return new Promise((resolve, reject) => {
    const url = URL.createObjectURL(file)
    const img = new Image()
    img.onload = () => {
      URL.revokeObjectURL(url)
      resolve(img)
    }
    img.onerror = () => {
      URL.revokeObjectURL(url)
      reject(new Error('Gambar tidak dapat dibaca.'))
    }
    img.src = url
  })
}

function canvasToBlob(canvas, type, quality) {
  return new Promise((resolve) => canvas.toBlob(resolve, type, quality))
}

/**
 * @param {File} file
 * @param {{ maxDimension?: number, quality?: number, maxBytes?: number }} options
 * @returns {Promise<File>}
 */
export async function compressImageFile(file, {
  maxDimension = 1600,
  quality = 0.82,
  maxBytes = 2 * 1024 * 1024,
} = {}) {
  if (!file || !file.type?.startsWith('image/')) return file

  const img = await loadImage(file)
  const width = img.naturalWidth || img.width
  const height = img.naturalHeight || img.height

  if (!width || !height) throw new Error('Ukuran gambar tidak valid.')

  // Kalau sudah kecil dan dimensinya aman, biarkan file asli (tanpa re-encode).
  if (file.size <= maxBytes && width <= maxDimension && height <= maxDimension) {
    return file
  }

  const scale = Math.min(1, maxDimension / Math.max(width, height))
  const targetWidth = Math.max(1, Math.round(width * scale))
  const targetHeight = Math.max(1, Math.round(height * scale))

  const canvas = document.createElement('canvas')
  canvas.width = targetWidth
  canvas.height = targetHeight

  const ctx = canvas.getContext('2d')
  if (!ctx) return file

  // Latar putih untuk PNG transparan yang diubah menjadi JPEG.
  ctx.fillStyle = '#ffffff'
  ctx.fillRect(0, 0, targetWidth, targetHeight)
  ctx.drawImage(img, 0, 0, targetWidth, targetHeight)

  let q = quality
  let blob = await canvasToBlob(canvas, 'image/jpeg', q)

  while (blob && blob.size > maxBytes && q > 0.45) {
    q = Math.max(0.45, q - 0.1)
    blob = await canvasToBlob(canvas, 'image/jpeg', q)
  }

  if (!blob) throw new Error('Gagal mengompres gambar.')
  if (blob.size > maxBytes) throw new Error('Ukuran gambar masih terlalu besar setelah dikompres.')

  const baseName = (file.name || 'foto').replace(/\.[^.]+$/, '')
  return new File([blob], `${baseName}.jpg`, {
    type: 'image/jpeg',
    lastModified: Date.now(),
  })
}
