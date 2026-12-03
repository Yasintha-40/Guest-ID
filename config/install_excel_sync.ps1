$ErrorActionPreference = 'Stop'
$taskName = 'Guest-ID Excel Auto Sync'
$worker = Join-Path $PSScriptRoot 'run_excel_sync.cmd'
if (!(Test-Path -LiteralPath $worker)) { throw 'Sync launcher was not found.' }
& schtasks.exe /Create /TN $taskName /SC MINUTE /MO 1 /TR ('"' + $worker + '"') /IT /F
if ($LASTEXITCODE -ne 0) { throw 'Could not register the scheduled task. Run this script from the Windows account that can access the workbooks.' }
Write-Host 'Scheduled task installed. It runs once per minute while this Windows user is signed in.'
