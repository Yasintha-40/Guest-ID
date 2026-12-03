<?php
session_start();
require __DIR__.'/../config/db.php'; require __DIR__.'/../config/storage.php';
require __DIR__.'/../config/append_excel.php';
function h($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
$message=''; $error='';
if (empty($_SESSION['guide_directory_token'])) $_SESSION['guide_directory_token'] = bin2hex(random_bytes(32));
if (isset($_GET['deleted']) && $_GET['deleted'] === '1') $message = 'Guide deleted from the database. If the guide remains in a linked Excel workbook, a later sync may add it again.';
if ($_SERVER['REQUEST_METHOD']==='POST') {
 try {
  if (($_POST['action'] ?? '') === 'delete') {
   if (!hash_equals($_SESSION['guide_directory_token'], (string)($_POST['token'] ?? ''))) throw new Exception('Session expired. Refresh the page and try again.');
   $deleteId=filter_input(INPUT_POST, 'record_id', FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
   if (!$deleteId) throw new Exception('Invalid guide.');
   $stmt=$pdo->prepare('DELETE FROM guides WHERE id=?'); $stmt->execute([$deleteId]);
   if (!$stmt->rowCount()) throw new Exception('Guide not found.');
   $params=['q'=>trim((string)($_POST['return_q'] ?? '')), 'type'=>(int)($_POST['return_type'] ?? 0), 'page'=>max(1,(int)($_POST['return_page'] ?? 1)), 'deleted'=>1];
   header('Location: guides.php?' . http_build_query($params)); exit;
  }
  $type=(int)($_POST['type'] ?? 0); $province=(int)($_POST['province'] ?? 0); $name=trim($_POST['name'] ?? '');
  $stmt=$pdo->prepare('SELECT type_name FROM guide_types WHERE id=?'); $stmt->execute([$type]); $category=$stmt->fetchColumn(); $prefix=['National'=>'N','Chauffeur'=>'C','Area'=>'A','Site'=>'S'];
  if (!isset($prefix[$category]) || !$name || mb_strlen($name)>255) throw new Exception('Enter a valid category and name.');
  $id=guide_id_clean($_POST['guide_id'] ?? '');
  if (strlen($id)>50 || !preg_match('/^'.$prefix[$category].'-[0-9]+$/D', $id)) throw new Exception('Enter a guide number for the selected category, for example '.$prefix[$category].'-0001.');
  $stmt=$pdo->prepare("SELECT id FROM guides WHERE UPPER(REPLACE(REPLACE(guide_id, ' ', ''), CHAR(194,160), '')) = ? LIMIT 1");
  $stmt->execute([$id]);
  if ($stmt->fetchColumn()) throw new Exception('This guide number already exists.');
  if (!in_array($category,['Area','Site'],true)) $province=0;
  if (in_array($category,['Area','Site'],true) && !$province) throw new Exception('Province is required for Area and Site guides.');
  if ($province) { $stmt=$pdo->prepare('SELECT id FROM provinces WHERE id=?'); $stmt->execute([$province]); if (!$stmt->fetchColumn()) throw new Exception('Invalid province.'); }
  $nic=trim($_POST['nic'] ?? ''); if ($nic && !preg_match('/^(\d{9}[vVxX]|\d{12})$/',$nic)) throw new Exception('Enter a valid NIC (9 digits and V/X, or 12 digits).');
  $stmt=$pdo->prepare("INSERT INTO guides (guide_id,guide_type_id,province_id,site,name_initials,name_nick,nic,address1,address2,languages,status) VALUES (?,?,?,?,?,?,?,?,?,?, 'Pending')");
  $pdo->beginTransaction();
  $stmt->execute([$id,$type,$province ?: null,($category === 'Site' ? trim($_POST['site'] ?? '') : ''),$name,trim($_POST['nickname'] ?? ''),$nic,trim($_POST['address1'] ?? ''),trim($_POST['address2'] ?? ''),trim($_POST['languages'] ?? '')]); $guide=guide_row($pdo, $pdo->lastInsertId());
  $written=append_registered_guide($pdo, $guide);
  $pdo->commit();
  $message='Guide added successfully: '.$id.($written ? ' (Excel updated).' : ' (no Excel path configured).');
  $photo = $_FILES['photo'] ?? null;
  if ($photo && $photo['error'] !== UPLOAD_ERR_NO_FILE) {
      try {
          $imagePath = save_guide_photo($guide, $photo);
          $pdo->prepare('UPDATE guides SET image_path=? WHERE id=?')->execute([$imagePath, $guide['id']]);
      } catch (Throwable $photoError) {
          $error = 'Guide registered. Retry the photo from the dashboard. ' .
              ($photoError instanceof PDOException ? 'Could not update the photo reference.' : $photoError->getMessage());
      }
  }
 } catch(Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); $error=$e instanceof PDOException ? 'Could not add guide. Check the field lengths and whether the guide number already exists.' : $e->getMessage(); }
}
$types=$pdo->query('SELECT id,type_name FROM guide_types ORDER BY type_name')->fetchAll(PDO::FETCH_ASSOC); $provinces=$pdo->query('SELECT id,province_name FROM provinces ORDER BY province_name')->fetchAll(PDO::FETCH_ASSOC);
$q=trim($_GET['q'] ?? ''); $filter=(int)($_GET['type'] ?? 0); $page=max(1,(int)($_GET['page'] ?? 1)); $where='WHERE (g.guide_id LIKE ? OR g.name_initials LIKE ?)'; $params=['%'.$q.'%','%'.$q.'%']; if($filter){$where.=' AND g.guide_type_id=?';$params[]=$filter;}
$stmt=$pdo->prepare("SELECT COUNT(*) FROM guides g $where"); $stmt->execute($params); $total=(int)$stmt->fetchColumn(); $page=min($page,max(1,(int)ceil($total/50))); $offset=($page-1)*50;
$stmt=$pdo->prepare("SELECT g.id,g.guide_id,g.name_initials,g.site,g.status,t.type_name,p.province_name FROM guides g LEFT JOIN guide_types t ON t.id=g.guide_type_id LEFT JOIN provinces p ON p.id=g.province_id $where ORDER BY g.guide_id LIMIT 50 OFFSET $offset"); $stmt->execute($params); $rows=$stmt->fetchAll(PDO::FETCH_ASSOC);
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Guide directory</title><link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet"><link rel="stylesheet" href="../assets/css/app-pages.css"></head><body class="app-page"><header class="app-header"><div class="app-header-inner"><a class="app-brand" href="dashboard.php"><img src="../img/company_logo.png" alt="SLTDA logo"><span><span class="app-brand-title">TOUR GUIDE ID MANAGEMENT SYSTEM</span><span class="app-brand-subtitle">Official Administrative Portal</span></span></a><a class="btn btn-outline-light btn-sm" href="dashboard.php">&larr; Dashboard</a></div></header><main class="container py-4"><div class="d-flex flex-wrap gap-3 justify-content-between align-items-center mb-4"><div><h1 class="h2">Guide directory</h1><p class="text-muted mb-0">Search existing guides or register a new guide.</p></div><button class="btn btn-primary" data-bs-toggle="collapse" data-bs-target="#addGuide">Add guide</button></div><?php if($message): ?><div class="alert alert-success"><?=h($message)?></div><?php endif; ?><?php if($error): ?><div class="alert alert-danger"><?=h($error)?></div><?php endif; ?><div class="collapse <?= $error && ($_POST['action'] ?? '') !== 'delete' ? 'show' : '' ?>" id="addGuide"><form method="post" enctype="multipart/form-data" class="card card-body mb-4"><h2 class="h4">Register guide</h2><div class="row g-3"><div class="col-md-4"><label class="form-label">Category</label><select name="type" id="registerType" class="form-select" required><option value="">Select category</option><?php foreach($types as $t): ?><option value="<?=$t['id']?>" data-category="<?=h($t['type_name'])?>"><?=h($t['type_name'])?></option><?php endforeach; ?></select></div><div class="col-md-4" id="registerProvinceField" hidden><label class="form-label">Province (required for Area / Site)</label><select name="province" id="registerProvince" class="form-select" disabled><option value="">Select province</option><?php foreach($provinces as $p): ?><option value="<?=$p['id']?>"><?=h($p['province_name'])?></option><?php endforeach; ?></select></div><div class="col-md-4"><label class="form-label" for="guideNumber">Guide number</label><input id="guideNumber" name="guide_id" class="form-control" maxlength="50" value="<?=h($_POST['guide_id'] ?? '')?>" placeholder="e.g. N-0001" required><div class="form-text">Enter the number with its category prefix: N, C, A or S.</div></div><?php foreach(['name'=>'Name with initials','nickname'=>'Nickname','nic'=>'NIC','site'=>'Site','address1'=>'Address line 1','address2'=>'Address line 2','languages'=>'Languages'] as $key=>$label): ?><div class="col-md-4" <?= $key==='site' ? 'id="registerSiteField" hidden' : '' ?>><label class="form-label"><?=h($label)?></label><input name="<?=h($key)?>" class="form-control" <?= $key==='name'?'required':'' ?> <?= $key==='site'?'disabled':'' ?>></div><?php endforeach; ?>
<div class="col-md-4">
    <label class="form-label" for="guidePhoto">Guide photo (optional)</label>
    <input type="file" id="guidePhoto" name="photo" class="form-control" accept="image/jpeg,image/png,image/webp" aria-describedby="guidePhotoHelp">
    <div class="form-text" id="guidePhotoHelp">JPEG, PNG or WebP, up to 5 MB.</div>
</div></div><div class="mt-3"><button class="btn btn-primary">Save guide</button></div></form></div><form class="row g-2 mb-3"><div class="col-md-6"><input class="form-control" name="q" value="<?=h($q)?>" placeholder="Search by guide number or name"></div><div class="col-md-3"><select name="type" class="form-select"><option value="">All categories</option><?php foreach($types as $t): ?><option value="<?=$t['id']?>" <?=$filter===(int)$t['id']?'selected':''?>><?=h($t['type_name'])?></option><?php endforeach; ?></select></div><div class="col-md-3"><button class="btn btn-primary">Search</button></div></form><p class="text-muted"><?= $total ?> guides found</p><div class="table-responsive bg-white rounded shadow-sm"><table class="table table-hover mb-0"><thead><tr><th>Guide number</th><th>Name</th><th>Category</th><th>Province</th><th>Site</th><th>Status</th><th>Actions</th></tr></thead><tbody><?php foreach($rows as $row): ?><tr><?php foreach(['guide_id','name_initials','type_name','province_name','site','status'] as $key): ?><td><?=h($row[$key])?></td><?php endforeach; ?><td><div class="d-flex gap-2 flex-nowrap"><?php $viewUrl='dashboard.php?' . http_build_query(['id'=>$row['guide_id'],'type'=>$row['type_name']]); ?><a class="btn btn-sm btn-outline-primary" href="<?=h($viewUrl)?>">View</a><a class="btn btn-sm btn-outline-primary" href="<?=h($viewUrl . '&edit=1')?>">Update</a><form method="post" class="delete-guide-form" data-guide="<?=h($row['guide_id'])?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="token" value="<?=h($_SESSION['guide_directory_token'])?>"><input type="hidden" name="record_id" value="<?=(int)$row['id']?>"><input type="hidden" name="return_q" value="<?=h($q)?>"><input type="hidden" name="return_type" value="<?=$filter?>"><input type="hidden" name="return_page" value="<?=$page?>"><button type="submit" class="btn btn-sm btn-outline-danger">Delete</button></form></div></td></tr><?php endforeach; ?></tbody></table></div><div class="d-flex gap-2 mt-3"><?php foreach(['Previous'=>$page-1,'Next'=>$page+1] as $label=>$n): if($n<1 || $n>ceil($total/50)) continue; ?><a class="btn btn-outline-primary" href="?<?=h(http_build_query(['q'=>$q,'type'=>$filter,'page'=>$n]))?>"><?=h($label)?></a><?php endforeach; ?><span class="align-self-center">Page <?=$page?></span></div></main><script>
document.querySelectorAll('.delete-guide-form').forEach(form => form.addEventListener('submit', event => {
    if (!confirm('Delete guide ' + form.dataset.guide + ' from the database? If it remains in a linked Excel workbook, a later sync may add it again.')) event.preventDefault();
}));
const registerType = document.getElementById('registerType');
const registerProvince = document.getElementById('registerProvince');
const registerProvinceField = document.getElementById('registerProvinceField');
const registerSiteField = document.getElementById('registerSiteField');
const registerSite = registerSiteField.querySelector('input');
registerType.addEventListener('change', function () {
    const category = this.selectedOptions[0].dataset.category || '';
    const needsProvince = category === 'Area' || category === 'Site';
    registerProvinceField.hidden = !needsProvince;
    registerProvince.disabled = !needsProvince;
    registerProvince.required = needsProvince;
    if (!needsProvince) registerProvince.value = '';
    registerSiteField.hidden = category !== 'Site';
    registerSite.disabled = category !== 'Site';
    if (category !== 'Site') registerSite.value = '';
});
</script><script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script></body></html>
