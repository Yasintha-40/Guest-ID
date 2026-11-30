<?php
require __DIR__.'/../config/db.php'; require __DIR__.'/../config/storage.php'; require __DIR__.'/import_xlsx.php';
function h($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
$errors=[]; $added=0; $duplicates=0;
try {
 if ($_SERVER['REQUEST_METHOD'] !== 'POST') throw new Exception('Submit the import form.');
 $category = $_POST['category'] ?? ''; $province = (int)($_POST['province'] ?? 0);
 $prefixes=['National'=>'N','Chauffeur'=>'C','Area'=>'A','Site'=>'S'];
 if (!isset($prefixes[$category])) throw new Exception('Select a valid guide category.');
 $stmt=$pdo->prepare('SELECT id FROM guide_types WHERE type_name=?'); $stmt->execute([$category]); $typeId=$stmt->fetchColumn();
 if (!$typeId) throw new Exception('Guide category is missing from the database.');
 if (in_array($category,['Area','Site'],true) && !$province) throw new Exception('Select a province for Area or Site guides.');
 $stmt=$pdo->prepare('SELECT province_name FROM provinces WHERE id=?'); $stmt->execute([$province]); $provinceName=$stmt->fetchColumn();
 if ($province && !$provinceName) throw new Exception('Invalid province.');
 $file=$_FILES['import_file'] ?? null;
 if (!$file || $file['error'] !== UPLOAD_ERR_OK || $file['size'] > 10*1024*1024) throw new Exception('Upload a CSV or XLSX file no larger than 10 MB.');
 $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
 $date1904 = false;
 if ($extension === 'csv') {
  $handle = fopen($file['tmp_name'], 'r');
  if (!$handle) throw new Exception('Could not read the CSV file.');
  $rows = []; while (($row = fgetcsv($handle)) !== false) $rows[] = $row; fclose($handle);
 } elseif ($extension === 'xlsx') {
  [$rows, $date1904] = import_xlsx_rows($file['tmp_name']);
 } else throw new Exception('Upload a CSV or XLSX file. For older XLS files, save the workbook as XLSX first.');
 $headers = array_shift($rows);
 if (!$headers) throw new Exception('The file is empty.');
 $normalize=function($s){ return preg_replace('/[^a-z0-9]/','',strtolower(preg_replace('/^\xEF\xBB\xBF/','',trim($s)))); };
 $idx=[]; foreach($headers as $i=>$header) { $key=$normalize($header); if ($key !== '' && !isset($idx[$key])) $idx[$key]=$i; }
 if (!isset($idx['guideno']) && !isset($idx['guideid'])) throw new Exception('The file must contain a Guide No or Guide ID column.');
 if (!isset($idx['namewithinitials'])) throw new Exception('The file must contain a Name with Initials column.');
 $get=function($row,$keys) use ($idx) { foreach($keys as $key) if(isset($idx[$key])) return trim($row[$idx[$key]] ?? ''); return ''; };
 $insert=$pdo->prepare('INSERT INTO guides (guide_id,guide_type_id,province_id,site,name_initials,name_nick,nic,address1,address2,reg_date,languages,image_path,qr_code_path,status) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
 $check=$pdo->prepare("SELECT id FROM guides WHERE UPPER(REPLACE(REPLACE(guide_id, ' ', ''), CHAR(194,160), '')) = ? LIMIT 1");
 $rowNumber=1;
 foreach ($rows as $row) {
  $rowNumber++; if (!array_filter($row, function($v){return trim($v)!=='';})) continue;
  $id=guide_id_clean($get($row,['guideno','guideid'])); $name=$get($row,['namewithinitials']);
  if (!preg_match('/^'.$prefixes[$category].'-[0-9]+$/',$id) || !$name) { $errors[]="Row $rowNumber: invalid guide number or missing name."; continue; }
  $rowCategory=$get($row,['category']); if ($rowCategory && stripos($rowCategory,$category)===false) { $errors[]="Row $rowNumber ($id): category does not match selection."; continue; }
  $rowProvince=$get($row,['province']);
  if ($provinceName && $rowProvince && strcasecmp(trim(str_ireplace('province','',$rowProvince)), $provinceName)!==0) { $errors[]="Row $rowNumber ($id): province does not match selection."; continue; }
  $date=$get($row,['registrationdate','registationdate']); $parsed=null;
  if ($date && $extension === 'xlsx' && is_numeric($date) && (float)$date > 0 && (float)$date < 2958466) { $days = (int)$date; $base = new DateTimeImmutable($date1904 ? '1904-01-01' : ($days < 60 ? '1899-12-31' : '1899-12-30')); $parsed = $base->modify('+' . $days . ' days')->format('Y-m-d'); }
  if ($date && !$parsed) { $date = str_replace(',', '.', $date); foreach(['!d.m.Y','!d/m/Y','!Y-m-d','!Y.m.d','!Y/m/d'] as $format) { $d=DateTime::createFromFormat($format,$date); $errs=DateTime::getLastErrors(); if ($d && (!$errs || (!$errs['warning_count'] && !$errs['error_count'])) && preg_match('/^(?:\d{4}[.\/-]\d{1,2}[.\/-]\d{1,2}|\d{1,2}[.\/]\d{1,2}[.\/]\d{4})$/', $date)) { $parsed=$d->format('Y-m-d'); break; } } if (!$parsed) { $errors[]="Row $rowNumber ($id): invalid registration date."; continue; } }
  $check->execute([$id]); if ($check->fetchColumn()) { $duplicates++; continue; }
  try { $insert->execute([$id,$typeId,$province ?: null,$get($row,['site']),$name,$get($row,['nickname']),$get($row,['nic']),$get($row,['address01','address1']),$get($row,['address02','address2']),$parsed,$get($row,['language','languages']),$get($row,['image']),$get($row,['qrcode']),$get($row,['status']) ?: 'Pending']); $added++; }
  catch (PDOException $e) { if ($e->getCode()==='23000') $duplicates++; else { $errors[]="Row $rowNumber ($id): database error."; } }
 }
} catch (Throwable $e) { $errors[]=$e->getMessage(); }
?><!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Import results</title><link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet"><link rel="stylesheet" href="../assets/css/app-pages.css"></head>
<body class="app-page"><header class="app-header"><div class="app-header-inner"><a class="app-brand" href="../public/dashboard.php"><img src="../img/company_logo.png" alt="SLTDA logo"><span><span class="app-brand-title">TOUR GUIDE ID MANAGEMENT SYSTEM</span><span class="app-brand-subtitle">Official Administrative Portal</span></span></a><a class="btn btn-outline-light btn-sm" href="../public/dashboard.php">&larr; Dashboard</a></div></header>
<main class="container py-4"><section class="card result-card"><h1 class="h2">Import results</h1><p class="text-muted mb-0">Review the results of your batch import.</p><div class="result-counts"><div class="result-count"><strong><?= $added ?></strong>Added</div><div class="result-count"><strong><?= $duplicates ?></strong>Existing records skipped</div><div class="result-count"><strong><?= count($errors) ?></strong>Issues</div></div><?php if($errors): ?><div class="alert alert-warning"><h2 class="h5">Rows requiring attention</h2><ul class="mb-0"><?php foreach($errors as $error): ?><li><?= h($error) ?></li><?php endforeach; ?></ul></div><?php endif; ?><div><a class="btn btn-primary" href="../public/dashboard.php">Return to dashboard</a></div></section></main></body></html>
