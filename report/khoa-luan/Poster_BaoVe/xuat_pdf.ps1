# Xuất PDF A0 và ảnh xem trước từ file pptx (cần PowerPoint)
$d=$PSScriptRoot; $a=New-Object -ComObject PowerPoint.Application
$p=$a.Presentations.Open("$d\Poster_A0_SkinSyntaxVN.pptx",-1,0,0)
$p.SaveAs("$d\Poster_A0_SkinSyntaxVN.pdf",32)
$p.Slides(1).Export("$d\XemTruoc_Poster.png",'PNG',2000,2828); $p.Close()
