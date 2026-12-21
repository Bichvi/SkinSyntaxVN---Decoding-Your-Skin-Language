param([Parameter(Mandatory=$true)][string]$Docx,
      [Parameter(Mandatory=$true)][string]$Pdf)
$ErrorActionPreference = 'Stop'
$wordApp = New-Object -ComObject Word.Application
$wordApp.Visible = $false
$wordApp.DisplayAlerts = 0
$wordDoc = $null
try {
    # Read the build copy without taking a write lock. Save the updated fields
    # into a separate DOCX, so an existing viewer cannot make Save() fail.
    $wordDoc = $wordApp.Documents.Open($Docx, $false, $true, $false)
    $wordDoc.Fields.Update() | Out-Null
    foreach ($toc in $wordDoc.TablesOfContents) { $toc.Update() | Out-Null }
    foreach ($figures in $wordDoc.TablesOfFigures) { $figures.Update() | Out-Null }
    $wordDoc.Repaginate()
    $wordSavedPath = Join-Path ([IO.Path]::GetDirectoryName($Docx)) 'KLTN_BaoCao_8Chuong_kiem_tra_Word.docx'
    $wordDoc.SaveAs2($wordSavedPath, 16)
    # Use a new PDF name on every render; a PDF preview may keep an older
    # output locked even after Word has successfully saved the DOCX.
    $renderPdf = Join-Path ([IO.Path]::GetDirectoryName($Pdf)) ('Word_QA_' + [Guid]::NewGuid().ToString('N') + '.pdf')
    $wordDoc.ExportAsFixedFormat($renderPdf, 17)
    $pageCount = $wordDoc.ComputeStatistics(2)
    @{ docx=$wordSavedPath; pdf=$renderPdf; pages=$pageCount } | ConvertTo-Json | Set-Content -LiteralPath (Join-Path ([IO.Path]::GetDirectoryName($Pdf)) 'render_manifest.json') -Encoding utf8
    Write-Output ('Rendered pages=' + $pageCount)
    Write-Output ('Updated document=' + $wordSavedPath)
    Write-Output ('Rendered PDF=' + $renderPdf)
    $wordDoc.Close($false)
    $wordDoc = $null
} finally {
    if ($null -ne $wordDoc) { $wordDoc.Close($false) }
    $wordApp.Quit()
    [Runtime.InteropServices.Marshal]::FinalReleaseComObject($wordApp) | Out-Null
}
