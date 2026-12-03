<?php
require_once __DIR__ . '/../auth/import_xlsx.php';
require_once __DIR__ . '/storage.php';

function sync_workbook($pdo, $path, $sheet, $key) {
    if (!is_file($path)) throw new Exception('Workbook is not available to the server.');
    $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
    $date1904 = false;
    if ($extension === 'xlsx') {
        [$rows, $date1904] = import_xlsx_rows($path, $sheet);
    } elseif ($extension === 'xls') {
        $output = tempnam(sys_get_temp_dir(), 'guide_xls_');
        $errors = tempnam(sys_get_temp_dir(), 'guide_err_');
        if (!$output || !$errors) throw new Exception('Could not create temporary files.');
        try {
            $process = proc_open(['powershell.exe', '-NoProfile', '-NonInteractive', '-ExecutionPolicy', 'RemoteSigned', '-File', __DIR__ . '/read_workbook.ps1'], [['pipe','r'], ['file',$output,'w'], ['file',$errors,'w']], $pipes);
            if (!is_resource($process)) throw new Exception('Could not start the XLS reader.');
            fwrite($pipes[0], base64_encode(json_encode(['path'=>$path, 'sheet'=>$sheet], JSON_THROW_ON_ERROR))); fclose($pipes[0]);
            $deadline = microtime(true) + 45;
            while (($status = proc_get_status($process))['running']) {
                if (microtime(true) > $deadline) { proc_terminate($process); proc_close($process); throw new Exception('XLS reader timed out. Check the workbook and Microsoft Access Database Engine.'); }
                usleep(100000);
            }
            $exit = $status['exitcode']; proc_close($process);
            if ($exit !== 0) throw new Exception('Could not read XLS workbook: ' . trim(file_get_contents($errors)));
            $rows = json_decode(file_get_contents($output), true, 512, JSON_THROW_ON_ERROR);
        } finally { @unlink($output); @unlink($errors); }
    } else throw new Exception('Only XLS and XLSX workbooks are supported.');

    $header = array_shift($rows);
    if (!$header) throw new Exception('The worksheet is empty.');
    $indexes = [];
    foreach ($header as $i => $value) {
        $name = preg_replace('/[^a-z0-9]/', '', strtolower(trim((string)$value)));
        if ($name !== '' && !isset($indexes[$name])) $indexes[$name] = $i;
    }
    $mapping = ['guide_id'=>['guideno','guideid'], 'name_initials'=>['namewithinitials'], 'name_nick'=>['nickname'], 'nic'=>['nic'], 'address1'=>['address01','address1'], 'address2'=>['address02','address2'], 'languages'=>['language','languages'], 'site'=>['site'], 'reg_date'=>['registrationdate','registationdate','regdate'], 'expiry_date'=>['expirydate','expirationdate']];
    $columns = [];
    foreach ($mapping as $field => $aliases) foreach ($aliases as $alias) if (isset($indexes[$alias])) { $columns[$field] = $indexes[$alias]; break; }
    if (!isset($columns['guide_id'])) throw new Exception('Worksheet needs a Guide No or Guide ID column.');
    $parts = explode(':', $key, 2); $category = $parts[0]; $province = isset($parts[1]) ? (int)$parts[1] : null;
    $prefix = ['National'=>'N','Chauffeur'=>'C','Area'=>'A','Site'=>'S'][$category] ?? null;
    if (!$prefix) throw new Exception('Invalid workbook category.');
    $lookup = $pdo->prepare("SELECT g.*, t.type_name FROM guides g JOIN guide_types t ON t.id=g.guide_type_id WHERE UPPER(REPLACE(REPLACE(g.guide_id, ' ', ''), CHAR(194,160), '')) = ?");
    $type = $pdo->prepare('SELECT id FROM guide_types WHERE type_name=?'); $type->execute([$category]); $typeId = $type->fetchColumn();
    if (!$typeId) throw new Exception('Guide category is missing.');
    $result = ['added'=>0,'updated'=>0,'unchanged'=>0,'issues'=>[]]; $seen = [];
    foreach ($rows as $number => $row) {
        $id = guide_id_clean($row[$columns['guide_id']] ?? '');
        if ($id === '') continue;
        $line = $number + 2;
        if (!preg_match('/^' . $prefix . '-[0-9]+$/D', $id)) { $result['issues'][] = "Row $line: invalid guide ID $id."; continue; }
        if (isset($seen[$id])) { $result['issues'][] = "Row $line: duplicate guide ID $id in workbook."; continue; }
        $seen[$id] = true;
        $lookup->execute([$id]); $matches = $lookup->fetchAll(PDO::FETCH_ASSOC);
        if (count($matches) > 1) { $result['issues'][] = "Row $line ($id): duplicate IDs in database."; continue; }
        $existing = $matches[0] ?? null;
        if ($existing && ($existing['type_name'] !== $category || ($province && (int)$existing['province_id'] !== $province))) { $result['issues'][] = "Row $line ($id): category or province differs from this workbook."; continue; }
        $values = []; $invalid = false;
        foreach ($columns as $field => $index) {
            if ($field === 'guide_id' || !isset($row[$index])) continue;
            $value = trim((string)$row[$index]);
            // Blank spreadsheet cells leave existing data intact.
            if ($value === '') continue;
            if (in_array($field, ['reg_date','expiry_date'], true)) {
                $parsed = null;
                if ($extension === 'xlsx' && is_numeric($value) && (float)$value > 0 && (float)$value < 2958466) { $days=(int)$value; $base=new DateTimeImmutable($date1904 ? '1904-01-01' : ($days < 60 ? '1899-12-31' : '1899-12-30')); $parsed=$base->modify('+' . $days . ' days')->format('Y-m-d'); }
                if (!$parsed) foreach (['!Y-m-d','!d/m/Y','!d.m.Y','!Y/m/d'] as $format) { $d=DateTimeImmutable::createFromFormat($format,$value); $err=DateTimeImmutable::getLastErrors(); if ($d && (!$err || (!$err['warning_count'] && !$err['error_count']))) { $parsed=$d->format('Y-m-d'); break; } }
                if (!$parsed) { $result['issues'][] = "Row $line ($id): invalid $field."; $invalid=true; break; }
                $value = $parsed;
            }
            $values[$field] = $value;
        }
        if ($invalid) continue;
        if (!$existing && empty($values['name_initials'])) { $result['issues'][] = "Row $line ($id): name is required for a new guide."; continue; }
        try {
            if ($existing) {
                $changes = array_filter($values, function ($value, $field) use ($existing) { return (string)($existing[$field] ?? '') !== $value; }, ARRAY_FILTER_USE_BOTH);
                if (!$changes) { $result['unchanged']++; continue; }
                $sets = array_map(function ($field) { return "$field = ?"; }, array_keys($changes));
                $stmt=$pdo->prepare('UPDATE guides SET ' . implode(', ', $sets) . ' WHERE id=?'); $stmt->execute(array_merge(array_values($changes), [$existing['id']])); $result['updated']++;
            } else {
                $values = array_merge(['guide_id'=>$id,'guide_type_id'=>$typeId,'province_id'=>$province,'status'=>'Pending'], $values);
                $stmt=$pdo->prepare('INSERT INTO guides (' . implode(',', array_keys($values)) . ') VALUES (' . implode(',', array_fill(0,count($values),'?')) . ')'); $stmt->execute(array_values($values)); $result['added']++;
            }
        } catch (PDOException $e) { $result['issues'][] = "Row $line ($id): could not save; check the field values."; }
    }
    return $result;
}
