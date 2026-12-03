$ErrorActionPreference = 'Stop'
try {
    $inputData = [Text.Encoding]::UTF8.GetString([Convert]::FromBase64String([Console]::In.ReadToEnd().Trim())) | ConvertFrom-Json
    $builder = New-Object System.Data.OleDb.OleDbConnectionStringBuilder
    $builder.Provider = 'Microsoft.ACE.OLEDB.12.0'
    $builder['Data Source'] = $inputData.path
    $builder['Extended Properties'] = 'Excel 8.0;HDR=YES;IMEX=1'
    $builder['Mode'] = 'Read'
    $db = New-Object System.Data.OleDb.OleDbConnection($builder.ConnectionString)
    $db.Open()
    $sheets = @($db.GetSchema('Tables').Rows | ForEach-Object { ([string]$_.TABLE_NAME).Trim("'") } | Where-Object { $_.EndsWith('$') })
    $sheet = if ($inputData.sheet) { $sheets | Where-Object { $_ -eq ($inputData.sheet + '$') } | Select-Object -First 1 } else { $sheets | Select-Object -First 1 }
    if (!$sheet -or $sheet.Contains(']')) { throw 'Worksheet not found. Check the sheet name in Excel Settings.' }
    $cmd = $db.CreateCommand()
    $cmd.CommandText = "SELECT * FROM [$sheet]"
    $reader = $cmd.ExecuteReader()
    $rows = New-Object System.Collections.Generic.List[object]
    $headers = for ($i = 0; $i -lt $reader.FieldCount; $i++) { $reader.GetName($i) }
    $rows.Add(@($headers))
    while ($reader.Read()) {
        $row = for ($i = 0; $i -lt $reader.FieldCount; $i++) {
            $value = $reader.GetValue($i)
            if ($value -is [DateTime]) { $value.ToString('yyyy-MM-dd') } elseif ($value -is [DBNull]) { '' } else { [string]$value }
        }
        $rows.Add(@($row))
    }
    [Console]::OutputEncoding = New-Object System.Text.UTF8Encoding($false)
    [Console]::Write(($rows | ConvertTo-Json -Depth 4 -Compress))
} catch { [Console]::Error.WriteLine($_.Exception.Message); exit 1 }
finally { if ($reader) { $reader.Close() }; if ($db) { $db.Dispose() } }
