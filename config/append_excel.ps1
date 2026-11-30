$ErrorActionPreference = 'Stop'
try {
    $inputData = [Text.Encoding]::UTF8.GetString([Convert]::FromBase64String([Console]::In.ReadToEnd().Trim())) | ConvertFrom-Json
    $path = $inputData.path
    if (![IO.File]::Exists($path)) { throw 'Workbook unavailable. Check the path and Apache permissions.' }
    $format = switch ([IO.Path]::GetExtension($path).ToLowerInvariant()) {
        '.xlsx' { 'Excel 12.0 Xml' }
        '.xls' { 'Excel 8.0' }
        default { throw 'Choose an XLS or XLSX workbook.' }
    }
    $builder = New-Object System.Data.OleDb.OleDbConnectionStringBuilder
    $builder.Provider = 'Microsoft.ACE.OLEDB.12.0'
    $builder['Data Source'] = $path
    $builder['Extended Properties'] = "$format;HDR=YES"
    $builder['Mode'] = 'ReadWrite|Share Exclusive'
    if ($inputData.prefix) { $builder['Mode'] = 'Read' }
    $db = New-Object System.Data.OleDb.OleDbConnection($builder.ConnectionString)
    $db.Open()
    $sheets = @($db.GetSchema('Tables').Rows | ForEach-Object { ([string]$_.TABLE_NAME).Trim("'") } | Where-Object { $_.EndsWith('$') })
    $sheet = $sheets | Select-Object -First 1
    if ($inputData.sheet) { $sheet = $sheets | Where-Object { $_ -eq ($inputData.sheet + '$') } | Select-Object -First 1 }
    if (!$sheet -or $sheet.Contains(']')) { throw 'Check the worksheet name in Excel Settings.' }
    $cmd = $db.CreateCommand()
    $cmd.CommandText = "SELECT * FROM [$sheet] WHERE 1=0"
    $reader = $cmd.ExecuteReader()
    $names = @(); $values = @(); $guideColumn = $null; $hasName = $false
    for ($i=0; $i -lt $reader.FieldCount; $i++) {
        $column = $reader.GetName($i)
        $key = $column.ToLowerInvariant() -replace '[^a-z0-9]', ''
        if ($inputData.prefix) {
            if ($key -in 'guideid','guideno') { $guideColumn = $column }
            continue
        }
        $field = $inputData.fields.PSObject.Properties[$key]
        if (!$field -or $column.Contains(']')) { continue }
        if ($key -in 'guideid','guideno') { $guideColumn = $column }
        if ($key -eq 'namewithinitials') { $hasName = $true }
        if ([string]$field.Value -eq '') { continue }
        $names += "[$column]"
        $values += [string]$field.Value
    }
    $reader.Close()
    if ($inputData.prefix) {
        if (!$guideColumn) { throw 'Worksheet needs a Guide No or Guide ID header.' }
        $cmd.CommandText = "SELECT [$guideColumn] FROM [$sheet]"
        $reader = $cmd.ExecuteReader()
        $highest = [long]0
        while ($reader.Read()) {
            $id = ([string]$reader.GetValue(0)) -replace '\s', ''
            if ($id -match ('^' + $inputData.prefix + '-([0-9]+)$')) {
                $highest = [Math]::Max($highest, [long]$Matches[1])
            }
        }
        $reader.Close()
        [Console]::WriteLine($highest)
        return
    }
    if (!$guideColumn -or !$hasName) { throw 'Worksheet needs Guide No and Name with Initials headers.' }
    $cmd.CommandText = "SELECT COUNT(*) FROM [$sheet] WHERE [$guideColumn] = ?"
    [void]$cmd.Parameters.AddWithValue('id', $inputData.fields.guideno)
    if ([int]$cmd.ExecuteScalar() -eq 0) {
        $cmd.Parameters.Clear()
        $markers = foreach ($value in $values) { [void]$cmd.Parameters.AddWithValue('field' + $cmd.Parameters.Count, $value); '?' }
        $cmd.CommandText = "INSERT INTO [$sheet] (" + ($names -join ',') + ') VALUES (' + ($markers -join ',') + ')'
        [void]$cmd.ExecuteNonQuery()
    }
} catch { [Console]::Error.WriteLine($_.Exception.Message); exit 1 }
finally { if ($db) { $db.Dispose() } }
