# Menyiapkan database di hosting dari komputer ini. Sandi tidak tampil di layar dan tidak disimpan.
$php = Get-ChildItem 'C:\laragon\bin\php\php-8.3*\php.exe' | Select-Object -Last 1
if (-not $php) { Write-Host 'PHP 8.3 tidak ditemukan di Laragon.'; exit 1 }

Write-Host 'Salin isian ini dari dashboard hosting, menu Databases.'
$env:ONLINE_HOST = Read-Host 'Host'
$env:ONLINE_PORT = Read-Host 'Port'
$env:ONLINE_DATABASE = Read-Host 'Nama database'
$env:ONLINE_USERNAME = Read-Host 'Username'
$sandi = Read-Host 'Password (tidak tampil saat ditempel)' -AsSecureString
$env:ONLINE_PASSWORD = [System.Net.NetworkCredential]::new('', $sandi).Password
$env:ONLINE_EMAIL = Read-Host 'Email untuk admin pertama'
try {
    & $php.FullName (Join-Path $PSScriptRoot 'database-online.php')
} finally {
    Get-ChildItem Env:ONLINE_* | Remove-Item
}
