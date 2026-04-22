<?php
require_once 'config.php';
requireLogin('candidat');

$db  = getDB();
$uid = $_SESSION['user_id'];

// Créer la table candidat_cvs si elle n'existe pas encore
$db->exec("CREATE TABLE IF NOT EXISTS candidat_cvs (
    id           INT AUTO_INCREMENT PRIMARY KEY,
    candidat_id  INT          NOT NULL,
    titre        VARCHAR(150) NOT NULL,
    fichier      VARCHAR(255) NOT NULL,
    description  TEXT         DEFAULT NULL,
    is_principal TINYINT(1)   DEFAULT 0,
    created_at   DATETIME     DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (candidat_id) REFERENCES candidats(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

$error   = '';
$success = '';

// ── Ajouter un CV ─────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'add_cv') {
    $titre       = trim($_POST['titre_cv'] ?? '');
    $description = trim($_POST['description_cv'] ?? '');
    $is_principal= isset($_POST['is_principal']) ? 1 : 0;

    if (!$titre) {
        $error = 'Le titre du CV est obligatoire (ex: Développeur PHP).';
    } elseif (empty($_FILES['cv_file']['name']) || $_FILES['cv_file']['error'] !== UPLOAD_ERR_OK) {
        $error = 'Veuillez sélectionner un fichier CV.';
    } else {
        $ext     = strtolower(pathinfo($_FILES['cv_file']['name'], PATHINFO_EXTENSION));
        $allowed = ['pdf','docx','doc'];
        if (!in_array($ext, $allowed)) {
            $error = 'Format non supporté. Utilisez PDF ou DOCX.';
        } elseif ($_FILES['cv_file']['size'] > MAX_FILE_SIZE) {
            $error = 'Fichier trop volumineux (max 5 Mo).';
        } else {
            $upload_dir = __DIR__ . '/uploads/';
            if (!is_dir($upload_dir)) mkdir($upload_dir, 0755, true);
            $filename = 'cv_' . $uid . '_' . time() . '_' . uniqid() . '.' . $ext;
            $dest     = $upload_dir . $filename;
            if (move_uploaded_file($_FILES['cv_file']['tmp_name'], $dest)) {
                // Si marqué principal → retirer l'ancien principal
                if ($is_principal) {
                    $db->prepare("UPDATE candidat_cvs SET is_principal=0 WHERE candidat_id=?")->execute([$uid]);
                    // Aussi mettre à jour cv_fichier dans candidats
                    $db->prepare("UPDATE candidats SET cv_fichier=? WHERE id=?")->execute([$filename, $uid]);
                }
                $stmt = $db->prepare("INSERT INTO candidat_cvs (candidat_id,titre,fichier,description,is_principal) VALUES (?,?,?,?,?)");
                $stmt->execute([$uid, $titre, $filename, $description, $is_principal]);
                $success = "CV « $titre » ajouté avec succès !";
            } else {
                $error = 'Erreur upload. Vérifiez les permissions du dossier uploads/.';
            }
        }
    }
}

// ── Supprimer un CV ───────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete_cv') {
    $cv_id = (int)($_POST['cv_id'] ?? 0);
    if ($cv_id) {
        $row = $db->prepare("SELECT fichier FROM candidat_cvs WHERE id=? AND candidat_id=?");
        $row->execute([$cv_id, $uid]);
        $old = $row->fetch();
        if ($old) {
            @unlink(__DIR__ . '/uploads/' . $old['fichier']);
            $db->prepare("DELETE FROM candidat_cvs WHERE id=? AND candidat_id=?")->execute([$cv_id, $uid]);
            $success = 'CV supprimé.';
        }
    }
}

// ── Mise à jour profil ────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_profil') {
    $nom         = trim($_POST['nom'] ?? '');
    $prenom      = trim($_POST['prenom'] ?? '');
    $telephone   = trim($_POST['telephone'] ?? '');
    $ville       = trim($_POST['ville'] ?? '');
    $experience  = trim($_POST['experience'] ?? '');
    $competences = trim($_POST['competences'] ?? '');
    if (!$nom || !$prenom) {
        $error = 'Le nom et prénom sont obligatoires.';
    } else {
        $db->prepare("UPDATE candidats SET nom=?,prenom=?,telephone=?,ville=?,experience=?,competences=? WHERE id=?")
           ->execute([$nom, $prenom, $telephone, $ville, $experience, $competences, $uid]);
        $_SESSION['nom'] = $prenom . ' ' . $nom;
        $success = ' Profil mis à jour !';
    }
}

// ── Récupérer données ─────────────────────────────────────────
$stmt = $db->prepare("SELECT * FROM candidats WHERE id=?");
$stmt->execute([$uid]);
$profil = $stmt->fetch();

$mes_cvs = $db->prepare("SELECT * FROM candidat_cvs WHERE candidat_id=? ORDER BY is_principal DESC, created_at DESC");
$mes_cvs->execute([$uid]);
$liste_cvs = $mes_cvs->fetchAll();

$stmt2 = $db->prepare("SELECT * FROM candidatures WHERE candidat_id=? ORDER BY created_at DESC");
$stmt2->execute([$uid]);
$mes_candidatures = $stmt2->fetchAll();

// Complétion
$nb_cvs   = count($liste_cvs);
$champs   = ['nom','prenom','email','telephone','ville','experience','competences'];
$remplis  = 0;
foreach ($champs as $c) { if (!empty($profil[$c])) $remplis++; }
if ($nb_cvs > 0) $remplis++; // bonus CV
$completion = round(($remplis / (count($champs)+1)) * 100);

$page      = $_GET['page'] ?? 'profil';
$initiales = strtoupper(substr($profil['prenom'],0,1).substr($profil['nom'],0,1));
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>CVMatch IA — Mon Espace</title>
  <link rel="stylesheet" href="assets/css/style.css">
  <style>
    body { display:flex;flex-direction:column;min-height:100vh;background:var(--bg); }

    /* ── Navbar ── */
    .topnav {
      display:flex;align-items:center;justify-content:space-between;
      padding:0 32px;height:56px;background:var(--y1);
      position:sticky;top:0;z-index:100;flex-shrink:0;
    }
    .topnav-brand { font-family:'Nunito',sans-serif;font-size:20px;font-weight:800;color:#fff;text-decoration:none; }
    .topnav-right { display:flex;align-items:center;gap:20px; }
    .topnav-right span { font-size:13px;color:rgba(255,255,255,.85); }
    .topnav-right strong { color:#fff; }
    .topnav-right a { font-size:12px;color:rgba(255,255,255,.8);text-decoration:none;font-weight:600; }
    .topnav-right a:hover { color:#fff; }

    /* ── Layout ── */
    .app-layout { display:flex;flex:1;height:calc(100vh - 56px);overflow:hidden; }

    /* ── Sidebar ── */
    .sidebar {
      width:230px;flex-shrink:0;background:var(--bg2);
      border-right:0.5px solid var(--brd);
      display:flex;flex-direction:column;overflow-y:auto;
    }

    .sidebar-top {
      padding:20px 16px;text-align:center;
      border-bottom:0.5px solid var(--brd);
    }

    .big-avatar {
      width:72px;height:72px;border-radius:50%;
      background:var(--y1);color:#fff;
      display:flex;align-items:center;justify-content:center;
      font-size:24px;font-weight:800;font-family:'Nunito',sans-serif;
      margin:0 auto 10px;border:3px solid var(--bg2);
      box-shadow:0 0 0 3px var(--y1);
    }

    .sidebar-name { font-size:14px;font-weight:700;color:var(--text);font-family:'Nunito',sans-serif; }
    .sidebar-email { font-size:11px;color:var(--t2);margin-top:2px; }

    .progress-wrap { margin-top:12px;padding:0 4px; }
    .progress-label {
      display:flex;justify-content:space-between;
      font-size:11px;color:var(--t2);margin-bottom:5px;
    }
    .progress-label span:last-child { color:var(--y1);font-weight:700; }
    .progress-bar { height:7px;background:var(--bg3);border-radius:4px;overflow:hidden; }
    .progress-fill { height:100%;background:var(--y1);border-radius:4px;transition:width .6s; }

    .sidebar-nav { padding:12px;flex:1; }
    .nav-section {
      font-size:10px;font-weight:700;color:var(--t2);
      text-transform:uppercase;letter-spacing:.08em;
      padding:10px 8px 6px;
    }

    .nav-item {
      display:flex;align-items:center;gap:10px;
      padding:9px 12px;border-radius:8px;
      font-size:13px;color:var(--t1);cursor:pointer;
      text-decoration:none;transition:all .15s;
      margin-bottom:2px;font-family:'Open Sans',sans-serif;
    }
    .nav-item:hover { background:var(--bg3);color:var(--text); }
    .nav-item.active {
      background:var(--y4);color:var(--y1);
      font-weight:600;border-left:3px solid var(--y1);
    }
    .nav-badge {
      margin-left:auto;background:var(--y1);color:#fff;
      font-size:10px;font-weight:800;padding:1px 7px;border-radius:20px;
    }

    .sidebar-footer {
      padding:12px 16px;border-top:0.5px solid var(--brd);
    }
    .user-mini {
      display:flex;align-items:center;gap:8px;
      padding:10px;border-radius:8px;background:var(--bg3);
    }
    .mini-av {
      width:32px;height:32px;border-radius:50%;
      background:var(--y1);color:#fff;
      display:flex;align-items:center;justify-content:center;
      font-size:11px;font-weight:800;flex-shrink:0;
    }
    .mini-name { font-size:12px;font-weight:700;color:var(--text); }
    .mini-role { font-size:10px;color:var(--t2); }

    /* ── Main ── */
    .main-content { flex:1;overflow-y:auto;padding:28px 32px;background:var(--bg); }

    /* ── Page header ── */
    .page-header { display:flex;align-items:center;justify-content:space-between;margin-bottom:24px; }
    .page-title { font-size:24px;font-weight:800;color:var(--text);font-family:'Nunito',sans-serif; }
    .page-sub { font-size:13px;color:var(--t1);margin-top:3px; }

    /* ── Stats grid ── */
    .stats-grid { display:grid;grid-template-columns:repeat(4,1fr);gap:12px;margin-bottom:24px; }
    .stat-card {
      background:var(--bg2);border:0.5px solid var(--brd);
      border-radius:12px;padding:18px 16px;
      transition:border-color .2s;
    }
    .stat-card:hover { border-color:var(--y1); }
    .stat-icon {
      width:36px;height:36px;border-radius:8px;
      background:var(--y4);display:flex;align-items:center;
      justify-content:center;margin-bottom:10px;
    }
    .stat-val { font-size:26px;font-weight:800;color:var(--y1);font-family:'Nunito',sans-serif;line-height:1; }
    .stat-lbl { font-size:12px;color:var(--t1);margin-top:4px; }

    /* ── Card ── */
    .card {
      background:var(--bg2);border:0.5px solid var(--brd);
      border-radius:12px;padding:22px;margin-bottom:16px;
    }
    .card.hl { border-color:var(--y1);border-width:1.5px; }
    .card-title {
      font-size:12px;font-weight:700;color:var(--y1);
      text-transform:uppercase;letter-spacing:.06em;
      margin-bottom:16px;font-family:'Nunito',sans-serif;
    }

    /* ── Grilles ── */
    .grid-2 { display:grid;grid-template-columns:1fr 1fr;gap:14px; }

    /* ── Upload CV ── */
    .upload-zone {
      display:block;
      border:2px dashed var(--brd);border-radius:10px;
      padding:36px 20px;text-align:center;
      background:var(--bg3);cursor:pointer;
      transition:all .2s;width:100%;
    }
    .upload-zone:hover { border-color:var(--y1);background:var(--y4); }
    .upload-zone svg { display:block;margin:0 auto 10px;color:var(--y1); }
    .upload-zone .uz-title { font-size:14px;font-weight:600;color:var(--text);margin-bottom:4px; }
    .upload-zone .uz-title span { color:var(--y1); }
    .upload-zone .uz-sub { font-size:12px;color:var(--t1); }

    /* ── CV affiché après upload ── */
    .cv-box {
      display:flex;align-items:center;gap:14px;
      padding:14px 16px;border-radius:10px;
      background:var(--y4);border:1px solid var(--brd2);
      margin-bottom:14px;
    }
    .cv-icon {
      width:44px;height:44px;border-radius:10px;
      background:var(--y1);display:flex;align-items:center;
      justify-content:center;flex-shrink:0;
    }
    .cv-filename { font-size:13px;font-weight:700;color:var(--text); }
    .cv-meta { font-size:11px;color:var(--t1);margin-top:2px; }
    .cv-actions { margin-left:auto;display:flex;gap:8px; }
    .cv-btn {
      font-size:12px;font-weight:600;padding:5px 14px;
      border-radius:20px;text-decoration:none;
      transition:all .15s;border:none;cursor:pointer;
    }
    .cv-btn-view {
      background:var(--y1);color:#fff;
    }
    .cv-btn-view:hover { background:var(--y2); }
    .cv-btn-replace {
      background:transparent;color:var(--t1);
      border:0.5px solid var(--brd) !important;
    }
    .cv-btn-replace:hover { border-color:var(--y1) !important;color:var(--y1); }

    /* ── Bouton save ── */
    .btn-save {
      background:var(--y1);color:#fff;border:none;
      border-radius:40px;padding:12px 40px;
      font-family:'Nunito',sans-serif;font-size:15px;font-weight:800;
      cursor:pointer;transition:all .2s;display:inline-flex;align-items:center;gap:8px;
    }
    .btn-save:hover { background:var(--y2);transform:translateY(-1px); }

    /* ── Candidatures ── */
    .cand-item {
      display:flex;align-items:center;justify-content:space-between;
      padding:14px 16px;border-radius:10px;
      background:var(--bg3);border:0.5px solid var(--brd);
      margin-bottom:8px;transition:border-color .15s;
    }
    .cand-item:hover { border-color:var(--brd2); }
    .cand-poste { font-size:13px;font-weight:700;color:var(--text); }
    .cand-date { font-size:11px;color:var(--t2);margin-top:2px; }

    .badge { display:inline-flex;align-items:center;padding:4px 12px;border-radius:20px;font-size:11px;font-weight:700;font-family:'Nunito',sans-serif; }
    .badge-s { background:rgba(26,111,212,.1);color:var(--y1);border:0.5px solid var(--brd2); }
    .badge-p { background:var(--bg3);color:var(--t1);border:0.5px solid var(--brd); }
    .badge-a { background:var(--bg3);color:var(--t2); }

    /* ── Tip box ── */
    .tip-box {
      display:flex;gap:10px;align-items:flex-start;
      background:var(--y4);border:0.5px solid var(--brd2);
      border-radius:8px;padding:12px 14px;
      font-size:12px;color:var(--t1);line-height:1.6;margin-bottom:16px;
    }
    .tip-box strong { color:var(--y1); }

    /* ── Empty state ── */
    .empty-state {
      text-align:center;padding:48px 24px;color:var(--t2);
    }
    .empty-state svg { opacity:.25;margin-bottom:12px; }
    .empty-state p { font-size:14px; }
    .empty-state small { font-size:12px; }

    /* ── Pages ── */
    .page-section { display:none; }
    .page-section.active { display:block;animation:fadeIn .3s ease; }
    @keyframes fadeIn { from{opacity:0;transform:translateY(8px)} to{opacity:1;transform:none} }

    /* ── Alerte ── */
    .alert {
      padding:12px 16px;border-radius:8px;font-size:13px;
      margin-bottom:20px;display:flex;align-items:center;gap:8px;
    }
    .alert-success { background:rgba(26,111,212,.08);border:0.5px solid var(--brd2);color:var(--y1); }
    .alert-error   { background:rgba(220,50,50,.08);border:0.5px solid #e07070;color:#c03030; }
  </style>
</head>
<body>

<!-- NAVBAR -->
<nav class="topnav">
  <a href="index.php" class="topnav-brand">CVmatch ia</a>
  <div class="topnav-right">
    <span>Bonjour, <strong><?= htmlspecialchars(explode(' ',$_SESSION['nom'])[0]) ?></strong></span>
    <a href="logout.php">Déconnexion</a>
  </div>
</nav>

<div class="app-layout">

  <!-- SIDEBAR -->
  <aside class="sidebar">
    <div class="sidebar-top">
      <div class="big-avatar"><?= $initiales ?></div>
      <div class="sidebar-name"><?= htmlspecialchars($profil['prenom'].' '.$profil['nom']) ?></div>
      <div class="sidebar-email"><?= htmlspecialchars($profil['email']) ?></div>
      <div class="progress-wrap">
        <div class="progress-label"><span>Profil complété</span><span><?= $completion ?>%</span></div>
        <div class="progress-bar"><div class="progress-fill" style="width:<?= $completion ?>%"></div></div>
      </div>
    </div>

    <div class="sidebar-nav">
      <div class="nav-section">Mon espace</div>

      <a class="nav-item <?= $page==='profil'?'active':'' ?>" href="?page=profil">
        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"><circle cx="12" cy="8" r="4"/><path d="M4 20c0-4 3.6-7 8-7s8 3 8 7"/></svg>
        Mon profil
      </a>

      <a class="nav-item <?= $page==='cv'?'active':'' ?>" href="?page=cv">
        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"><path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
        Mes CVs
        <?php if ($nb_cvs > 0): ?>
        <span class="nav-badge"><?= $nb_cvs ?></span>
        <?php endif; ?>
      </a>

      <a class="nav-item <?= $page==='candidatures'?'active':'' ?>" href="?page=candidatures">
        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/></svg>
        Candidatures
        <?php if (count($mes_candidatures)): ?>
        <span class="nav-badge"><?= count($mes_candidatures) ?></span>
        <?php endif; ?>
      </a>

      <div class="nav-section">Compte</div>
      <a class="nav-item" href="#">
        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 00.33 1.82l.06.06a2 2 0 010 2.83 2 2 0 01-2.83 0l-.06-.06a1.65 1.65 0 00-1.82-.33 1.65 1.65 0 00-1 1.51V21a2 2 0 01-4 0v-.09A1.65 1.65 0 009 19.4a1.65 1.65 0 00-1.82.33l-.06.06a2 2 0 01-2.83 0 2 2 0 010-2.83l.06-.06A1.65 1.65 0 004.68 15a1.65 1.65 0 00-1.51-1H3a2 2 0 010-4h.09A1.65 1.65 0 004.6 9a1.65 1.65 0 00-.33-1.82l-.06-.06a2 2 0 010-2.83 2 2 0 012.83 0l.06.06A1.65 1.65 0 009 4.68a1.65 1.65 0 001-1.51V3a2 2 0 014 0v.09a1.65 1.65 0 001 1.51 1.65 1.65 0 001.82-.33l.06-.06a2 2 0 012.83 0 2 2 0 010 2.83l-.06.06A1.65 1.65 0 0019.4 9a1.65 1.65 0 001.51 1H21a2 2 0 010 4h-.09a1.65 1.65 0 00-1.51 1z"/></svg>
        Paramètres
      </a>
    </div>

    <div class="sidebar-footer">
      <div class="user-mini">
        <div class="mini-av"><?= $initiales ?></div>
        <div>
          <div class="mini-name"><?= htmlspecialchars($_SESSION['nom']) ?></div>
          <div class="mini-role">Candidat</div>
        </div>
      </div>
    </div>
  </aside>

  <!-- MAIN -->
  <main class="main-content">

    <?php if ($error): ?>
    <div class="alert alert-error"> <?= htmlspecialchars($error) ?></div>
    <?php endif; ?>
    <?php if ($success): ?>
    <div class="alert alert-success"><?= htmlspecialchars($success) ?></div>
    <?php endif; ?>

    <!-- ══ PROFIL ══ -->
    <div class="page-section <?= $page==='profil'?'active':'' ?>">

      <div class="page-header">
        <div>
          <div class="page-title">Mon profil</div>
          <div class="page-sub">Complétez votre profil pour augmenter vos chances</div>
        </div>
        <div style="font-size:28px;font-weight:800;color:var(--y1);font-family:'Nunito',sans-serif"><?= $completion ?>%</div>
      </div>

      <!-- Stats -->
      <div class="stats-grid">
        <div class="stat-card">
          <div class="stat-icon"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="var(--y1)" stroke-width="1.5" stroke-linecap="round"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/></svg></div>
          <div class="stat-val"><?= count($mes_candidatures) ?></div>
          <div class="stat-lbl">Candidatures</div>
        </div>
        <div class="stat-card">
          <div class="stat-icon"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="var(--y1)" stroke-width="1.5" stroke-linecap="round"><polyline points="20 6 9 17 4 12"/></svg></div>
          <div class="stat-val"><?= count(array_filter($mes_candidatures,fn($c)=>$c['statut']==='shortliste')) ?></div>
          <div class="stat-lbl">Shortlisté(s)</div>
        </div>
        <div class="stat-card">
          <div class="stat-icon"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="var(--y1)" stroke-width="1.5" stroke-linecap="round"><path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><polyline points="14 2 14 8 20 8"/></svg></div>
          <div class="stat-val"><?= $profil['cv_fichier'] ? '✓' : '—' ?></div>
          <div class="stat-lbl">CV déposé</div>
        </div>
        <div class="stat-card">
          <div class="stat-icon"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="var(--y1)" stroke-width="1.5" stroke-linecap="round"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg></div>
          <div class="stat-val"><?= date('d/m') ?></div>
          <div class="stat-lbl">Aujourd'hui</div>
        </div>
      </div>

      <!-- Formulaire -->
      <form method="POST" enctype="multipart/form-data">
        <input type="hidden" name="action" value="update_profil">

        <div class="card">
          <div class="card-title">Informations personnelles</div>
          <div class="grid-2">
            <div class="form-group">
              <label>Prénoms</label>
              <input type="text" name="prenom" value="<?= htmlspecialchars($profil['prenom']) ?>" required placeholder="Votre prénom">
            </div>
            <div class="form-group">
              <label>Nom</label>
              <input type="text" name="nom" value="<?= htmlspecialchars($profil['nom']) ?>" required placeholder="Votre nom">
            </div>
          </div>
          <div class="grid-2">
            <div class="form-group">
              <label>Email</label>
              <input type="email" value="<?= htmlspecialchars($profil['email']) ?>" disabled style="opacity:.6;cursor:not-allowed">
            </div>
            <div class="form-group">
              <label>Téléphone</label>
              <input type="tel" name="telephone" value="<?= htmlspecialchars($profil['telephone']??'') ?>" placeholder="+225 07 00 00 00">
            </div>
          </div>
          <div class="grid-2">
            <div class="form-group">
              <label>Ville</label>
              <input type="text" name="ville" value="<?= htmlspecialchars($profil['ville']??'') ?>" placeholder="Abidjan">
            </div>
            <div class="form-group">
              <label>Expérience</label>
              <select name="experience">
                <option value="">-- choisir --</option>
                <?php foreach(["Moins d'1 an","1-2 ans","3-5 ans","+5 ans"] as $exp): ?>
                <option <?= ($profil['experience']??'')===$exp?'selected':'' ?>><?= $exp ?></option>
                <?php endforeach; ?>
              </select>
            </div>
          </div>
          <div class="form-group" style="margin-bottom:0">
            <label>Compétences clés</label>
            <input type="text" name="competences" value="<?= htmlspecialchars($profil['competences']??'') ?>" placeholder="PHP, MySQL, Python, JavaScript…">
          </div>
        </div>

        <!-- Bouton save profil seulement -->
        <div style="text-align:center;margin-top:8px">
          <button type="submit" class="btn-save">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M19 21H5a2 2 0 01-2-2V5a2 2 0 012-2h11l5 5v11a2 2 0 01-2 2z"/><polyline points="17 21 17 13 7 13 7 21"/><polyline points="7 3 7 8 15 8"/></svg>
            Enregistrer mon profil
          </button>
        </div>
      </form>
    </div>

    <!-- ══ MES CVs ══ -->
    <div class="page-section <?= $page==='cv'?'active':'' ?>">
      <div class="page-header">
        <div>
          <div class="page-title">Mes CVs</div>
          <div class="page-sub"><?= $nb_cvs ?> CV déposé(s) — vous pouvez en avoir plusieurs (Cuisinier, Développeur, etc.)</div>
        </div>
      </div>

      <div class="tip-box">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="var(--y1)" stroke-width="1.5" stroke-linecap="round" style="flex-shrink:0"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
        <span><strong>Astuce :</strong> Déposez un CV par domaine d'activité. Le CV marqué <strong>⭐ Principal</strong> sera utilisé en priorité lors du matching IA.</span>
      </div>

      <!-- Liste des CVs existants -->
      <?php if ($liste_cvs): ?>
      <div class="card">
        <div class="card-title">Mes CVs déposés</div>
        <div style="display:flex;flex-direction:column;gap:10px">
          <?php foreach($liste_cvs as $cv): ?>
          <div style="display:flex;align-items:center;gap:12px;padding:12px 14px;background:var(--bg3);border-radius:10px;border:0.5px solid var(--brd);">
            <!-- Icône -->
            <div style="width:40px;height:40px;border-radius:8px;background:<?= $cv['is_principal']?'var(--y1)':'var(--bg4)' ?>;display:flex;align-items:center;justify-content:center;flex-shrink:0">
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="<?= $cv['is_principal']?'#fff':'var(--t1)' ?>" stroke-width="1.5" stroke-linecap="round"><path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
            </div>
            <!-- Infos -->
            <div style="flex:1;min-width:0">
              <div style="font-size:13px;font-weight:700;color:var(--text);display:flex;align-items:center;gap:6px">
                <?= htmlspecialchars($cv['titre']) ?>
                <?php if ($cv['is_principal']): ?>
                <span style="font-size:10px;background:var(--y4);color:var(--y1);border:0.5px solid var(--brd2);padding:1px 8px;border-radius:20px;font-weight:700">⭐ Principal</span>
                <?php endif; ?>
              </div>
              <?php if ($cv['description']): ?>
              <div style="font-size:11px;color:var(--t1);margin-top:2px"><?= htmlspecialchars($cv['description']) ?></div>
              <?php endif; ?>
              <div style="font-size:10px;color:var(--t2);margin-top:2px"><?= date('d/m/Y',strtotime($cv['created_at'])) ?></div>
            </div>
            <!-- Actions -->
            <div style="display:flex;gap:6px;flex-shrink:0">
              <a href="uploads/<?= htmlspecialchars($cv['fichier']) ?>" target="_blank"
                 style="font-size:11px;font-weight:700;color:var(--y1);text-decoration:none;background:var(--y4);padding:5px 12px;border-radius:20px;border:0.5px solid var(--brd2)">
                Voir ↗
              </a>
              <form method="POST" style="display:inline" onsubmit="return confirm('Supprimer ce CV ?')">
                <input type="hidden" name="action" value="delete_cv">
                <input type="hidden" name="cv_id" value="<?= $cv['id'] ?>">
                <button type="submit" style="font-size:11px;font-weight:700;color:#c03030;background:rgba(200,50,50,.08);border:0.5px solid rgba(200,50,50,.2);padding:5px 12px;border-radius:20px;cursor:pointer">
                  Supprimer
                </button>
              </form>
            </div>
          </div>
          <?php endforeach; ?>
        </div>
      </div>
      <?php endif; ?>

      <!-- Formulaire ajout CV -->
      <div class="card" style="border-color:var(--y1);border-width:1.5px">
        <div class="card-title"> Ajouter un nouveau CV</div>
        <form method="POST" enctype="multipart/form-data">
          <input type="hidden" name="action" value="add_cv">
          <div class="grid-2">
            <div class="form-group">
              <label>Intitulé du CV <span style="color:var(--y1)">*</span></label>
              <input type="text" name="titre_cv" placeholder="Ex : Développeur PHP, Cuisinier, Photographe…" required>
            </div>
            <div class="form-group">
              <label>Description courte</label>
              <input type="text" name="description_cv" placeholder="Ex : 3 ans d'expérience en restauration">
            </div>
          </div>
          <!-- Upload zone -->
          <label for="cv-file-input" class="upload-zone" id="cv-add-label">
            <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.2" stroke-linecap="round">
              <path d="M21 15v4a2 2 0 01-2 2H5a2 2 0 01-2-2v-4"/>
              <polyline points="17 8 12 3 7 8"/>
              <line x1="12" y1="3" x2="12" y2="15"/>
            </svg>
            <div class="uz-title"><span>Cliquez pour importer</span> votre CV</div>
            <div class="uz-sub">PDF ou DOCX — max 5 Mo</div>
            <input type="file" id="cv-file-input" name="cv_file" accept=".pdf,.docx,.doc" style="display:none"
                   onchange="previewNewCv(this)">
          </label>
          <div id="cv-add-preview" style="display:none;margin-top:10px;padding:10px 14px;background:var(--y4);border:0.5px solid var(--brd2);border-radius:8px;font-size:13px;font-weight:600;color:var(--y1)"></div>

          <!-- Principal -->
          <label style="display:flex;align-items:center;gap:8px;margin-top:14px;font-size:13px;color:var(--text);cursor:pointer">
            <input type="checkbox" name="is_principal" style="accent-color:var(--y1);width:15px;height:15px">
            Définir comme CV principal (prioritaire pour le matching IA)
          </label>

          <div style="text-align:center;margin-top:16px">
            <button type="submit" class="btn-save">Ajouter ce CV</button>
          </div>
        </form>
      </div>
    </div>

    <!-- ══ CANDIDATURES ══ -->
    <div class="page-section <?= $page==='candidatures'?'active':'' ?>">
      <div class="page-header">
        <div>
          <div class="page-title">Mes candidatures</div>
          <div class="page-sub"><?= count($mes_candidatures) ?> candidature(s)</div>
        </div>
      </div>

      <div class="stats-grid" style="grid-template-columns:repeat(3,1fr)">
        <div class="stat-card" style="text-align:center">
          <div class="stat-val"><?= count($mes_candidatures) ?></div>
          <div class="stat-lbl">Total</div>
        </div>
        <div class="stat-card" style="text-align:center">
          <div class="stat-val"><?= count(array_filter($mes_candidatures,fn($c)=>$c['statut']==='shortliste')) ?></div>
          <div class="stat-lbl">Shortlisté(s)</div>
        </div>
        <div class="stat-card" style="text-align:center">
          <div class="stat-val"><?= count(array_filter($mes_candidatures,fn($c)=>$c['statut']==='en_attente')) ?></div>
          <div class="stat-lbl">En attente</div>
        </div>
      </div>

      <div class="card">
        <div class="card-title">Historique</div>
        <?php if ($mes_candidatures): ?>
          <?php foreach ($mes_candidatures as $c): ?>
          <div class="cand-item">
            <div>
              <div class="cand-poste"><?= htmlspecialchars($c['poste']?:'Poste non précisé') ?></div>
              <div class="cand-date"><?= date('d M Y', strtotime($c['created_at'])) ?></div>
            </div>
            <?php
              $b = match($c['statut']) {
                'shortliste' => ['badge-s','✓ Shortlisté'],
                'archive'    => ['badge-a','Archivé'],
                default      => ['badge-p','En attente'],
              };
            ?>
            <span class="badge <?= $b[0] ?>"><?= $b[1] ?></span>
          </div>
          <?php endforeach; ?>
        <?php else: ?>
          <div class="empty-state">
            <svg width="44" height="44" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1" stroke-linecap="round" style="display:block;margin:0 auto 12px"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/></svg>
            <p>Aucune candidature pour l'instant.</p>
            <small>Les recruteurs vous contacteront ici une fois votre profil trouvé.</small>
          </div>
        <?php endif; ?>
      </div>
    </div>

  </main>
</div>

<script>
function previewFile(input) {
  const preview = document.getElementById('file-preview');
  const name    = document.getElementById('file-name');
  const size    = document.getElementById('file-size');
  if (input.files[0]) {
    name.textContent = '📎 ' + input.files[0].name;
    size.textContent = (input.files[0].size / 1024).toFixed(0) + ' Ko';
    preview.style.display = 'flex';
    // Changer l'apparence de la zone upload
    document.getElementById('upload-label').style.borderColor = 'var(--y1)';
    document.getElementById('upload-label').style.background  = 'var(--y4)';
  }
}

function previewNewCv(input) {
  const p = document.getElementById('cv-add-preview');
  const label = document.getElementById('cv-add-label');
  if (input.files[0]) {
    p.style.display = 'block';
    p.textContent = '📎 ' + input.files[0].name + ' — ' + (input.files[0].size/1024).toFixed(0) + ' Ko — Prêt à uploader';
    label.style.borderColor = 'var(--y1)';
    label.style.background  = 'var(--y4)';
  }
}
</script>

</body>
</html>