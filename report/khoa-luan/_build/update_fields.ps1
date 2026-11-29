param([string]$Docx, [string]$Pdf = "")
# Mở file Word, cập nhật Mục lục / Danh mục hình / Danh mục bảng, lưu lại và (tuỳ chọn) xuất PDF.
$w = New-Object -ComObject Word.Application
$w.Visible = $false
$w.DisplayAlerts = 0
try {
    $d = $w.Documents.Open($Docx, $false, $false)
    $d.Fields.Update() | Out-Null
    foreach ($t in $d.TablesOfContents) { $t.Update() | Out-Null }
    $d.Save()
    if ($Pdf -ne "") { $d.SaveAs2($Pdf, 17) }
    "toc=" + $d.TablesOfContents.Count + " pages=" + $d.ComputeStatistics(2)
    $d.Close($false)
} finally {
    $w.Quit()
}
