<?php
require_once 'config.php';
startSession();
if (isLoggedIn()) {
    header('Location: ' . ($_SESSION['role'] === 'recruteur' ? 'dashboard_recruteur.php' : 'dashboard_candidat.php'));
    exit;
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>CVMatch IA</title>
  <link rel="stylesheet" href="assets/css/style.css">
  <style>
    body { display:flex;flex-direction:column;min-height:100vh; }

    .navbar {
      display:flex;align-items:center;justify-content:space-between;
      padding:0 40px;height:56px;
      background:var(--y1);border-bottom:none;
      position:sticky;top:0;z-index:100;
    }
    .navbar .brand {
      font-family:'Nunito',sans-serif;font-size:20px;font-weight:800;
      color:#fff;text-decoration:none;letter-spacing:-0.5px;
    }
    .nav-links { display:flex;align-items:center;gap:32px; }
    .nav-links a { font-size:14px;font-weight:500;color:#fff;text-decoration:none;transition:opacity .2s; }
    .nav-links a:hover { opacity:.6; }

    .hero-section {
      flex:1;display:flex;flex-direction:column;
      align-items:center;justify-content:center;
      padding:80px 24px 60px;text-align:center;background:var(--bg);
    }

    .hero-text {
      font-family:'Nunito',sans-serif;
      font-size:clamp(28px,4vw,52px);font-weight:800;
      color:var(--text);max-width:640px;line-height:1.2;
      margin-bottom:56px;letter-spacing:-1px;
    }
    .hero-text span { color:var(--y1); }

    .role-buttons { display:flex;gap:24px;justify-content:center; }

    .role-btn {
      display:flex;align-items:center;justify-content:center;gap:10px;
      width:200px;padding:16px 24px;border-radius:40px;
      font-family:'Nunito',sans-serif;font-size:15px;font-weight:700;
      cursor:pointer;text-decoration:none;border:2px solid var(--y1);
      transition:all .2s cubic-bezier(.34,1.56,.64,1);
    }
    .role-btn:hover { transform:translateY(-3px) scale(1.03); }

    .role-btn-recruteur { background:transparent;color:var(--y1); }
    .role-btn-recruteur:hover { background:var(--y1);color:#fff; }

    .role-btn-candidat { background:var(--y1);color:#fff; }
    .role-btn-candidat:hover { background:var(--y2);border-color:var(--y2); }

    .stat-bar {
      display:flex;justify-content:center;gap:64px;
      padding:28px 40px;background:var(--bg2);
      border-top:0.5px solid var(--brd);
    }
    .stat-item { text-align:center; }
    .stat-value { font-family:'Nunito',sans-serif;font-size:26px;font-weight:800;color:var(--y1); }
    .stat-label { font-size:12px;color:var(--t1);margin-top:2px; }

    footer {
      background:var(--y1);padding:18px 40px;
      display:flex;align-items:center;justify-content:space-between;
    }
    .footer-brand { font-family:'Nunito',sans-serif;font-size:15px;font-weight:800;color:#fff; }
    .footer-links { display:flex;gap:20px; }
    .footer-links a { font-size:12px;color:rgba(0,0,0,.7);text-decoration:none;font-weight:500; }
    .footer-links a:hover { color:#fff; }
    .footer-text { font-size:12px;color:rgba(0,0,0,.6); }
  </style>
</head>
<body>

  <nav class="navbar">
    <a href="index.php" class="brand">CVmatch ia</a>
    <div class="nav-links">
      <a href="login_candidat.php">Connexion</a>
      <a href="#apropos">A propos</a>
    </div>
  </nav>

  <section class="hero-section">
    <div class="hero-text">
      Grâce à <span>CVmatch</span>, plus de CV non lus.<br>Plus de temps perdu.
    </div>
    <div class="role-buttons">
      <a href="login_recruteur.php" class="role-btn role-btn-recruteur">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"><rect x="2" y="7" width="20" height="14" rx="2"/><path d="M16 7V5a2 2 0 00-4 0v2M9 11h6M9 15h4"/></svg>
        Recruteurs
      </a>
      <a href="login_candidat.php" class="role-btn role-btn-candidat">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"><circle cx="12" cy="8" r="4"/><path d="M4 20c0-4 3.6-7 8-7s8 3 8 7"/></svg>
        Candidats
      </a>
    </div>
  </section>

  <div class="stat-bar">
    <div class="stat-item"><div class="stat-value">500+</div><div class="stat-label">Candidats inscrits</div></div>
    <div class="stat-item"><div class="stat-value">98 %</div><div class="stat-label">Précision matching</div></div>
    <div class="stat-item"><div class="stat-value">3 s</div><div class="stat-label">Analyse par CV</div></div>
    <div class="stat-item"><div class="stat-value">100 %</div><div class="stat-label">Gratuit</div></div>
  </div>

  <section id="apropos" style="padding:60px 40px;background:var(--bg);max-width:800px;margin:0 auto;text-align:center">
    <h2 style="font-family:'Nunito',sans-serif;font-size:28px;font-weight:800;margin-bottom:16px">À propos de <span style="color:var(--y1)">CVMatch IA</span></h2>
    <p style="font-size:15px;color:var(--t1);line-height:1.8">CVMatch IA est une plateforme de recrutement intelligent née d'un constat simple : trop de talents passent inaperçus, trop de recruteurs perdent du temps. Grâce à l'intelligence artificielle, nous analysons chaque CV en quelques secondes et connectons les meilleurs profils aux meilleures opportunités. Conçu pour le marché africain.</p>
  </section>

  <footer>
    <div class="footer-brand">CVmatch ia</div>
    <div class="footer-links">
      <a href="#">Mentions légales</a>
      <a href="#">Contact</a>
      <a href="#apropos">À propos</a>
    </div>
    <div class="footer-text">© <?= date('Y') ?> CVMatch IA</div>
  </footer>

</body>
</html>
