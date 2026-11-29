$ErrorActionPreference = 'Continue'
$study = (Resolve-Path (Join-Path $PSScriptRoot '..')).Path
$repo = (Resolve-Path (Join-Path $study '../..')).Path
Set-Location -LiteralPath $repo
$logs = Join-Path $study 'logs'
New-Item -ItemType Directory -Force $logs | Out-Null
$path = Join-Path $logs 'system-audit-verified.log'
if (Test-Path -LiteralPath $path) { throw "Audit log already exists: $path" }
$writer = [IO.StreamWriter]::new($path, $false, [Text.UTF8Encoding]::new($false))
function Record([string]$file,[string[]]$arguments) {
    $writer.WriteLine("$([DateTimeOffset]::Now.ToString('o')) $file $(ConvertTo-Json -Compress -InputObject $arguments)")
    & $file @arguments 2>&1 | ForEach-Object { $writer.WriteLine("$_") }
    $writer.WriteLine("exit_code=$LASTEXITCODE")
    $writer.Flush()
}
try {
    Record git @('status','--short','--branch')
    Record git @('rev-parse','HEAD')
    Record git @('remote')
    Record git @('log','-4','--format=%h %ci %s')
    Record git @('worktree','list')
    Record git @('diff','--stat')
    Record docker @('compose','ps')
    Record docker @('compose','config','--services')
    Record docker @('version','--format','{{.Client.Version}}/{{.Server.Version}}')
    Record docker @('info','--format','{{.NCPU}} {{.MemTotal}} {{.OperatingSystem}}')
    Record docker @('compose','exec','-T','ai-service','python','-c',"import json, urllib.request as u; b='http://chromadb:8000/api/v1'; print([(c['name'],json.load(u.urlopen(b+'/collections/'+c['id']+'/count',timeout=5))) for c in json.load(u.urlopen(b+'/collections',timeout=5))])")
    Record docker @('compose','exec','-T','ai-service','python','-c',"import json, urllib.request as u; r=u.urlopen('http://127.0.0.1:5001/api/health',timeout=20); x=json.load(r); print(r.status,{k:x.get(k) for k in ('ok','chromadb','documents','service')})")
    Record python @('-X','utf8','report/chatbot-test-100/run_cases.py')
    Record python @('-X','utf8','-m','unittest','discover','-s','report/chatbot-test-100','-p','test_runner.py','-v')
    Record python @('-X','utf8','research/ssrc_2026/scripts/audit_catalog.py')
} finally {
    $writer.Dispose()
}
