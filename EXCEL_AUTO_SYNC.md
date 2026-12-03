# Automatic Excel sync on Windows

Excel Settings stores a workbook path and optional worksheet name per category or province. To follow edits to the original workbook, enter its full server-accessible path (prefer a UNC network path such as `\\server\share\guides.xlsx` for shared files). An uploaded file is a copy: later edits to the original file do not change that copy.

Install the scheduled task once from a PowerShell session on the XAMPP computer, signed in as the Windows user who can read those workbooks:

```powershell
powershell.exe -NoProfile -ExecutionPolicy Bypass -File "C:\xampp\htdocs\Guest-ID\config\install_excel_sync.ps1"
```

Replace `C:\xampp\htdocs\Guest-ID` above with the actual project path if different. The task checks every minute while that user is signed in. MySQL and the workbook share must be available. The launcher finds PHP in the same XAMPP installation as this project (for example, `C:\xampp\php\php.exe`). XLS files require the Microsoft Access Database Engine OLE DB provider available to the PHP/PowerShell account. XLSX files use PHP's ZIP and SimpleXML extensions. Save and close the workbook if Excel or the provider prevents reading it. Unavailable files are retried on later runs; the Excel Settings page shows the last result or error. Reopen that page to refresh the status.

When a file changes, nonempty recognized cells update guides matched by Guide No or Guide ID, and new rows with names are added. Empty cells do not erase database values. Category/province mismatches, invalid dates, and duplicate IDs are reported as issues. The sync never deletes database records. It re-applies all recognized, nonempty cells in a changed workbook, so edits made directly in the dashboard may be overwritten by older values in that workbook. Review issues and correct the workbook; the next file save triggers another sync.

To run a check manually, run `config\run_excel_sync.cmd` inside the project folder. To remove the task: `schtasks /Delete /TN "Guest-ID Excel Auto Sync" /F`.
