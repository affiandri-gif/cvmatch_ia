<?php
require_once 'config.php';
requireLogin('recruteur');
require_once 'ia_connector.php';

$db = getDB();

// Métriques
$total_candidats    = (int)$db->query("SELECT COUNT(*) FROM candidats")->fetchColumn();
$total_cv           = (int)$db->query("SELECT COUNT(*) FROM candidats WHERE cv_fichier IS NOT NULL")->fetchColumn();
$total_candidatures = (int)$db->query("SELECT COUNT(*) FROM candidatures")->fetchColumn();
$shortlistes        = (int)$db->query("SELECT COUNT(*) FROM candidatures WHERE statut='shortliste'")->fetchColumn();
$derniers           = $db->query("SELECT id,nom,prenom,ville,experience,competences,created_at FROM candidats ORDER BY created_at DESC LIMIT 5")->fetchAll();
$villes             = $db->query("SELECT ville,COUNT(*) as total FROM candidats WHERE ville!='' GROUP BY ville ORDER BY total DESC LIMIT 5")->fetchAll();

// ── AJAX Agent ────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['agent_message'])) {
    header('Content-Type: application/json');
    $message    = trim($_POST['agent_message'] ?? '');
    $historique = json_decode($_POST['historique'] ?? '[]', true) ?: [];
    $tous_cvs   = $db->query("SELECT id,nom,prenom,email,ville,experience,competences FROM candidats")->fetchAll();
    $stats = [
        'total_candidats' => $total_candidats,
        'cv_deposes'      => $total_cv,
        'candidatures'    => $total_candidatures,
        'shortlistes'     => $shortlistes,
    ];
    $rep = appelAgent($message, $tous_cvs, $historique, $stats);
    echo json_encode($rep ?? [
        'reponse'   => "Service IA indisponible. Démarrez le microservice sur Hugging Face Spaces.",
        'action'    => 'error',
        'resultats' => [],
        'resume'    => '',
    ]);
    exit;
}

$page = $_GET['page'] ?? 'recherche';
$initiales = strtoupper(substr($_SESSION['nom'], 0, 2));
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>CVMatch IA — Dashboard Recruteur</title>
  <link rel="stylesheet" href="assets/css/style.css">
  <script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.1/chart.umd.min.js"></script>
  <style>
    body { display:flex;flex-direction:column;min-height:100vh; }
    .app-layout { display:flex;flex:1;height:calc(100vh - 56px);overflow:hidden; }

    /* ── Navbar ── */
    .topnav {
      display:flex;align-items:center;justify-content:space-between;
      padding:0 24px;height:56px;background:var(--y1);
      position:sticky;top:0;z-index:100;flex-shrink:0;
    }
    .topnav-brand { font-family:'Nunito',sans-serif;font-size:20px;font-weight:800;color:#fff;text-decoration:none; }
    .topnav-right { display:flex;align-items:center;gap:20px; }
    .topnav-right span { font-size:13px;color:rgba(255,255,255,.85); }
    .topnav-right strong { color:#fff; }
    .topnav-right a { font-size:12px;color:rgba(255,255,255,.8);text-decoration:none;font-weight:600; }
    .topnav-right a:hover { color:#fff; }

    /* ── Sidebar ── */
    .sidebar {
      width:210px;flex-shrink:0;background:var(--bg2);
      border-right:0.5px solid var(--brd);
      display:flex;flex-direction:column;overflow-y:auto;
    }
    .sidebar-section { font-size:10px;font-weight:700;color:var(--t2);text-transform:uppercase;letter-spacing:.08em;padding:14px 12px 6px; }
    .nav-item {
      display:flex;align-items:center;gap:10px;padding:9px 14px;
      border-radius:8px;margin:2px 8px;font-size:13px;color:var(--t1);
      cursor:pointer;text-decoration:none;transition:all .15s;
      font-family:'Open Sans',sans-serif;
    }
    .nav-item:hover { background:var(--bg3);color:var(--text); }
    .nav-item.active { background:var(--y4);color:var(--y1);font-weight:600;border-left:3px solid var(--y1); }
    .nav-badge { margin-left:auto;background:var(--y1);color:#fff;font-size:10px;font-weight:800;padding:1px 7px;border-radius:20px; }
    .sidebar-footer { margin-top:auto;padding:12px;border-top:0.5px solid var(--brd); }
    .user-mini { display:flex;align-items:center;gap:8px;padding:10px;border-radius:8px;background:var(--bg3); }
    .mini-av { width:32px;height:32px;border-radius:50%;background:var(--y1);color:#fff;display:flex;align-items:center;justify-content:center;font-size:11px;font-weight:800;flex-shrink:0; }
    .mini-name { font-size:12px;font-weight:700;color:var(--text); }
    .mini-role { font-size:10px;color:var(--t2); }

    /* ── Main ── */
    .main-content { flex:1;overflow-y:auto;padding:24px 28px;background:var(--bg); }

    /* ── Page sections ── */
    .page-section { display:none; }
    .page-section.active { display:block;animation:fadeIn .3s ease; }
    @keyframes fadeIn{from{opacity:0;transform:translateY(6px)}to{opacity:1;transform:none}}

    .page-header { display:flex;align-items:center;justify-content:space-between;margin-bottom:20px; }
    .page-title { font-size:22px;font-weight:800;font-family:'Nunito',sans-serif;color:var(--text); }
    .page-sub { font-size:13px;color:var(--t1);margin-top:2px; }

    /* ── Metrics ── */
    .metrics-grid { display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px;margin-bottom:20px; }
    .metric-card { background:var(--bg2);border:0.5px solid var(--brd);border-radius:12px;padding:16px;transition:border-color .2s; }
    .metric-card:hover { border-color:var(--y1); }
    .metric-icon { width:34px;height:34px;border-radius:8px;background:var(--y4);display:flex;align-items:center;justify-content:center;margin-bottom:10px; }
    .metric-val { font-size:26px;font-weight:800;color:var(--y1);font-family:'Nunito',sans-serif;line-height:1; }
    .metric-lbl { font-size:11px;color:var(--t1);margin-top:4px; }

    /* ── Cards ── */
    .card { background:var(--bg2);border:0.5px solid var(--brd);border-radius:12px;padding:18px;margin-bottom:14px; }
    .card-title { font-size:11px;font-weight:700;color:var(--y1);text-transform:uppercase;letter-spacing:.05em;margin-bottom:14px;font-family:'Nunito',sans-serif; }
    .grid-2 { display:grid;grid-template-columns:1fr 1fr;gap:14px; }

    /* ── Zone de recherche / conversation ── */
    .search-conversation {
      background:var(--bg2);border:0.5px solid var(--brd);
      border-radius:16px;display:flex;flex-direction:column;
      height:calc(100vh - 200px);min-height:500px;
    }

    .sc-header {
      padding:16px 20px;border-bottom:0.5px solid var(--brd);
      display:flex;align-items:center;justify-content:space-between;
      flex-shrink:0;
    }
    .sc-title { font-size:15px;font-weight:700;font-family:'Nunito',sans-serif;color:var(--text); }
    .sc-badge {
      font-size:11px;background:var(--y4);color:var(--y1);
      border:0.5px solid var(--brd2);padding:3px 10px;
      border-radius:20px;font-weight:600;
    }

    /* Suggestions rapides */
    .sc-chips {
      padding:10px 16px;border-bottom:0.5px solid var(--brd);
      display:flex;flex-wrap:wrap;gap:6px;flex-shrink:0;
    }
    .chip {
      font-size:11px;padding:4px 11px;background:var(--bg3);
      border:0.5px solid var(--brd);border-radius:20px;
      cursor:pointer;color:var(--t1);transition:all .15s;
    }
    .chip:hover { border-color:var(--y1);color:var(--y1);background:var(--y4); }

    /* Zone messages / résultats */
    .sc-body {
      flex:1;overflow-y:auto;padding:16px 20px;
      display:flex;flex-direction:column;gap:12px;
    }

    /* Messages de conversation */
    .msg-row { display:flex;gap:10px;align-items:flex-start; }
    .msg-row.user { flex-direction:row-reverse; }
    .msg-avatar {
      width:32px;height:32px;border-radius:50%;flex-shrink:0;
      display:flex;align-items:center;justify-content:center;
      font-size:11px;font-weight:800;
    }
    .msg-avatar.bot { background:var(--y1);color:#fff; }
    .msg-avatar.user { background:var(--bg4);color:var(--t1); }
    .msg-bubble {
      max-width:80%;padding:10px 14px;border-radius:12px;
      font-size:13px;line-height:1.6;
    }
    .msg-bubble.bot {
      background:var(--bg3);color:var(--text);
      border:0.5px solid var(--brd);border-radius:12px 12px 12px 2px;
    }
    .msg-bubble.user {
      background:var(--y1);color:#fff;
      border-radius:12px 12px 2px 12px;
    }
    .msg-meta { font-size:10px;color:var(--y1);font-weight:700;margin-bottom:4px; }

    /* ── Grille de cartes profil cliquables ── */
    .profiles-grid {
      display:grid;
      grid-template-columns:repeat(auto-fill,minmax(200px,1fr));
      gap:10px;margin-top:10px;
    }

    .profile-card {
      background:var(--bg2);border:0.5px solid var(--brd);
      border-radius:14px;padding:16px 14px;
      display:flex;flex-direction:column;align-items:center;
      text-align:center;cursor:pointer;
      transition:all .2s ease;text-decoration:none;
    }
    .profile-card:hover {
      border-color:var(--y1);
      transform:translateY(-3px);
      box-shadow:0 8px 24px rgba(26,111,212,.12);
    }

    /* Photo / avatar du candidat */
    .pc-photo {
      width:64px;height:64px;border-radius:50%;
      object-fit:cover;border:2.5px solid var(--brd2);
      margin-bottom:10px;
    }
    .pc-avatar {
      width:64px;height:64px;border-radius:50%;
      background:var(--y1);color:#fff;
      display:flex;align-items:center;justify-content:center;
      font-size:20px;font-weight:800;
      margin-bottom:10px;flex-shrink:0;
      border:2.5px solid var(--brd2);
      font-family:'Nunito',sans-serif;
    }

    .pc-name {
      font-size:13px;font-weight:800;color:var(--text);
      font-family:'Nunito',sans-serif;margin-bottom:3px;
      white-space:nowrap;overflow:hidden;text-overflow:ellipsis;
      width:100%;
    }
    .pc-role {
      font-size:11px;color:var(--t1);margin-bottom:8px;
      white-space:nowrap;overflow:hidden;text-overflow:ellipsis;
      width:100%;
    }
    .pc-desc {
      font-size:11px;color:var(--t2);line-height:1.5;
      margin-bottom:8px;
      display:-webkit-box;-webkit-line-clamp:2;
      -webkit-box-orient:vertical;overflow:hidden;
    }
    .pc-tags {
      display:flex;gap:4px;flex-wrap:wrap;
      justify-content:center;margin-bottom:10px;
    }
    .pc-tag {
      font-size:10px;background:var(--y4);
      border:0.5px solid var(--brd2);
      padding:2px 8px;border-radius:20px;color:var(--y1);
    }
    .pc-btn {
      width:100%;padding:7px;background:var(--y1);color:#fff;
      border:none;border-radius:20px;font-size:11px;font-weight:700;
      font-family:'Nunito',sans-serif;cursor:pointer;
      transition:background .15s;
    }
    .pc-btn:hover { background:var(--y2); }

    .tag { font-size:10px;background:var(--y4);border:0.5px solid var(--brd2);padding:1px 7px;border-radius:20px;color:var(--y1); }

    /* Resume DeepSeek */
    .resume-bubble {
      background:var(--y4);border:1px solid var(--brd2);
      border-radius:10px;padding:12px 14px;margin-bottom:4px;
    }
    .resume-label { font-size:10px;font-weight:700;color:var(--y1);text-transform:uppercase;letter-spacing:.05em;margin-bottom:4px; }
    .resume-text { font-size:13px;color:var(--text);line-height:1.7; }

    /* Loading */
    .typing { display:flex;gap:4px;align-items:center;padding:4px 0; }
    .typing span {
      width:6px;height:6px;border-radius:50%;background:var(--y1);
      animation:bounce .8s ease infinite;
    }
    .typing span:nth-child(2){ animation-delay:.15s; }
    .typing span:nth-child(3){ animation-delay:.3s; }
    @keyframes bounce{0%,80%,100%{transform:scale(.8);opacity:.5}40%{transform:scale(1.1);opacity:1}}

    /* Zone de saisie */
    .sc-input {
      padding:12px 16px;border-top:0.5px solid var(--brd);
      display:flex;gap:8px;align-items:flex-end;flex-shrink:0;
    }
    .sc-input textarea {
      flex:1;padding:10px 14px;background:var(--bg3);
      border:0.5px solid var(--brd);border-radius:12px;
      font-size:13px;color:var(--text);outline:none;resize:none;
      font-family:'Open Sans',sans-serif;line-height:1.5;
      max-height:100px;min-height:42px;transition:border-color .2s;
    }
    .sc-input textarea:focus { border-color:var(--y1); }
    .sc-input textarea::placeholder { color:var(--t2); }
    .sc-send {
      width:42px;height:42px;border-radius:12px;
      background:var(--y1);border:none;cursor:pointer;
      display:flex;align-items:center;justify-content:center;
      color:#fff;flex-shrink:0;transition:background .15s;
    }
    .sc-send:hover { background:var(--y2); }
    .sc-send:disabled { opacity:.5;cursor:not-allowed; }

    /* Tables */
    .table-wrap { overflow-x:auto; }
    table { width:100%;border-collapse:collapse;font-size:12px; }
    th { text-align:left;padding:9px 12px;font-size:10px;font-weight:700;color:var(--t2);text-transform:uppercase;letter-spacing:.05em;border-bottom:0.5px solid var(--brd); }
    td { padding:11px 12px;border-bottom:0.5px solid var(--brd);color:var(--t1);vertical-align:middle; }
    tr:last-child td { border-bottom:none; }
    tr:hover td { background:var(--bg3);color:var(--text); }
    .cand-av { width:28px;height:28px;border-radius:50%;background:var(--y1);color:#fff;display:flex;align-items:center;justify-content:center;font-size:10px;font-weight:800; }

    .btn-link { display:inline-flex;align-items:center;gap:5px;font-size:12px;font-weight:700;color:var(--y1);text-decoration:none;padding:5px 12px;background:var(--y4);border:0.5px solid var(--brd2);border-radius:20px;transition:all .15s; }
    .btn-link:hover { background:var(--y1);color:#fff; }
  </style>
</head>
<body>

<nav class="topnav">
  <a href="index.php" class="topnav-brand">CVmatch ia</a>
  <div class="topnav-right">
    <span>Bonjour, <strong><?= htmlspecialchars(explode(' ',$_SESSION['nom'])[0]) ?></strong></span>
    <a href="comparer.php">Comparer CV</a>
    <a href="logout.php">Déconnexion</a>
  </div>
</nav>

<div class="app-layout">

  <!-- SIDEBAR -->
  <aside class="sidebar">
    <div class="sidebar-section">Menu</div>
    <a class="nav-item <?= $page==='dashboard'?'active':'' ?>" href="?page=dashboard">
      <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/></svg>
      Dashboard
    </a>
    <a class="nav-item <?= $page==='recherche'?'active':'' ?>" href="?page=recherche">
      <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"><circle cx="11" cy="11" r="8"/><path d="M21 21l-4.35-4.35"/></svg>
      Recherche IA
      <span class="nav-badge">IA</span>
    </a>
    <a class="nav-item <?= $page==='candidats'?'active':'' ?>" href="?page=candidats">
      <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"><circle cx="9" cy="7" r="4"/><path d="M3 21v-2a4 4 0 014-4h4a4 4 0 014 4v2"/></svg>
      Candidats
      <span class="nav-badge"><?= $total_candidats ?></span>
    </a>
    <div class="sidebar-section">Outils</div>
    <a class="nav-item" href="comparer.php">
      <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"><path d="M18 20V10M12 20V4M6 20v-6"/></svg>
      Comparer les CV
    </a>
    <a class="nav-item" href="test_microservice.php">
      <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"><path d="M9 3H5a2 2 0 00-2 2v4m6-6h10a2 2 0 012 2v4M9 3v18m0 0h10a2 2 0 002-2v-4M9 21H5a2 2 0 01-2-2v-4m0 0h18"/></svg>
      Tester le service IA
    </a>
    <div class="sidebar-footer">
      <div class="user-mini">
        <div class="mini-av"><?= $initiales ?></div>
        <div>
          <div class="mini-name"><?= htmlspecialchars($_SESSION['nom']) ?></div>
          <div class="mini-role">Recruteur</div>
        </div>
      </div>
    </div>
  </aside>

  <!-- MAIN -->
  <main class="main-content">

    <!-- ══ DASHBOARD ══ -->
    <div class="page-section <?= $page==='dashboard'?'active':'' ?>">
      <div class="page-header">
        <div><div class="page-title">Dashboard</div><div class="page-sub">Vue d'ensemble</div></div>
        <a href="?page=recherche" class="btn-link">Recherche IA →</a>
      </div>
      <div class="metrics-grid">
        <div class="metric-card"><div class="metric-icon"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="var(--y1)" stroke-width="1.5" stroke-linecap="round"><circle cx="9" cy="7" r="4"/><path d="M3 21v-2a4 4 0 014-4h4a4 4 0 014 4v2"/></svg></div><div class="metric-val"><?= $total_candidats ?></div><div class="metric-lbl">Candidats</div></div>
        <div class="metric-card"><div class="metric-icon"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="var(--y1)" stroke-width="1.5" stroke-linecap="round"><path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><polyline points="14 2 14 8 20 8"/></svg></div><div class="metric-val"><?= $total_cv ?></div><div class="metric-lbl">CV déposés</div></div>
        <div class="metric-card"><div class="metric-icon"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="var(--y1)" stroke-width="1.5" stroke-linecap="round"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/></svg></div><div class="metric-val"><?= $total_candidatures ?></div><div class="metric-lbl">Candidatures</div></div>
        <div class="metric-card"><div class="metric-icon"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="var(--y1)" stroke-width="1.5" stroke-linecap="round"><polyline points="20 6 9 17 4 12"/></svg></div><div class="metric-val"><?= $shortlistes ?></div><div class="metric-lbl">Shortlistés</div></div>
      </div>
      <div class="grid-2">
        <div class="card"><div class="card-title">Candidats par ville</div><canvas id="chartVilles" height="200"></canvas></div>
        <div class="card"><div class="card-title">Répartition expérience</div><canvas id="chartExp" height="200"></canvas></div>
      </div>
      <div class="card">
        <div class="card-title">Derniers candidats</div>
        <div class="table-wrap">
          <table>
            <thead><tr><th>Candidat</th><th>Ville</th><th>Expérience</th><th>Compétences</th><th>Date</th></tr></thead>
            <tbody>
              <?php foreach($derniers as $c): ?>
              <tr>
                <td><div style="display:flex;align-items:center;gap:8px"><div class="cand-av"><?= strtoupper(substr($c['prenom'],0,1).substr($c['nom'],0,1)) ?></div><span style="font-weight:600;color:var(--text)"><?= htmlspecialchars($c['prenom'].' '.$c['nom']) ?></span></div></td>
                <td><?= htmlspecialchars($c['ville']?:'—') ?></td>
                <td><?= htmlspecialchars($c['experience']?:'—') ?></td>
                <td><?php foreach(array_slice(array_filter(array_map('trim',explode(',',$c['competences']??''))),0,3) as $t): ?><span class="tag"><?= htmlspecialchars($t) ?></span> <?php endforeach; ?></td>
                <td><?= date('d/m/Y',strtotime($c['created_at'])) ?></td>
              </tr>
              <?php endforeach; ?>
              <?php if(!$derniers): ?><tr><td colspan="5" style="text-align:center;color:var(--t2);padding:24px">Aucun candidat inscrit</td></tr><?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- ══ RECHERCHE IA (Assistant conversationnel unifié) ══ -->
    <div class="page-section <?= $page==='recherche'?'active':'' ?>">
      <div class="page-header">
        <div>
          <div class="page-title">Recherche IA</div>
          <div class="page-sub">Recherchez des candidats ou posez n'importe quelle question — l'agent IA s'occupe de tout</div>
        </div>
        <a href="comparer.php" class="btn-link">
          <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M18 20V10M12 20V4M6 20v-6"/></svg>
          Comparer des CV
        </a>
      </div>

      <div class="search-conversation">
        <!-- En-tête -->
        <div class="sc-header">
          <div>
            <div class="sc-title">Agent IA CVMatch </div>
          </div>
          <div style="font-size:11px;color:var(--t2)"><?= $total_candidats ?> candidat(s) disponibles</div>
        </div>

        <!-- Tendances marché de l'emploi -->
        <div class="sc-chips">
          <span style="font-size:11px;color:var(--t2);margin-right:2px">Tendances :</span>
          <?php
          $tendances = [
            'Développeur Full Stack','Data Analyst','DevOps Cloud',
            'Product Manager','Designer UI/UX','Cybersécurité',
            'Commercial B2B','Femmes développeuses','IA / Machine Learning',
          ];
          foreach($tendances as $t): ?>
          <span class="chip" onclick="quickSend('<?= $t ?>')"><?= $t ?></span>
          <?php endforeach; ?>
        </div>

        <!-- Corps : conversation -->
        <div class="sc-body" id="scBody">
          <!-- Message de bienvenue -->
          <div class="msg-row">
            <div class="msg-avatar bot">IA</div>
            <div class="msg-bubble bot">
              <div class="msg-meta">Agent CVMatch IA · DeepSeek</div>
              Bonjour <strong><?= htmlspecialchars(explode(' ',$_SESSION['nom'])[0]) ?></strong> ! Je suis votre assistant de recrutement intelligent.<br><br>
              Je peux <strong>chercher des candidats</strong> selon n'importe quel critère, <strong>analyser des profils</strong>, <strong>comparer des CV</strong> ou répondre à toutes vos questions.<br><br>
              Exemple : <em>"Montre-moi les femmes développeuses PHP disponibles à Abidjan avec 2 ans d'expérience"</em>
            </div>
          </div>
        </div>

        <!-- Zone de saisie -->
        <div class="sc-input">
          <textarea id="scInput" rows="1" placeholder="Recherchez un profil ou posez une question… (Entrée pour envoyer)"
                    onkeydown="if(event.key==='Enter'&&!event.shiftKey){event.preventDefault();sendAgent();}"
                    oninput="this.style.height='auto';this.style.height=Math.min(this.scrollHeight,100)+'px'"></textarea>
          <button class="sc-send" id="scSend" onclick="sendAgent()">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><line x1="22" y1="2" x2="11" y2="13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/></svg>
          </button>
        </div>
      </div>
    </div>

    <!-- ══ CANDIDATS ══ -->
    <div class="page-section <?= $page==='candidats'?'active':'' ?>">
      <div class="page-header">
        <div><div class="page-title">Tous les candidats</div><div class="page-sub"><?= $total_candidats ?> inscrit(s)</div></div>
      </div>
      <div class="card">
        <div class="table-wrap">
          <table>
            <thead><tr><th>Candidat</th><th>Email</th><th>Ville</th><th>Expérience</th><th>Compétences</th><th>CV</th><th>Date</th></tr></thead>
            <tbody>
              <?php
              $tous = $db->query("SELECT * FROM candidats ORDER BY created_at DESC")->fetchAll();
              foreach($tous as $c):
                $tags = array_slice(array_filter(array_map('trim',explode(',',$c['competences']??''))),0,3);
              ?>
              <tr>
                <td><div style="display:flex;align-items:center;gap:8px"><div class="cand-av"><?= strtoupper(substr($c['prenom'],0,1).substr($c['nom'],0,1)) ?></div><span style="font-weight:600;color:var(--text)"><?= htmlspecialchars($c['prenom'].' '.$c['nom']) ?></span></div></td>
                <td><?= htmlspecialchars($c['email']) ?></td>
                <td><?= htmlspecialchars($c['ville']?:'—') ?></td>
                <td><?= htmlspecialchars($c['experience']?:'—') ?></td>
                <td><?php foreach($tags as $t): ?><span class="tag"><?= htmlspecialchars($t) ?></span> <?php endforeach; ?></td>
                <td><?php if($c['cv_fichier']): ?><a href="uploads/<?= htmlspecialchars($c['cv_fichier']) ?>" target="_blank" style="font-size:11px;color:var(--y1);font-weight:600">Voir ↗</a><?php else: ?><span style="font-size:11px;color:var(--t2)">—</span><?php endif; ?></td>
                <td><?= date('d/m/Y',strtotime($c['created_at'])) ?></td>
              </tr>
              <?php endforeach; ?>
              <?php if(!$tous): ?><tr><td colspan="7" style="text-align:center;color:var(--t2);padding:24px">Aucun candidat</td></tr><?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>

  </main>
</div>

<script>
// ── Charts ────────────────────────────────────────────────────
const co = { plugins:{legend:{labels:{color:'#4A5E7A',font:{size:11}}}}, scales:{x:{ticks:{color:'#8A9BB5',font:{size:10}},grid:{color:'#D0DDEF'}},y:{ticks:{color:'#8A9BB5',font:{size:10}},grid:{color:'#D0DDEF'}}} };
const ctxV = document.getElementById('chartVilles');
if(ctxV) new Chart(ctxV,{type:'bar',data:{labels:<?= json_encode(array_column($villes,'ville')?:['—']) ?>,datasets:[{label:'Candidats',data:<?= json_encode(array_column($villes,'total')?:[0]) ?>,backgroundColor:'rgba(26,111,212,0.15)',borderColor:'#1A6FD4',borderWidth:1,borderRadius:6}]},options:{...co,responsive:true}});
const ctxE = document.getElementById('chartExp');
if(ctxE) new Chart(ctxE,{type:'doughnut',data:{labels:["< 1 an","1-2 ans","3-5 ans","+5 ans"],datasets:[{data:[15,30,40,15],backgroundColor:['rgba(26,111,212,.6)','rgba(26,111,212,.4)','rgba(26,111,212,.25)','rgba(26,111,212,.1)'],borderColor:'#1A6FD4',borderWidth:1}]},options:{responsive:true,plugins:{legend:{position:'bottom',labels:{color:'#4A5E7A',font:{size:11},padding:12}}}}});

// ── Agent IA conversationnel ──────────────────────────────────
let history = [];

function quickSend(txt){ document.getElementById('scInput').value = txt; sendAgent(); }

function escH(t){ return String(t||'').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/\n/g,'<br>'); }

function addMsg(role, html, isHtml=false){
  const body = document.getElementById('scBody');
  const row  = document.createElement('div');
  row.className = `msg-row${role==='user'?' user':''}`;
  const av   = document.createElement('div');
  av.className = `msg-avatar ${role}`;
  av.textContent = role==='user' ? '<?= strtoupper(substr($_SESSION['nom'],0,1)) ?>' : 'IA';
  const bub  = document.createElement('div');
  bub.className = `msg-bubble ${role}`;
  if(role==='bot') bub.innerHTML = `<div class="msg-meta">Agent CVMatch IA · DeepSeek</div>` + (isHtml ? html : escH(html));
  else bub.textContent = html;
  row.appendChild(av);
  row.appendChild(bub);
  body.appendChild(row);
  body.scrollTop = body.scrollHeight;
  return bub;
}

function addLoading(){
  const body = document.getElementById('scBody');
  const row  = document.createElement('div');
  row.className = 'msg-row';
  row.id = 'loading-msg';
  row.innerHTML = `<div class="msg-avatar bot">IA</div><div class="msg-bubble bot"><div class="msg-meta">Agent CVMatch IA</div><div class="typing"><span></span><span></span><span></span></div></div>`;
  body.appendChild(row);
  body.scrollTop = body.scrollHeight;
}

function removeLoading(){ document.getElementById('loading-msg')?.remove(); }

async function sendAgent(){
  const inp = document.getElementById('scInput');
  const btn = document.getElementById('scSend');
  const txt = inp.value.trim();
  if(!txt) return;

  addMsg('user', txt);
  inp.value = '';
  inp.style.height = 'auto';
  inp.disabled = true;
  btn.disabled  = true;
  addLoading();

  try {
    const fd = new FormData();
    fd.append('agent_message', txt);
    fd.append('historique', JSON.stringify(history));
    const resp = await fetch(window.location.href, {method:'POST', body:fd});
    const data = await resp.json();
    removeLoading();

    history.push({role:'user', content:txt});
    history.push({role:'assistant', content:data.reponse||''});
    if(history.length > 24) history = history.slice(-24);

    // Construire la réponse HTML
    let html = '';

    // Résumé DeepSeek
    if(data.resume){
      html += `<div class="resume-bubble"><div class="resume-label">Résumé IA</div><div class="resume-text">${escH(data.resume)}</div></div>`;
    }

    // Réponse textuelle
    html += `<div>${escH(data.reponse||'')}</div>`;

    // Résultats candidats — cartes profil cliquables
    if(data.resultats && data.resultats.length > 0){
      const nb = data.resultats.length;
      html += `<div style="font-size:11px;color:var(--t1);margin-top:4px;margin-bottom:8px">${nb} profil(s) correspondent · Cliquez sur un profil pour le contacter</div>`;
      html += `<div class="profiles-grid">`;
      data.resultats.forEach(r => {
        const ini  = (r.nom||'?').substring(0,2).toUpperCase();
        const tags = (r.competences||'').split(',').filter(t=>t.trim()).slice(0,3);
        // Photo ou avatar
        const photoHtml = r.photo
          ? `<img src="uploads/${escH(r.photo)}" class="pc-photo" alt="${escH(r.nom)}" onerror="this.style.display='none';this.nextElementSibling.style.display='flex'">`
          : '';
        const avatarStyle = r.photo ? 'display:none' : '';
        // Description courte : ville + expérience
        const desc = [r.experience, r.ville].filter(Boolean).join(' · ') || 'Profil disponible';

        html += `
          <a class="profile-card" href="profil_candidat.php?id=${escH(r.id)}" target="_blank">
            ${photoHtml}
            <div class="pc-avatar" style="${avatarStyle}">${ini}</div>
            <div class="pc-name">${escH(r.nom||'—')}</div>
            <div class="pc-role">${escH(desc)}</div>
            <div class="pc-tags">
              ${tags.map(t=>`<span class="pc-tag">${escH(t.trim())}</span>`).join('')}
            </div>
            <div class="pc-btn">Voir le profil →</div>
          </a>`;
      });
      html += `</div>`;
    }

    addMsg('bot', html, true);

  } catch(e){
    removeLoading();
    addMsg('bot', 'Veuillez réessayer .', false);
  }

  inp.disabled = false;
  btn.disabled  = false;
  inp.focus();
}
</script>

</body>
</html>
