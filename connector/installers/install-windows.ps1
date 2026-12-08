# Personal AI OS Native Companion — Windows Installer Foundation
# Requires Python 3.11+ on PATH. Installs launcher, HKCU custom URI handler, and optional login autostart.
param(
    [switch]$Autostart
)

$ErrorActionPreference = "Stop"
$RepoRoot = (Resolve-Path (Join-Path $PSScriptRoot "..\..")).Path
$InstallDir = Join-Path $env:LOCALAPPDATA "PersonalAiOs"
$StateDir = Join-Path $env:LOCALAPPDATA "PersonalAiOs\state"
New-Item -ItemType Directory -Force -Path $InstallDir, $StateDir | Out-Null

$Launcher = Join-Path $InstallDir "personal-ai-companion.cmd"
$LauncherBody = "@echo off`r`nset PYTHONPATH=$RepoRoot`r`npython -m connector.companion --state-dir `"$StateDir`" %*`r`n"
Set-Content -Path $Launcher -Value $LauncherBody -Encoding ASCII

# Register HKCU personal-ai-os:// protocol handler (no admin privileges required).
$ProtoKey = "HKCU:\Software\Classes\personal-ai-os"
New-Item -Path "$ProtoKey\shell\open\command" -Force | Out-Null
Set-ItemProperty -Path $ProtoKey -Name "(Default)" -Value "URL:Personal AI OS Companion"
Set-ItemProperty -Path $ProtoKey -Name "URL Protocol" -Value ""
Set-ItemProperty -Path "$ProtoKey\shell\open\command" -Name "(Default)" -Value "`"$Launcher`" uri `"%1`""

if ($Autostart) {
    $RunKey = "HKCU:\Software\Microsoft\Windows\CurrentVersion\Run"
    Set-ItemProperty -Path $RunKey -Name "PersonalAiOsCompanion" -Value "`"$Launcher`" start"
}

Write-Output "Installed Windows companion foundation at $Launcher"
