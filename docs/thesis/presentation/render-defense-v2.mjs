import fs from "node:fs/promises";
import path from "node:path";
import { PresentationFile } from "@oai/artifact-tool";

const ROOT = "D:/xampp/htdocs/fe/SkinSyntaxVN---Decoding-Your-Skin-Language-1";
const finalMode = process.argv.includes("--final");
const INPUT = path.join(
  ROOT,
  finalMode
    ? "docs/thesis/presentation/output/SkinSyntaxVN_KhoaLuan_Defense_V2_FINAL.pptx"
    : "docs/thesis/presentation/output/SkinSyntaxVN_KhoaLuan_Defense_V2_DRAFT.pptx",
);
const OUTPUT = path.join(
  ROOT,
  finalMode ? "docs/thesis/presentation/previews-v2-final" : "docs/thesis/presentation/previews-v2",
);
await fs.mkdir(OUTPUT, { recursive: true });

const deck = await PresentationFile.importPptx(await fs.readFile(INPUT));
for (const [index, slide] of deck.slides.items.entries()) {
  const png = await deck.export({ slide, format: "png", scale: 1 });
  await fs.writeFile(
    path.join(OUTPUT, `slide-${String(index + 1).padStart(2, "0")}.png`),
    new Uint8Array(await png.arrayBuffer()),
  );
}
const montage = await deck.export({ format: "webp", montage: true });
await fs.writeFile(path.join(OUTPUT, "deck-montage.webp"), new Uint8Array(await montage.arrayBuffer()));
console.log(`rendered=${deck.slides.items.length}; mode=${finalMode ? "final" : "draft"}`);
