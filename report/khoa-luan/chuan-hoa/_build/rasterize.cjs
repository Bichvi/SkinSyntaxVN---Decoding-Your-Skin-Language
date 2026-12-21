const fs = require('node:fs/promises');
const path = require('node:path');
const sharp = require('sharp');

async function main() {
  const dir = process.argv[2];
  const names = (await fs.readdir(dir)).filter(n => n.endsWith('.svg'));
  for (const name of names) {
    await sharp(path.join(dir, name), { density: 180 }).png().toFile(path.join(dir, name.replace(/\.svg$/, '.png')));
  }
  process.stdout.write(`Rendered ${names.length} diagram PNGs\n`);
}
main().catch(e => { process.stderr.write(String(e)); process.exitCode=1; });
