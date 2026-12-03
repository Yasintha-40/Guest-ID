<?php
/** Read rows from the first worksheet of an XLSX workbook. */
function import_xlsx_rows($path, $sheetName = '') {
    if (!class_exists('ZipArchive')) throw new Exception('Excel import requires the PHP ZIP extension.');
    $zip = new ZipArchive();
    if ($zip->open($path) !== true) throw new Exception('Could not open the Excel workbook.');
    try {
        $read = function ($name) use ($zip) {
            $stat = $zip->statName($name);
            if (!$stat) return null;
            if ($stat['size'] > 50 * 1024 * 1024) throw new Exception('Excel workbook content is too large.');
            return $zip->getFromName($name);
        };
        $xml = function ($content) {
            if ($content === null || $content === false) return null;
            $previous = libxml_use_internal_errors(true);
            try { $result = simplexml_load_string($content, 'SimpleXMLElement', LIBXML_NONET | LIBXML_COMPACT); }
            finally { libxml_clear_errors(); libxml_use_internal_errors($previous); }
            if ($result === false) throw new Exception('Excel workbook contains invalid XML.');
            return $result;
        };
        $workbook = $xml($read('xl/workbook.xml'));
        $rels = $xml($read('xl/_rels/workbook.xml.rels'));
        if (!$workbook || !$rels || !isset($workbook->sheets->sheet[0])) throw new Exception('Excel workbook has no worksheets.');
        $sheet = $workbook->sheets->sheet[0];
        if ($sheetName !== '') {
            $sheet = null;
            foreach ($workbook->sheets->sheet as $candidate) if ((string)$candidate['name'] === $sheetName) { $sheet = $candidate; break; }
            if ($sheet === null) throw new Exception('Worksheet not found: ' . $sheetName);
        }
        $rid = (string)$sheet->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')->id;
        $target = null;
        foreach ($rels->Relationship as $rel) if ((string)$rel['Id'] === $rid) { $target = (string)$rel['Target']; break; }
        if (!$target) throw new Exception('Could not find the first worksheet.');
        $target = ltrim($target, '/');
        if (strpos($target, 'xl/') !== 0) $target = 'xl/' . $target;
        if (strpos($target, '..') !== false) throw new Exception('Invalid worksheet path.');
        $worksheet = $xml($read($target));
        if (!$worksheet) throw new Exception('Could not read the first worksheet.');
        $strings = [];
        $shared = $xml($read('xl/sharedStrings.xml'));
        if ($shared) foreach ($shared->si as $item) { $parts = $item->xpath('.//*[local-name()="t"]'); $strings[] = implode('', array_map('strval', $parts ?: [])); }
        $rows = [];
        foreach ($worksheet->sheetData->row as $row) {
            $values = []; $next = 0;
            foreach ($row->c as $cell) {
                $ref = (string)$cell['r'];
                if (preg_match('/^([A-Z]+)/i', $ref, $m)) { $col = 0; foreach (str_split(strtoupper($m[1])) as $letter) $col = $col * 26 + ord($letter) - 64; $next = $col - 1; }
                if ($next > 16383) throw new Exception('Invalid Excel column.');
                $type = (string)$cell['t'];
                if ($type === 's') $value = $strings[(int)$cell->v] ?? '';
                elseif ($type === 'inlineStr') { $parts = $cell->xpath('.//*[local-name()="t"]'); $value = implode('', array_map('strval', $parts ?: [])); }
                else $value = (string)$cell->v;
                $values[$next++] = $value;
            }
            $rows[] = $values;
        }
        return [$rows, (string)$workbook->workbookPr['date1904'] === '1'];
    } finally { $zip->close(); }
}
