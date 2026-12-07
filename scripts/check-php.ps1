# Syntax-checks every PHP file (Windows PowerShell). Run from the project root:  powershell -File scripts\check-php.ps1
$bad = 0
Get-ChildItem -Recurse -Include *.php backend, database | ForEach-Object { $r = & php -l $_.FullName 2>&1; if ($LASTEXITCODE -ne 0) { Write-Host "SYNTAX ERROR: $($_.FullName)"; Write-Host $r; $bad = 1 } }
if ($bad -eq 0) { Write-Host "All PHP files passed the syntax check." }
exit $bad
