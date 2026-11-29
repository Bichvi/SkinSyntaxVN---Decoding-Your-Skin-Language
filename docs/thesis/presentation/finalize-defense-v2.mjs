import path from "node:path";
import { pathToFileURL } from "node:url";

const ROOT = "D:/xampp/htdocs/fe/SkinSyntaxVN---Decoding-Your-Skin-Language-1";
const SKILL = "C:/Users/ACER/.codex/plugins/cache/openai-primary-runtime/presentations/26.1123.11515/skills/presentations";
const PY = "C:/Users/ACER/.cache/codex-runtimes/codex-primary-runtime/dependencies/python/python.exe";
const candidatePath = path.join(ROOT, "docs/thesis/presentation/output/SkinSyntaxVN_KhoaLuan_Defense_V2_DRAFT.pptx");
const finalPath = path.join(ROOT, "docs/thesis/presentation/output/SkinSyntaxVN_KhoaLuan_Defense_V2_FINAL.pptx");
const { finalizePresentation } = await import(
  pathToFileURL(path.join(SKILL, "container_tools/artifact_tool_utils.mjs")).href
);

const result = await finalizePresentation({
  workspaceDir: ROOT,
  candidatePath,
  finalPath,
  pythonExecutable: PY,
  integrityValidatorPath: path.join(SKILL, "container_tools/inspect_presentation_package_integrity.py"),
  layoutValidatorPath: path.join(SKILL, "container_tools/inspect_presentation_layout_geometry.py"),
  layoutArgs: ["--expected-slide-size-emu", "12192000,6858000", "--validate-bullet-geometry", "--validate-heading-fit"],
  explicitTotalSlideCount: 24,
  requiredNativeTableOwnerSlides: [],
  requiredNativeChartOwnerSlides: [13],
  materializeLiteralChartWorkbooks: true,
  fontPolicy: { basis: "design", families: ["Arial"] },
  verifyArtifactToolImport: true,
  receiptPath: path.join(ROOT, "docs/thesis/presentation/build/validation-v2-defense.json"),
});
console.log(JSON.stringify(result, null, 2));
