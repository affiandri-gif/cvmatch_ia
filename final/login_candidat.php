<?php
require_once 'config.php';
startSession();

if (isLoggedIn() && $_SESSION['role'] === 'candidat') {
    header('Location: dashboard_candidat.php'); exit;
}

$error   = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $action = $_POST['action'] ?? '';

    // ── CONNEXION ────────────────────────────────────────────
    if ($action === 'login') {
        $email = trim($_POST['email'] ?? '');
        $pass  = $_POST['password'] ?? '';

        if (!$email || !$pass) {
            $error = 'Veuillez remplir tous les champs.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Adresse email invalide.';
        } else {
            try {
                $db   = getDB();
                $stmt = $db->prepare("SELECT id, nom, prenom, password FROM candidats WHERE email = ? LIMIT 1");
                $stmt->execute([$email]);
                $user = $stmt->fetch();

                if ($user && password_verify($pass, $user['password'])) {
                    $_SESSION['user_id'] = $user['id'];
                    $_SESSION['role']    = 'candidat';
                    $_SESSION['nom']     = $user['prenom'] . ' ' . $user['nom'];
                    header('Location: dashboard_candidat.php');
                    exit;
                } else {
                    $error = 'Email ou mot de passe incorrect.';
                }
            } catch (Exception $e) {
                $error = 'Erreur de connexion à la base de données.';
            }
        }
    }

    // ── INSCRIPTION ──────────────────────────────────────────
    if ($action === 'register') {
        $prenom = trim($_POST['prenom'] ?? '');
        $nom    = trim($_POST['nom']    ?? '');
        $email  = trim($_POST['email']  ?? '');
        $pass   = $_POST['password']    ?? '';
        $pass2  = $_POST['password2']   ?? '';

        if (!$prenom || !$nom || !$email || !$pass || !$pass2) {
            $error = 'Tous les champs sont obligatoires.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Adresse email invalide.';
        } elseif (strlen($pass) < 6) {
            $error = 'Le mot de passe doit contenir au moins 6 caractères.';
        } elseif ($pass !== $pass2) {
            $error = 'Les mots de passe ne correspondent pas.';
        } else {
            try {
                $db   = getDB();

                // Vérifier si email existe déjà
                $check = $db->prepare("SELECT id FROM candidats WHERE email = ? LIMIT 1");
                $check->execute([$email]);
                if ($check->fetch()) {
                    $error = 'Cette adresse email est déjà utilisée.';
                } else {
                    // Insérer le nouveau candidat
                    $hash = password_hash($pass, PASSWORD_BCRYPT, ['cost' => 10]);
                    $stmt = $db->prepare(
                        "INSERT INTO candidats (nom, prenom, email, password, created_at)
                         VALUES (?, ?, ?, ?, NOW())"
                    );
                    $stmt->execute([$nom, $prenom, $email, $hash]);
                    $new_id = (int)$db->lastInsertId();

                    if ($new_id > 0) {
                        $_SESSION['user_id'] = $new_id;
                        $_SESSION['role']    = 'candidat';
                        $_SESSION['nom']     = $prenom . ' ' . $nom;
                        header('Location: dashboard_candidat.php');
                        exit;
                    } else {
                        $error = 'Erreur lors de la création du compte. Réessayez.';
                    }
                }
            } catch (Exception $e) {
                $error = 'Erreur base de données : ' . $e->getMessage();
            }
        }
    }
}

$tab = $_GET['tab'] ?? 'register';
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>CVMatch IA — Espace Candidat</title>
  <link rel="stylesheet" href="assets/css/style.css">
  <style>
    body { display:flex;flex-direction:column;min-height:100vh; }
    .navbar {
      display:flex;align-items:center;justify-content:space-between;
      padding:0 40px;height:56px;background:var(--y1);
      position:sticky;top:0;z-index:100;
    }
    .navbar .brand { font-family:'Nunito',sans-serif;font-size:20px;font-weight:800;color:#fff;text-decoration:none; }
    main { flex:1;display:flex;align-items:center;justify-content:center;padding:40px 24px;background:var(--bg); }
    .form-container { width:100%;max-width:460px;animation:fadeInUp .4s ease; }
    .page-title { font-family:'Nunito',sans-serif;font-size:22px;font-weight:800;color:var(--text);text-align:center;margin-bottom:4px; }
    .page-subtitle { font-size:14px;color:var(--t1);text-align:center;margin-bottom:24px; }
    .page-subtitle span { color:var(--y1);font-weight:700; }
    .tabs { display:flex;gap:4px;background:var(--bg2);border:0.5px solid var(--brd);padding:4px;border-radius:10px;margin-bottom:20px; }
    .tab-btn { flex:1;padding:9px;border-radius:7px;font-size:13px;font-weight:700;font-family:'Nunito',sans-serif;cursor:pointer;text-align:center;color:var(--t1);border:none;background:transparent;transition:all .2s; }
    .tab-btn.active { background:var(--y1);color:#fff; }
    .tab-panel { display:none; }
    .tab-panel.active { display:block; }
    .row-2 { display:grid;grid-template-columns:1fr 1fr;gap:12px; }

    /* ── Œil mot de passe ── */
    .pw-wrap { position:relative; }
    .pw-wrap input { padding-right:40px !important; }
    .pw-eye {
      position:absolute;right:12px;top:50%;transform:translateY(-50%);
      cursor:pointer;color:var(--t2);transition:color .15s;
      background:none;border:none;padding:0;display:flex;align-items:center;
    }
    .pw-eye:hover { color:var(--y1); }

    .btn-submit {
      width:100%;padding:13px;background:var(--y1);color:#fff;
      border:none;border-radius:40px;
      font-family:'Nunito',sans-serif;font-size:15px;font-weight:800;
      cursor:pointer;transition:all .2s;margin-top:6px;
    }
    .btn-submit:hover { background:var(--y2);transform:translateY(-1px); }
    .btn-ghost {
      width:100%;padding:12px;background:transparent;color:var(--t1);
      border:0.5px solid var(--brd);border-radius:40px;
      font-family:'Nunito',sans-serif;font-size:13px;font-weight:600;
      cursor:pointer;transition:all .2s;margin-top:8px;
    }
    .btn-ghost:hover { border-color:var(--y1);color:var(--y1); }
    .back-link { display:flex;align-items:center;gap:6px;font-size:12px;color:var(--t2);text-decoration:none;margin-bottom:20px;transition:color .2s; }
    .back-link:hover { color:var(--y1); }
    .forgot { font-size:12px;color:var(--y3);text-decoration:none;display:block;text-align:right;margin-top:-6px;margin-bottom:14px; }
    .forgot:hover { color:var(--y1); }
    .alert { padding:10px 14px;border-radius:8px;font-size:13px;margin-bottom:14px; }
    .alert-error { background:rgba(200,50,50,.07);border:0.5px solid rgba(200,50,50,.3);color:#c03030; }
    footer { background:var(--y1);padding:14px;text-align:center;font-size:12px;color:rgba(255,255,255,.8); }
  </style>
</head>
<body>

<nav class="navbar">
  <a href="index.php" class="brand">CVmatch ia</a>
</nav>

<main>
  <div class="form-container">

    <a href="index.php" class="back-link">
      <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M19 12H5M12 5l-7 7 7 7"/></svg>
      Retour à l'accueil
    </a>

    <div class="page-title">Bienvenue dans<br>l'espace candidats</div>
    <div class="page-subtitle">Inscrivez-<span>Vous !</span></div>

    <?php if ($error): ?>
    <div class="alert alert-error">⚠️ <?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <div class="tabs">
      <button class="tab-btn <?= $tab==='register'?'active':'' ?>" onclick="switchTab('register')">S'inscrire</button>
      <button class="tab-btn <?= $tab==='login'?'active':'' ?>" onclick="switchTab('login')">Se connecter</button>
    </div>

    <!-- INSCRIPTION -->
    <div class="tab-panel <?= $tab==='register'?'active':'' ?>" id="panel-register">
      <form method="POST" action="">
        <input type="hidden" name="action" value="register">
        <div class="row-2">
          <div class="form-group">
            <label>Prénoms *</label>
            <input type="text" name="prenom" placeholder="Kouamé" value="<?= htmlspecialchars($_POST['prenom']??'') ?>" required>
          </div>
          <div class="form-group">
            <label>Nom *</label>
            <input type="text" name="nom" placeholder="Assi" value="<?= htmlspecialchars($_POST['nom']??'') ?>" required>
          </div>
        </div>
        <div class="form-group">
          <label>Adresse email *</label>
          <input type="email" name="email" placeholder="email@exemple.com" value="<?= htmlspecialchars($_POST['email']??'') ?>" required>
        </div>
        <div class="form-group">
          <label>Mot de passe * (min. 6 caractères)</label>
          <div class="pw-wrap">
            <input type="password" name="password" id="reg-pw" placeholder="••••••••" required>
            <button type="button" class="pw-eye" onclick="togglePw('reg-pw', this)">
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
            </button>
          </div>
        </div>
        <div class="form-group">
          <label>Confirmer le mot de passe *</label>
          <div class="pw-wrap">
            <input type="password" name="password2" id="reg-pw2" placeholder="••••••••" required>
            <button type="button" class="pw-eye" onclick="togglePw('reg-pw2', this)">
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
            </button>
          </div>
        </div>
        <button type="submit" class="btn-submit">Créer mon compte</button>
      </form>
    </div>

    <!-- CONNEXION -->
    <div class="tab-panel <?= $tab==='login'?'active':'' ?>" id="panel-login">
      <form method="POST" action="">
        <input type="hidden" name="action" value="login">
        <div class="form-group">
          <label>Adresse email</label>
          <input type="email" name="email" placeholder="email@exemple.com" value="<?= htmlspecialchars($_POST['email']??'') ?>" required>
        </div>
        <div class="form-group">
          <label>Mot de passe</label>
          <div class="pw-wrap">
            <input type="password" name="password" id="log-pw" placeholder="••••••••" required>
            <button type="button" class="pw-eye" onclick="togglePw('log-pw', this)">
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
            </button>
          </div>
        </div>
        <a href="#" class="forgot">Mot de passe oublié ?</a>
        <button type="submit" class="btn-submit">Se connecter</button>
        <button type="button" class="btn-ghost" onclick="switchTab('register')">Créer un compte gratuitement</button>
      </form>
    </div>

  </div>
</main>

<footer>© <?= date('Y') ?> CVMatch IA</footer>

<script>
function switchTab(t) {
  document.querySelectorAll('.tab-panel').forEach(p => p.classList.remove('active'));
  document.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
  document.getElementById('panel-' + t).classList.add('active');
  document.querySelectorAll('.tab-btn')[t === 'register' ? 0 : 1].classList.add('active');
}

function togglePw(id, btn) {
  const inp = document.getElementById(id);
  const isText = inp.type === 'text';
  inp.type = isText ? 'password' : 'text';
  btn.innerHTML = isText
    ? `<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>`
    : `<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"><path d="M17.94 17.94A10.07 10.07 0 0112 20c-7 0-11-8-11-8a18.45 18.45 0 015.06-5.94M9.9 4.24A9.12 9.12 0 0112 4c7 0 11 8 11 8a18.5 18.5 0 01-2.16 3.19m-6.72-1.07a3 3 0 11-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg>`;
  btn.style.color = isText ? 'var(--t2)' : 'var(--y1)';
}
</script>
</body>
</html>
