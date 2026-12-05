$ErrorActionPreference = "Stop"

$word = New-Object -ComObject Word.Application
$word.Visible = $false
$word.DisplayAlerts = 0

$berkas = @(
    "D:\_Kuliah S2\Topik Pertanian Cerdas\TA\repo\TPC-TA\Docs\Modelling\04_Laporan\Pertumbuhan\Laporan_Model_Pertumbuhan_Lele.docx",
    "D:\_Kuliah S2\Topik Pertanian Cerdas\TA\repo\TPC-TA\Docs\Modelling\04_Laporan\Harga\Laporan_Model_Harga_dan_Keputusan_Panen.docx",
    "D:\_Kuliah S2\Topik Pertanian Cerdas\TA\repo\TPC-TA\Docs\Modelling\04_Laporan\Integrasi\Laporan_Integrasi_Model_Pertumbuhan_dan_Harga.docx"
)

foreach ($f in $berkas) {
    $doc = $word.Documents.Open($f, $false, $true)
    $pdf = [System.IO.Path]::ChangeExtension($f, ".pdf")
    $doc.SaveAs([ref]$pdf, [ref]17)
    $halaman = $doc.ComputeStatistics(2)
    $doc.Close($false)
    Write-Output "$([System.IO.Path]::GetFileName($pdf)) -> $halaman halaman"
}

$word.Quit()
