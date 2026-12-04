/**
 * Free, private photo enhancer for vendor uploads (AI_FEATURES.md #5).
 * Runs in the browser before upload: resizes to max 2000px, stretches levels
 * (auto contrast), lifts dark photos slightly and applies a light sharpen.
 * Re-encoding through a canvas also strips EXIF (including GPS).
 */
export async function enhanceImage(file, { maxSide = 2000, quality = 0.9 } = {}) {
  if (!/^image\/(jpeg|png|webp)$/.test(file.type)) return file
  const bitmap = await createImageBitmap(file)
  const scale = Math.min(1, maxSide / Math.max(bitmap.width, bitmap.height))
  const width = Math.round(bitmap.width * scale)
  const height = Math.round(bitmap.height * scale)
  const canvas = document.createElement('canvas')
  canvas.width = width
  canvas.height = height
  const ctx = canvas.getContext('2d', { willReadFrequently: true })
  ctx.drawImage(bitmap, 0, 0, width, height)
  bitmap.close?.()

  const image = ctx.getImageData(0, 0, width, height)
  const d = image.data

  // Levels: find the 0.5% / 99.5% luminance points and stretch to 0-255.
  const histogram = new Uint32Array(256)
  for (let i = 0; i < d.length; i += 4) histogram[(d[i] * 0.299 + d[i + 1] * 0.587 + d[i + 2] * 0.114) | 0]++
  const total = width * height
  let low = 0
  let high = 255
  for (let acc = 0; low < 255 && (acc += histogram[low]) < total * 0.005; low++);
  for (let acc = 0; high > 0 && (acc += histogram[high]) < total * 0.005; high--);
  let mean = 0
  for (let v = 0; v < 256; v++) mean += v * histogram[v]
  mean /= total
  const range = Math.max(40, high - low)
  const gamma = mean < 100 ? 0.85 : 1 // brighten dark venue photos a little
  const lut = new Uint8ClampedArray(256)
  for (let v = 0; v < 256; v++) lut[v] = 255 * Math.pow(Math.min(1, Math.max(0, (v - low) / range)), gamma)
  for (let i = 0; i < d.length; i += 4) {
    d[i] = lut[d[i]]
    d[i + 1] = lut[d[i + 1]]
    d[i + 2] = lut[d[i + 2]]
  }

  // Light unsharp mask (3x3), amount 0.35.
  const src = new Uint8ClampedArray(d)
  const amount = 0.35
  for (let y = 1; y < height - 1; y++) {
    for (let x = 1; x < width - 1; x++) {
      const i = (y * width + x) * 4
      for (let c = 0; c < 3; c++) {
        const blur = (src[i - 4 + c] + src[i + 4 + c] + src[i - width * 4 + c] + src[i + width * 4 + c] + src[i + c] * 4) / 8
        d[i + c] = src[i + c] + (src[i + c] - blur) * amount * 2
      }
    }
  }
  ctx.putImageData(image, 0, 0)

  const type = file.type === 'image/png' ? 'image/png' : 'image/jpeg'
  const blob = await new Promise((resolve) => canvas.toBlob(resolve, type, quality))
  if (!blob) return file
  const name = file.name.replace(/\.[^.]+$/, '') + (type === 'image/png' ? '.png' : '.jpg')
  return new File([blob], name, { type, lastModified: Date.now() })
}
