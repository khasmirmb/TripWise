// node scripts/read-id.mjs <picture>: prints the lines of text on it as a JSON array and nothing else.
// Called by App\Services\IdScan. Runs offline; the models are inside the npm package. Never log the text here.
import Ocr from '@gutenye/ocr-node'
import sharp from 'sharp'

try {
    // Upright (a phone saves its turn separately) and no bigger than the reader needs
    const { data, info } = await sharp(process.argv[2]).rotate().resize(1280, 1280, { fit: 'inside', withoutEnlargement: true }).ensureAlpha().raw().toBuffer({ resolveWithObject: true })
    const ocr = await Ocr.create()
    const { texts } = await ocr.detect({ data, width: info.width, height: info.height })

    process.stdout.write(JSON.stringify(texts.map((line) => line.text)))
} catch {
    process.exit(1) // caught here because opencv.js would print megabytes of its own source
}
