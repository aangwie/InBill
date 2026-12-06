# Membuat ikon launcher InBill (monogram "iB" putih di atas gradasi merah-oranye).
# Jalankan dari folder mobile-app: powershell -ExecutionPolicy Bypass -File tool/generate_icon.ps1
Add-Type -AssemblyName System.Drawing

$root = Split-Path -Parent $PSScriptRoot
$outDir = Join-Path $root "assets\icon"
New-Item -ItemType Directory -Force -Path $outDir | Out-Null

function New-RoundedPath([float]$x, [float]$y, [float]$w, [float]$h, [float]$r) {
    $path = New-Object System.Drawing.Drawing2D.GraphicsPath
    $d = $r * 2
    $path.AddArc($x, $y, $d, $d, 180, 90)
    $path.AddArc($x + $w - $d, $y, $d, $d, 270, 90)
    $path.AddArc($x + $w - $d, $y + $h - $d, $d, $d, 0, 90)
    $path.AddArc($x, $y + $h - $d, $d, $d, 90, 90)
    $path.CloseFigure()
    return $path
}

$size = 1024

# ---- Ikon utama (legacy / fallback) ----
$bmp = New-Object System.Drawing.Bitmap($size, $size)
$g = [System.Drawing.Graphics]::FromImage($bmp)
$g.SmoothingMode = [System.Drawing.Drawing2D.SmoothingMode]::AntiAlias
$g.TextRenderingHint = [System.Drawing.Text.TextRenderingHint]::AntiAliasGridFit
$g.Clear([System.Drawing.Color]::Transparent)

$rect = New-Object System.Drawing.Rectangle(0, 0, $size, $size)
$brush = New-Object System.Drawing.Drawing2D.LinearGradientBrush(
    $rect,
    [System.Drawing.Color]::FromArgb(198, 40, 40),
    [System.Drawing.Color]::FromArgb(245, 124, 0),
    45.0
)
$path = New-RoundedPath 0 0 $size $size 200
$g.FillPath($brush, $path)

$font = New-Object System.Drawing.Font("Segoe UI", 360, [System.Drawing.FontStyle]::Bold, [System.Drawing.GraphicsUnit]::Pixel)
$fmt = New-Object System.Drawing.StringFormat
$fmt.Alignment = [System.Drawing.StringAlignment]::Center
$fmt.LineAlignment = [System.Drawing.StringAlignment]::Center

$shadow = New-Object System.Drawing.SolidBrush([System.Drawing.Color]::FromArgb(45, 0, 0, 0))
$g.DrawString("iB", $font, $shadow, (New-Object System.Drawing.RectangleF(0, 22, $size, $size)), $fmt)
$white = New-Object System.Drawing.SolidBrush([System.Drawing.Color]::White)
$g.DrawString("iB", $font, $white, (New-Object System.Drawing.RectangleF(0, 0, $size, $size)), $fmt)

$mainPath = Join-Path $outDir "icon.png"
$bmp.Save($mainPath, [System.Drawing.Imaging.ImageFormat]::Png)
$g.Dispose(); $bmp.Dispose()

# ---- Foreground adaptive (transparan, aman untuk safe zone) ----
$fg = New-Object System.Drawing.Bitmap($size, $size)
$g2 = [System.Drawing.Graphics]::FromImage($fg)
$g2.SmoothingMode = [System.Drawing.Drawing2D.SmoothingMode]::AntiAlias
$g2.TextRenderingHint = [System.Drawing.Text.TextRenderingHint]::AntiAliasGridFit
$g2.Clear([System.Drawing.Color]::Transparent)

$font2 = New-Object System.Drawing.Font("Segoe UI", 270, [System.Drawing.FontStyle]::Bold, [System.Drawing.GraphicsUnit]::Pixel)
$g2.DrawString("iB", $font2, $white, (New-Object System.Drawing.RectangleF(0, 0, $size, $size)), $fmt)

$fgPath = Join-Path $outDir "icon_foreground.png"
$fg.Save($fgPath, [System.Drawing.Imaging.ImageFormat]::Png)
$g2.Dispose(); $fg.Dispose()

Write-Output "Ikon dibuat: $mainPath dan $fgPath"
