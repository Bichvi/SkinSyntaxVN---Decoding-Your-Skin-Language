param([Parameter(Mandatory=$true)][ValidatePattern('^[A-Za-z0-9-]+$')][string]$RunId, [switch]$Atlas)
$ErrorActionPreference = 'Stop'
$study = (Resolve-Path (Join-Path $PSScriptRoot '..')).Path
$repo = (Resolve-Path (Join-Path $study '../..')).Path
$inputs = $study
$entry = "benchmark.py"
$dockerStudy = "/repo/research/ssrc_2026"
if ($Atlas) {
    $inputs = Join-Path $study "atlas_snapshot"
    $entry = "benchmark_atlas.py"
    $dockerStudy += "/atlas_snapshot"
}
$logDir = Join-Path $study 'logs'
New-Item -ItemType Directory -Force $logDir | Out-Null
$log = Join-Path $logDir "$RunId.log"
if (Test-Path -LiteralPath $log) { throw "Run already exists: $RunId" }
$tag = 'skinsyntax-ai-service'
$image = docker image inspect $tag --format '{{.Id}}'
if ($LASTEXITCODE -ne 0) { throw "Missing local image: $tag" }
$commit = git -C $repo rev-parse HEAD
if ($LASTEXITCODE -ne 0) { throw 'Cannot identify repository commit' }
$seed = (Get-Content -Raw -LiteralPath (Join-Path $inputs 'configs/benchmark.json') | ConvertFrom-Json).seed
$threads = (Get-Content -Raw -LiteralPath (Join-Path $inputs 'configs/benchmark.json') | ConvertFrom-Json).cpu_threads
$raw = Join-Path $inputs 'results/raw'
New-Item -ItemType Directory -Force $raw | Out-Null
$argsDocker = @('run','--rm','--network','none','--cpus',"$threads",
 '--mount',"type=bind,source=$repo,target=/repo,readonly",
 '--mount',"type=bind,source=$raw,target=$dockerStudy/results/raw",
 '-e','HF_HUB_OFFLINE=1','-e','TRANSFORMERS_OFFLINE=1','-e','HF_HUB_DISABLE_TELEMETRY=1',
 '-e','TOKENIZERS_PARALLELISM=false','-e','PYTHONDONTWRITEBYTECODE=1',
 '-e',"PYTHONHASHSEED=$seed",'-e',"OMP_NUM_THREADS=$threads",'-e',"MKL_NUM_THREADS=$threads",
 '-e',"SSRC_GIT_COMMIT=$commit",'-e',"SSRC_DOCKER_IMAGE=$image",
 '--entrypoint','python',$image,'-u',"/repo/research/ssrc_2026/scripts/$entry",'--run-id',$RunId)
"start=$([DateTimeOffset]::Now.ToString('o'))" | Set-Content -Encoding UTF8 $log
"argv=$(ConvertTo-Json -Compress -InputObject (@('docker') + $argsDocker))" | Add-Content -Encoding UTF8 $log
$ErrorActionPreference = 'Continue'
& docker @argsDocker 2>&1 | ForEach-Object { "$_" } | ForEach-Object { Add-Content -Encoding UTF8 -LiteralPath $log -Value $_; $_ }
$exitCode = $LASTEXITCODE
"end=$([DateTimeOffset]::Now.ToString('o')) exit_code=$exitCode" | Add-Content -Encoding UTF8 $log
exit $exitCode
