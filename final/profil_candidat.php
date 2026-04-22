<?php
require_once 'config.php';
requireLogin('recruteur');

$db = getDB();
$id = (int)($_GET['id'] ?? 0);

if (!$id) { header('Location: dashboard_recruteur.php'); exit; }

$stmt = $db->prepare("SELECT * FROM candidats WHERE id = ? LIMIT 1");
$stmt->execute([$id]);
$c = $stmt->fetch();

if (!$c) { header('Location: dashboard_recruteur.php'); exit; }

$tags = array_filter(array_map('trim', explode(',', $c['competences'] ?? '')));
$initiales = strtoupper(substr($c['prenom'],0,1) . substr($c['nom'],0,1));
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= htmlspecialchars($c['prenom'].' '.$c['nom']) ?> — CVMatch IA</title>
  <link rel="stylesheet" href="assets/css/style.css">
  <style>
    body { display:flex;flex-direction:column;min-height:100vh;background:var(--bg); }

    .topnav {
      display:flex;align-items:center;justify-content:space-between;
      padding:0 28px;height:56px;background:var(--y1);
      position:sticky;top:0;z-index:100;
    }
    .topnav-brand { font-family:'Nunito',sans-serif;font-size:20px;font-weight:800;color:#fff;text-decoration:none; }
    .topnav-back {
      display:flex;align-items:center;gap:6px;font-size:13px;
      color:rgba(255,255,255,.85);text-decoration:none;font-weight:600;
    }
    .topnav-back:hover { color:#fff; }

    main { flex:1;max-width:720px;margin:0 auto;padding:32px 24px;width:100%; }

    /* ── Hero profil ── */
    .profile-hero {
      background:var(--bg2);border:0.5px solid var(--brd);
      border-radius:20px;padding:32px;margin-bottom:20px;
      display:flex;gap:24px;align-items:flex-start;
    }

    .hero-photo {
      width:100px;height:100px;border-radius:50%;
      object-fit:cover;border:3px solid var(--brd2);flex-shrink:0;
    }
    .hero-avatar {
      width:100px;height:100px;border-radius:50%;
      background:var(--y1);color:#fff;
      display:flex;align-items:center;justify-content:center;
      font-size:34px;font-weight:800;flex-shrink:0;
      border:3px solid var(--brd2);
      font-family:'Nunito',sans-serif;
    }

    .hero-info { flex:1;min-width:0; }
    .hero-name {
      font-size:26px;font-weight:800;color:var(--text);
      font-family:'Nunito',sans-serif;margin-bottom:4px;
    }
    .hero-role {
      font-size:14px;color:var(--t1);margin-bottom:12px;
      display:flex;align-items:center;gap:8px;flex-wrap:wrap;
    }
    .hero-role span {
      display:inline-flex;align-items:center;gap:5px;
      font-size:12px;color:var(--t2);
    }
    .hero-tags { display:flex;gap:6px;flex-wrap:wrap;margin-bottom:16px; }
    .htag {
      font-size:12px;background:var(--y4);border:0.5px solid var(--brd2);
      padding:4px 12px;border-radius:20px;color:var(--y1);font-weight:600;
    }

    /* Boutons contact */
    .contact-row { display:flex;gap:10px;flex-wrap:wrap; }
    .btn-contact {
      display:inline-flex;align-items:center;gap:7px;
      padding:10px 20px;border-radius:40px;font-size:13px;
      font-weight:700;font-family:'Nunito',sans-serif;
      cursor:pointer;text-decoration:none;transition:all .2s;border:none;
    }
    .btn-primary-c { background:var(--y1);color:#fff; }
    .btn-primary-c:hover { background:var(--y2);transform:translateY(-1px); }
    .btn-outline-c { background:transparent;border:1.5px solid var(--y1);color:var(--y1); }
    .btn-outline-c:hover { background:var(--y4); }

    /* ── Sections ── */
    .section { background:var(--bg2);border:0.5px solid var(--brd);border-radius:14px;padding:22px;margin-bottom:16px; }
    .section-title {
      font-size:12px;font-weight:700;color:var(--y1);
      text-transform:uppercase;letter-spacing:.06em;
      margin-bottom:14px;font-family:'Nunito',sans-serif;
      display:flex;align-items:center;gap:8px;
    }

    /* Info items */
    .info-grid { display:grid;grid-template-columns:1fr 1fr;gap:12px; }
    .info-item { padding:10px 14px;background:var(--bg3);border-radius:8px; }
    .info-label { font-size:10px;color:var(--t2);text-transform:uppercase;letter-spacing:.05em;margin-bottom:3px; }
    .info-val { font-size:13px;font-weight:600;color:var(--text); }

    /* CV link */
    .cv-box {
      display:flex;align-items:center;gap:14px;
      padding:14px 16px;background:var(--y4);
      border:1px solid var(--brd2);border-radius:10px;
    }
    .cv-icon {
      width:44px;height:44px;border-radius:10px;
      background:var(--y1);display:flex;align-items:center;
      justify-content:center;flex-shrink:0;
    }
    .cv-name { font-size:13px;font-weight:700;color:var(--text); }
    .cv-meta { font-size:11px;color:var(--t1);margin-top:2px; }
    .cv-btn {
      margin-left:auto;font-size:12px;font-weight:700;
      color:var(--y1);text-decoration:none;
      background:var(--bg2);padding:6px 16px;
      border-radius:20px;border:0.5px solid var(--brd2);
      transition:all .15s;
    }
    .cv-btn:hover { background:var(--y1);color:#fff; }

    /* Badge disponible */
    .badge-dispo {
      display:inline-block;padding:3px 12px;border-radius:20px;
      font-size:11px;font-weight:700;
      background:rgba(91,173,111,.12);color:#3a8a3a;
      border:0.5px solid rgba(91,173,111,.4);
    }

    /* Modal email */
    .modal-overlay {
      display:none;position:fixed;inset:0;
      background:rgba(0,0,0,.4);z-index:200;
      align-items:center;justify-content:center;
    }
    .modal-overlay.open { display:flex; }
    .modal {
      background:var(--bg2);border-radius:16px;padding:28px;
      width:100%;max-width:460px;
      border:0.5px solid var(--brd);animation:fadeInUp .25s ease;
    }
    .modal-title { font-size:18px;font-weight:800;font-family:'Nunito',sans-serif;color:var(--text);margin-bottom:16px; }
    .modal textarea {
      width:100%;padding:12px;background:var(--bg3);
      border:0.5px solid var(--brd);border-radius:8px;
      font-size:13px;color:var(--text);font-family:'Open Sans',sans-serif;
      resize:vertical;min-height:120px;outline:none;
    }
    .modal textarea:focus { border-color:var(--y1); }
    .modal-actions { display:flex;gap:8px;margin-top:14px;justify-content:flex-end; }
    .btn-cancel { padding:9px 20px;background:var(--bg3);border:0.5px solid var(--brd);border-radius:20px;font-size:13px;cursor:pointer;color:var(--t1); }
    .btn-send { padding:9px 20px;background:var(--y1);color:#fff;border:none;border-radius:20px;font-size:13px;font-weight:700;font-family:'Nunito',sans-serif;cursor:pointer; }
    .btn-send:hover { background:var(--y2); }
  </style>
</head>
<body>

<nav class="topnav">
  <a href="dashboard_recruteur.php?page=recherche" class="topnav-back">
    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M19 12H5M12 5l-7 7 7 7"/></svg>
    Retour à la recherche
  </a>
  <a href="index.php" class="topnav-brand">CVmatch ia</a>
</nav>

<main>

  <!-- ── HERO ── -->
  <div class="profile-hero">

    <?php if (!empty($c['photo'])): ?>
    <img src="uploads/<?= htmlspecialchars($c['photo']) ?>"
         class="hero-photo" alt="<?= htmlspecialchars($c['prenom']) ?>"
         onerror="this.style.display='none';document.getElementById('av').style.display='flex'">
    <div class="hero-avatar" id="av" style="display:none"><?= $initiales ?></div>
    <?php else: ?>
    <div class="hero-avatar"><?= $initiales ?></div>
    <?php endif; ?>

    <div class="hero-info">
      <div class="hero-name"><?= htmlspecialchars($c['prenom'].' '.$c['nom']) ?></div>

      <div class="hero-role">
        <?php if ($c['experience']): ?>
        <span>
          <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"><rect x="2" y="7" width="20" height="14" rx="2"/><path d="M16 7V5a2 2 0 00-4 0v2M9 11h6"/></svg>
          <?= htmlspecialchars($c['experience']) ?>
        </span>
        <?php endif; ?>
        <?php if ($c['ville']): ?>
        <span>
          <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0118 0z"/><circle cx="12" cy="10" r="3"/></svg>
          <?= htmlspecialchars($c['ville']) ?>
        </span>
        <?php endif; ?>
        <span class="badge-dispo">✓ Disponible</span>
      </div>

      <?php if ($tags): ?>
      <div class="hero-tags">
        <?php foreach(array_slice($tags,0,6) as $t): ?>
        <span class="htag"><?= htmlspecialchars($t) ?></span>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>

      <!-- Boutons contact -->
      <div class="contact-row">
        <button class="btn-contact btn-primary-c" onclick="openModal()">
          <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><polyline points="22,6 12,13 2,6"/></svg>
          Contacter par email
        </button>
        <?php if (!empty($c['telephone'])): ?>
        <a href="tel:<?= htmlspecialchars($c['telephone']) ?>" class="btn-contact btn-outline-c">
          <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"><path d="M22 16.92v3a2 2 0 01-2.18 2 19.79 19.79 0 01-8.63-3.07A19.5 19.5 0 013.07 10a19.79 19.79 0 01-3.07-8.67A2 2 0 012 1.84h3a2 2 0 012 1.72c.127.96.361 1.903.7 2.81a2 2 0 01-.45 2.11L6.09 9.91a16 16 0 006 6l1.27-1.27a2 2 0 012.11-.45c.907.339 1.85.573 2.81.7A2 2 0 0122 16.92z"/></svg>
          <?= htmlspecialchars($c['telephone']) ?>
        </a>
        <?php endif; ?>
        <?php if (!empty($c['cv_fichier'])): ?>
        <a href="uploads/<?= htmlspecialchars($c['cv_fichier']) ?>" target="_blank" class="btn-contact btn-outline-c">
          <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"><path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
          Voir le CV
        </a>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <!-- ── INFOS ── -->
  <div class="section">
    <div class="section-title">
      <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"><circle cx="12" cy="8" r="4"/><path d="M4 20c0-4 3.6-7 8-7s8 3 8 7"/></svg>
      Informations personnelles
    </div>
    <div class="info-grid">
      <div class="info-item">
        <div class="info-label">Email</div>
        <div class="info-val"><?= htmlspecialchars($c['email']) ?></div>
      </div>
      <div class="info-item">
        <div class="info-label">Téléphone</div>
        <div class="info-val"><?= htmlspecialchars($c['telephone'] ?: '—') ?></div>
      </div>
      <div class="info-item">
        <div class="info-label">Ville</div>
        <div class="info-val"><?= htmlspecialchars($c['ville'] ?: '—') ?></div>
      </div>
      <div class="info-item">
        <div class="info-label">Expérience</div>
        <div class="info-val"><?= htmlspecialchars($c['experience'] ?: '—') ?></div>
      </div>
    </div>
  </div>

  <!-- ── COMPÉTENCES ── -->
  <?php if ($tags): ?>
  <div class="section">
    <div class="section-title">
      <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"><polyline points="16 18 22 12 16 6"/><polyline points="8 6 2 12 8 18"/></svg>
      Compétences
    </div>
    <div style="display:flex;gap:8px;flex-wrap:wrap">
      <?php foreach($tags as $t): ?>
      <span class="htag"><?= htmlspecialchars($t) ?></span>
      <?php endforeach; ?>
    </div>
  </div>
  <?php endif; ?>

  <!-- ── CV ── -->
  <?php if (!empty($c['cv_fichier'])): ?>
  <div class="section">
    <div class="section-title">
      <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"><path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
      Curriculum Vitae
    </div>
    <div class="cv-box">
      <div class="cv-icon">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="1.5" stroke-linecap="round"><path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
      </div>
      <div>
        <div class="cv-name"><?= htmlspecialchars($c['cv_fichier']) ?></div>
        <div class="cv-meta">CV déposé par le candidat</div>
      </div>
      <a href="uploads/<?= htmlspecialchars($c['cv_fichier']) ?>" target="_blank" class="cv-btn">
        Télécharger ↗
      </a>
    </div>
  </div>
  <?php endif; ?>

  <!-- ── Inscrit le ── -->
  <div style="text-align:center;font-size:11px;color:var(--t2);margin-top:8px">
    Candidat inscrit le <?= date('d/m/Y', strtotime($c['created_at'])) ?>
  </div>

</main>

<!-- ── MODAL EMAIL ── -->
<div class="modal-overlay" id="emailModal" onclick="if(event.target===this)closeModal()">
  <div class="modal">
    <div class="modal-title">Contacter <?= htmlspecialchars($c['prenom']) ?></div>
    <div class="form-group">
      <label>Adresse email du candidat</label>
      <input type="email" value="<?= htmlspecialchars($c['email']) ?>" readonly style="background:var(--bg3);opacity:.7">
    </div>
    <div class="form-group">
      <label>Objet</label>
      <input type="text" id="emailSubject" value="Opportunité de recrutement — CVMatch IA">
    </div>
    <div class="form-group" style="margin-bottom:0">
      <label>Message</label>
      <textarea id="emailBody">Bonjour <?= htmlspecialchars($c['prenom']) ?>,

Votre profil a retenu notre attention sur CVMatch IA. Nous souhaiterions vous proposer une opportunité correspondant à vos compétences.

Pourriez-vous nous contacter pour en discuter ?

Cordialement,
<?= htmlspecialchars($_SESSION['nom']) ?></textarea>
    </div>
    <div class="modal-actions">
      <button class="btn-cancel" onclick="closeModal()">Annuler</button>
      <a id="mailtoLink" href="#" class="btn-send" onclick="sendEmail()">
        Envoyer →
      </a>
    </div>
  </div>
</div>

<script>
function openModal(){
  document.getElementById('emailModal').classList.add('open');
}
function closeModal(){
  document.getElementById('emailModal').classList.remove('open');
}
function sendEmail(){
  const to      = <?= json_encode($c['email']) ?>;
  const subject = encodeURIComponent(document.getElementById('emailSubject').value);
  const body    = encodeURIComponent(document.getElementById('emailBody').value);
  window.location.href = `mailto:${to}?subject=${subject}&body=${body}`;
  closeModal();
}
// Fermer avec Echap
document.addEventListener('keydown', e => { if(e.key==='Escape') closeModal(); });
</script>

</body>
</html>
