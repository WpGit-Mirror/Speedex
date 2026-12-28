<#
.SYNOPSIS
    Build a local versioned archive ZIP for Speedex in docs/tags archive/YYYY-MM/YYYY-MM-DD/.
.DESCRIPTION
    Packages only src/ contents + LICENSE (+ readme.txt inside src/) into a WordPress-installable
    ZIP rooted at speedex/. Strictly local-only; never committed or pushed to GitHub.
#>
[CmdletBinding()]
param(
    [string]$Version = '',
    [string]$Date = ''
)

$ErrorActionPreference = 'Stop'
Add-Type -AssemblyName System.IO.Compression.FileSystem

$RootDir = Resolve-Path (Join-Path $PSScriptRoot '..')
$SrcDir = Join-Path $RootDir 'src'
$MainPhp = Join-Path $SrcDir 'speedex.php'
$LicensePath = Join-Path $RootDir 'LICENSE'

if (-not (Test-Path $MainPhp)) {
    throw "Missing main plugin file: $MainPhp"
}
if (-not (Test-Path $LicensePath)) {
    throw "Missing LICENSE file: $LicensePath"
}

if ([string]::IsNullOrWhiteSpace($Version)) {
    $content = Get-Content -Path $MainPhp -Raw -Encoding UTF8
    if ($content -match "define\(\s*'SPEEDEX_VERSION',\s*'([^']+)'\s*\)") {
        $Version = $Matches[1]
    } else {
        throw "Could not detect SPEEDEX_VERSION from $MainPhp"
    }
}

$dt = if ([string]::IsNullOrWhiteSpace($Date)) { Get-Date } else { [datetime]::Parse($Date) }
$monthFolder = $dt.ToString('yyyy-MM')
$dayFolder = $dt.ToString('yyyy-MM-dd')

$archiveDir = Join-Path $RootDir "docs\tags archive\$monthFolder\$dayFolder"
New-Item -ItemType Directory -Path $archiveDir -Force | Out-Null

$zipPath = Join-Path $archiveDir "Speedex-$Version.zip"
if (Test-Path $zipPath) {
    Remove-Item -Path $zipPath -Force
}

$tempStage = Join-Path ([System.IO.Path]::GetTempPath()) ("speedex-archive-" + [System.Guid]::NewGuid().ToString('N'))
$pluginStage = Join-Path $tempStage 'speedex'
try {
    New-Item -ItemType Directory -Path $pluginStage -Force | Out-Null
    Copy-Item -Path (Join-Path $SrcDir '*') -Destination $pluginStage -Recurse -Force
    Copy-Item -Path $LicensePath -Destination (Join-Path $pluginStage 'LICENSE') -Force

    [System.IO.Compression.ZipFile]::CreateFromDirectory(
        $tempStage,
        $zipPath,
        [System.IO.Compression.CompressionLevel]::Optimal,
        $false
    )

    $info = Get-Item $zipPath
    Write-Output "Created archive: $zipPath ($($info.Length) bytes)"
}
finally {
    if (Test-Path $tempStage) {
        Remove-Item -Path $tempStage -Recurse -Force
    }
}
