// Foto kamera HP umumnya di atas 2 MB: dikecilkan di browser sebelum diunggah (sisi terpanjang 1200 px, JPEG).
// Kalau browser tidak bisa membacanya (mis. HEIC di Android, PDF), file asli dikirim dan server yang menolak dengan pesan.
const MAX_SIDE = 1200
const KEEP_BYTES = 600 * 1024
const WEB_TYPES = ['image/jpeg', 'image/png', 'image/webp']

export async function shrinkPhoto(file) {
    if (WEB_TYPES.includes(file.type) && file.size <= KEEP_BYTES) return file
    const url = URL.createObjectURL(file)
    try {
        const img = new Image()
        img.src = url
        await img.decode()
        const scale = Math.min(1, MAX_SIDE / Math.max(img.naturalWidth, img.naturalHeight))
        const canvas = document.createElement('canvas')
        canvas.width = Math.max(1, Math.round(img.naturalWidth * scale))
        canvas.height = Math.max(1, Math.round(img.naturalHeight * scale))
        const ctx = canvas.getContext('2d')
        ctx.fillStyle = '#ffffff'   // PNG transparan jadi putih, bukan hitam
        ctx.fillRect(0, 0, canvas.width, canvas.height)
        ctx.drawImage(img, 0, 0, canvas.width, canvas.height)
        const blob = await new Promise((r) => canvas.toBlob(r, 'image/jpeg', 0.85))
        return blob ? new File([blob], file.name.replace(/\.\w+$/, '') + '.jpg', { type: 'image/jpeg' }) : file
    } catch (e) {
        return file
    } finally {
        URL.revokeObjectURL(url)
    }
}
