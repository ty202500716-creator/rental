$ErrorActionPreference = 'Stop'
$source = 'https://psgc.gitlab.io/api/'
$target = Join-Path $PSScriptRoot '..\backend\data\psgc.json.gz'
$target = [System.IO.Path]::GetFullPath($target)
New-Item -ItemType Directory -Force -Path (Split-Path $target) | Out-Null
$temp = "$target.$([guid]::NewGuid().ToString('N')).tmp"

function Get-PsgcItems([string]$path) {
  $response = Invoke-RestMethod -Uri ($source + $path) -TimeoutSec 60
  if ($response -isnot [System.Array]) { throw "Unexpected PSGC response for $path" }
  return ,$response
}

try {
  $regions = Get-PsgcItems 'regions/'
  $provinces = Get-PsgcItems 'provinces/'
  $cities = Get-PsgcItems 'cities-municipalities/'
  $barangays = Get-PsgcItems 'barangays/'
  $cityCodes = [System.Collections.Generic.HashSet[string]]::new([StringComparer]::Ordinal)
  foreach ($city in $cities) { [void]$cityCodes.Add([string]$city.code) }

  $compactRegions = @($regions | ForEach-Object { @{ code = $_.code; name = $_.name } })
  $compactProvinces = @($provinces | ForEach-Object { @{ code = $_.code; name = $_.name; regionCode = $_.regionCode } })
  $compactCities = @($cities | ForEach-Object {
    @{ code = $_.code; name = $_.name; provinceCode = $(if ($_.provinceCode -is [string]) { $_.provinceCode } else { $null }); regionCode = $_.regionCode }
  })
  $compactBarangays = @($barangays | ForEach-Object {
    $parent = $_.cityCode
    if ($parent -isnot [string]) { $parent = $_.municipalityCode }
    if ($parent -isnot [string]) { $parent = $_.subMunicipalityCode }
    if ($parent -isnot [string]) { $parent = $_.districtCode }
    if ($parent -isnot [string] -or !$cityCodes.Contains([string]$parent)) {
      throw "Barangay $($_.code) has no matching city/municipality in the PSGC data."
    }
    @{ code = $_.code; name = $_.name; parentCode = $parent }
  })

  $data = @{
    source = $source
    retrievedAt = [DateTime]::UtcNow.ToString('yyyy-MM-ddTHH:mm:ssZ')
    regions = $compactRegions
    provinces = $compactProvinces
    cities = $compactCities
    barangays = $compactBarangays
  }
  $json = ConvertTo-Json -InputObject $data -Depth 6 -Compress
  $bytes = [System.Text.UTF8Encoding]::new($false).GetBytes($json)
  $stream = [System.IO.File]::Create($temp)
  try {
    $gzip = [System.IO.Compression.GZipStream]::new($stream, [System.IO.Compression.CompressionMode]::Compress)
    try { $gzip.Write($bytes, 0, $bytes.Length) } finally { $gzip.Dispose() }
  } finally { $stream.Dispose() }

  $checkStream = [System.IO.File]::OpenRead($temp)
  try {
    $checkGzip = [System.IO.Compression.GZipStream]::new($checkStream, [System.IO.Compression.CompressionMode]::Decompress)
    try {
      $check = [System.IO.StreamReader]::new($checkGzip, [System.Text.Encoding]::UTF8)
      try {
        $decoded = $check.ReadToEnd() | ConvertFrom-Json
        if ($decoded.regions.Count -ne $regions.Count -or $decoded.barangays.Count -ne $barangays.Count) {
          throw 'The downloaded PSGC catalog failed its count check.'
        }
      } finally { $check.Dispose() }
    } finally { $checkGzip.Dispose() }
  } finally { $checkStream.Dispose() }

  Move-Item -LiteralPath $temp -Destination $target -Force
  $size = (Get-Item $target).Length
  Write-Output "PSGC catalog saved: $($regions.Count) regions, $($provinces.Count) provinces, $($cities.Count) cities/municipalities, $($barangays.Count) barangays ($size compressed bytes)."
  Write-Output "Source: $source"
} catch {
  if (Test-Path $temp) { Remove-Item -LiteralPath $temp -Force }
  throw
}
