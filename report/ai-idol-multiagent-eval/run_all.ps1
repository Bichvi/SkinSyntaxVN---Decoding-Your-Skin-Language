# Syna multi-agent evaluation runner. Usage: .\run_all.ps1 -Phase 1
param([string]$Phase = "")

$ErrorActionPreference = "Stop"
$Root = Split-Path -Parent (Split-Path -Parent $PSScriptRoot)
Set-Location $Root

if ($Phase -eq "1") {
    # Phase 1 - export inputs (READ-ONLY DB)
    docker compose run --rm --no-deps -v "$Root/ai-idol-service:/app" -v "$Root/report/ai-idol-multiagent-eval:/eval" -w /app ai-idol-service python /eval/export_inputs.py
}

# Phases 2-5 must never touch the DB: any accidental call fails fast.
$NODB = "mongodb://127.0.0.1:1/?serverSelectionTimeoutMS=500"
$Model = "openai/gpt-oss-20b"

if ($Phase -eq "2") {
    # Phase 2 - arm A_single (one LLMProvider call per product), resumable. Extra args (e.g. --limit 3) pass through.
    docker compose run --rm --no-deps -e MONGO_URI="$NODB" -e AI_IDOL_GROQ_FALLBACK_MODELS= -e AI_IDOL_GROQ_MODEL=$Model -v "$Root/ai-idol-service:/app" -v "$Root/report/ai-idol-multiagent-eval:/eval" -w /app ai-idol-service python /eval/run_single.py @args
}

if ($Phase -eq "3") {
    # Phase 3 - arms B1_writer + B2_council (Script Council), resumable. Extra args pass through.
    docker compose run --rm --no-deps -e MONGO_URI="$NODB" -e AI_IDOL_GROQ_FALLBACK_MODELS= -e AI_IDOL_GROQ_MODEL=$Model -e AI_IDOL_CREW_REVIEW_MODEL=$Model -v "$Root/ai-idol-agent-service:/app" -v "$Root/report/ai-idol-multiagent-eval:/eval" -w /app ai-idol-agent-service python /eval/run_council.py @args
}

if ($Phase -eq "4") {
    # Phase 4 - automatic validator scoring: strict audit (RELAXED_AUDIT=false), same auditor model for every arm. Resumable. Extra args (--limit 3, --probe) pass through.
    docker compose run --rm --no-deps -e MONGO_URI="$NODB" -e AI_IDOL_RELAXED_AUDIT=false -e AI_IDOL_GROQ_FALLBACK_MODELS= -e AI_IDOL_GROQ_MODEL=openai/gpt-oss-120b -v "$Root/ai-idol-service:/app" -v "$Root/report/ai-idol-multiagent-eval:/eval" -w /app ai-idol-service python /eval/score.py @args
}

if ($Phase -eq "5") {
    # Phase 5 - blind pairwise LLM judge (Groq direct, model family differs from the writers), resumable. Extra args (--limit 2, --probe) pass through.
    $JudgeModel = if ($env:EVAL_JUDGE_MODEL) { $env:EVAL_JUDGE_MODEL } else { "qwen/qwen3.8-27b" }
    docker compose run --rm --no-deps -e MONGO_URI="$NODB" -e EVAL_JUDGE_MODEL=$JudgeModel -e EVAL_SLEEP_SECONDS=25 -v "$Root/ai-idol-service:/app" -v "$Root/report/ai-idol-multiagent-eval:/eval" -w /app ai-idol-service python /eval/judge.py @args
}
