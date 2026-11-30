<?php
function append_registered_guide($pdo, $guide) {
    $key = $guide['type_name'];
    if ($guide['province_id']) $key .= ':' . $guide['province_id'];
    $query = $pdo->prepare('SELECT file_path, sheet_name FROM excel_settings WHERE setting_key = ?');
    $query->execute([$key]);
    $settings = $query->fetch(PDO::FETCH_ASSOC);
    if (!$settings) return false;

    $fields = ['guideno'=>$guide['guide_id'], 'guideid'=>$guide['guide_id'], 'category'=>$guide['type_name'],
        'province'=>$guide['province_name'], 'namewithinitials'=>$guide['name_initials'], 'nickname'=>$guide['name_nick'],
        'nic'=>$guide['nic'], 'site'=>$guide['site'], 'address01'=>$guide['address1'], 'address1'=>$guide['address1'],
        'address02'=>$guide['address2'], 'address2'=>$guide['address2'], 'language'=>$guide['languages'],
        'languages'=>$guide['languages'], 'status'=>$guide['status']];
    $payload = json_encode(['path'=>$settings['file_path'], 'sheet'=>$settings['sheet_name'], 'fields'=>$fields], JSON_THROW_ON_ERROR);
    $lock = $pdo->prepare('SELECT GET_LOCK(?, 10)');
    $lock->execute(['excel_' . sha1(strtolower($settings['file_path']))]);
    if ((int)$lock->fetchColumn() !== 1) throw new Exception('Workbook busy. Try again.');
    run_guide_workbook($settings, $payload);
    return true;
}

function run_guide_workbook($settings, $payload) {
    $command = ['powershell.exe', '-NoProfile', '-NonInteractive', '-ExecutionPolicy', 'RemoteSigned', '-File', __DIR__.'/append_excel.ps1'];
    if (strtolower(pathinfo($settings['file_path'], PATHINFO_EXTENSION)) === 'xlsx') {
        $command = ['C:/Python313/python.exe', __DIR__.'/append_xlsx.py'];
    }
    $process = proc_open($command, [['pipe','r'], ['pipe','w'], ['pipe','w']], $pipes);
    if (!is_resource($process)) throw new Exception('Could not start the Excel writer.');
    fwrite($pipes[0], base64_encode($payload));
    fclose($pipes[0]);
    $deadline = microtime(true) + 25;
    while (($status = proc_get_status($process))['running']) {
        if (microtime(true) > $deadline) {
            proc_terminate($process);
            fclose($pipes[1]);
            fclose($pipes[2]);
            proc_close($process);
            throw new Exception('Workbook timed out. Check the shared drive and close the workbook before retrying.');
        }
        usleep(50000);
    }
    $output = trim(stream_get_contents($pipes[1]));
    fclose($pipes[1]);
    $detail = trim(stream_get_contents($pipes[2]));
    fclose($pipes[2]);
    proc_close($process);
    if ($status['exitcode'] !== 0) throw new Exception('Check Excel workbook ' . basename($settings['file_path']) . '. ' . $detail);
    return $output;
}


function allocate_guide_number($pdo, $category, $prefix) {
    // Held on this request's connection through workbook save and database commit.
    $lock = $pdo->prepare('SELECT GET_LOCK(?, 30)');
    $lock->execute(['guide_registration_' . $prefix]);
    if ((int)$lock->fetchColumn() !== 1) throw new Exception('Another registration is in progress. Please retry.');

    $highest = 0;
    foreach ($pdo->query('SELECT guide_id FROM guides')->fetchAll(PDO::FETCH_COLUMN) as $existing) {
        if (preg_match('/^' . $prefix . '-([0-9]+)$/D', guide_id_clean($existing), $number)) {
            $highest = max($highest, (int)$number[1]);
        }
    }
    $settings = $pdo->prepare('SELECT DISTINCT file_path, sheet_name FROM excel_settings WHERE setting_key = ? OR setting_key LIKE ?');
    $settings->execute([$category, $category . ':%']);
    foreach ($settings->fetchAll(PDO::FETCH_ASSOC) as $book) {
        $payload = json_encode(['path'=>$book['file_path'], 'sheet'=>$book['sheet_name'], 'prefix'=>$prefix], JSON_THROW_ON_ERROR);
        $number = run_guide_workbook($book, $payload);
        if (!ctype_digit($number)) throw new Exception('Could not read the highest guide number from the workbook.');
        $highest = max($highest, (int)$number);
    }
    if ($highest >= PHP_INT_MAX) throw new Exception('Guide number exceeds the supported range.');
    return $prefix . '-' . str_pad((string)($highest + 1), 4, '0', STR_PAD_LEFT);
}
