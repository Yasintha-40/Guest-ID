$ErrorActionPreference = 'Stop'
if (-not [Environment]::UserInteractive) { throw 'Windows folder selection requires an interactive desktop session.' }
Add-Type -AssemblyName System.Windows.Forms
$dialog = New-Object System.Windows.Forms.FolderBrowserDialog
$dialog.Description = 'Select the existing guide photo or QR folder'
$dialog.ShowNewFolderButton = $false
try {
    if ($dialog.ShowDialog() -eq [System.Windows.Forms.DialogResult]::OK) {
        [Console]::Write([Convert]::ToBase64String([Text.Encoding]::UTF8.GetBytes($dialog.SelectedPath)))
    }
} finally { $dialog.Dispose() }
