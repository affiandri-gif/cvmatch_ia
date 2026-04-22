<?php
// comparer.php — Page de comparaison multicritères + scoring intelligent
require_once 'config.php';
requireLogin('recruteur');
require_once 'ia_connector.php';

$db = getDB();
$tous_cvs = $db->query("SELECT id,nom,prenom,email,ville,experience,competences FROM candidats")->fetchAll();

$resultat  = null;
$error     = '';
$query     = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $query       = trim($_POST['query'] ?? '');
    $ids_selects = $_POST['candidats_ids'] ?? [];
    $top_n       = (int)($_POST['top_n'] ?? 3);

    if (!$query) {
        $error = 'Décrivez le poste recherché.';
    } elseif (count($ids_selects) < 2) {
        $error = 'Sélectionnez au moins 2 candidats à comparer.';
    } else {
        $cvs_selected = array_filter($tous_cvs, fn($cv) => in_array($cv['id'], $ids_selects));
        $resultat = comparerCVs($query, array_values($cvs_selected), min($top_n, count($cvs_selected)));
        if (!$resultat) $error = 'Erreur de connexion au service IA. Vérifiez que le microservice est démarré.';
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>CVMatch IA — Comparaison intelligente</title>
  <link rel="stylesheet" href="assets/css/style.css">
  <style>
    body { display:flex;flex-direction:column;min-height:100vh;background:var(--bg); }
    .topnav { display:flex;align-items:center;justify-content:space-between;padding:0 32px;height:56px;background:var(--y1);position:sticky;top:0;z-index:100; }
    .topnav a.brand { font-family:'Nunito',sans-serif;font-size:20px;font-weight:800;color:#fff;text-decoration:none; }
    .topnav .links { display:flex;gap:20px; }
    .topnav .links a { font-size:13px;color:rgba(255,255,255,.85);text-decoration:none;font-weight:600; }
    .topnav .links a:hover { color:#fff; }

    main { flex:1;padding:32px;max-width:1100px;margin:0 auto;width:100%; }

    .page-title { font-size:26px;font-weight:800;font-family:'Nunito',sans-serif;color:var(--text);margin-bottom:6px; }
    .page-sub { font-size:13px;color:var(--t1);margin-bottom:28px; }

    /* ── Formulaire ── */
    .form-card { background:var(--bg2);border:0.5px solid var(--brd);border-radius:12px;padding:24px;margin-bottom:24px; }
    .form-title { font-size:13px;font-weight:700;color:var(--y1);text-transform:uppercase;letter-spacing:.05em;margin-bottom:14px;font-family:'Nunito',sans-serif; }

    .candidats-grid { display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:8px;max-height:280px;overflow-y:auto;padding:4px; }
    .cand-check { display:flex;align-items:center;gap:10px;padding:10px 12px;border-radius:8px;border:0.5px solid var(--brd);background:var(--bg3);cursor:pointer;transition:all .15s; }
    .cand-check:hover { border-color:var(--y1);background:var(--y4); }
    .cand-check input[type=checkbox] { accent-color:var(--y1);width:15px;height:15px;cursor:pointer; }
    .cand-check-name { font-size:12px;font-weight:600;color:var(--text); }
    .cand-check-info { font-size:10px;color:var(--t2); }

    .btn-compare { background:var(--y1);color:#fff;border:none;border-radius:40px;padding:12px 36px;font-family:'Nunito',sans-serif;font-size:15px;font-weight:800;cursor:pointer;transition:all .2s; }
    .btn-compare:hover { background:var(--y2);transform:translateY(-1px); }

    /* ── Résultats ── */
    .winner-card { background:var(--y4);border:2px solid var(--y1);border-radius:16px;padding:24px;margin-bottom:24px;display:flex;align-items:center;gap:20px; }
    .winner-badge { width:64px;height:64px;border-radius:50%;background:var(--y1);color:#fff;display:flex;align-items:center;justify-content:center;font-size:22px;font-weight:800;flex-shrink:0;font-family:'Nunito',sans-serif; }
    .winner-name { font-size:22px;font-weight:800;color:var(--text);font-family:'Nunito',sans-serif; }
    .winner-score { font-size:36px;font-weight:900;color:var(--y1);font-family:'Nunito',sans-serif;margin-left:auto; }
    .winner-meta { font-size:13px;color:var(--t1);margin-top:3px; }
    .winner-justif { font-size:14px;color:var(--text);line-height:1.7;margin-top:8px;font-style:italic; }

    /* ── Score bars ── */
    .score-section { margin-bottom:24px; }
    .score-section-title { font-size:15px;font-weight:700;font-family:'Nunito',sans-serif;color:var(--text);margin-bottom:14px; }

    .candidat-scores { background:var(--bg2);border:0.5px solid var(--brd);border-radius:12px;padding:18px;margin-bottom:12px; }
    .cand-header { display:flex;align-items:center;justify-content:space-between;margin-bottom:14px; }
    .cand-header-left { display:flex;align-items:center;gap:10px; }
    .mini-av { width:36px;height:36px;border-radius:50%;background:var(--y1);color:#fff;display:flex;align-items:center;justify-content:center;font-size:12px;font-weight:800;flex-shrink:0; }
    .cand-n { font-size:14px;font-weight:700;color:var(--text); }
    .cand-m { font-size:11px;color:var(--t1); }

    .niveau-badge { padding:4px 12px;border-radius:20px;font-size:11px;font-weight:700;font-family:'Nunito',sans-serif; }
    .niveau-Excellent { background:rgba(26,111,212,.15);color:var(--y1);border:0.5px solid var(--y1); }
    .niveau-Bon       { background:rgba(26,111,212,.1);color:#2D87F0;border:0.5px solid #2D87F0; }
    .niveau-Moyen     { background:rgba(180,140,0,.1);color:#8B6914;border:0.5px solid #c9a020; }
    .niveau-Faible    { background:rgba(200,50,50,.1);color:#a03030;border:0.5px solid #c05050; }

    .score-bars { display:flex;flex-direction:column;gap:8px; }
    .score-bar-row { display:flex;align-items:center;gap:10px; }
    .bar-label { font-size:11px;color:var(--t1);width:130px;flex-shrink:0; }
    .bar-label strong { color:var(--text); }
    .bar-track { flex:1;height:8px;background:var(--bg3);border-radius:4px;overflow:hidden; }
    .bar-fill { height:100%;border-radius:4px;transition:width 1s ease; }
    .bar-score { font-size:11px;font-weight:700;width:38px;text-align:right;flex-shrink:0; }

    .bar-semantique   .bar-fill { background:var(--y1); }
    .bar-competences  .bar-fill { background:#2D87F0; }
    .bar-experience   .bar-fill { background:#5BAD6F; }
    .bar-localisation .bar-fill { background:#E07B39; }

    .competences-found { display:flex;gap:5px;flex-wrap:wrap;margin-top:8px; }
    .tag-found   { font-size:10px;background:rgba(26,111,212,.1);color:var(--y1);border:0.5px solid rgba(26,111,212,.3);padding:2px 8px;border-radius:20px; }
    .tag-missing { font-size:10px;background:rgba(200,50,50,.08);color:#a03030;border:0.5px solid rgba(200,50,50,.2);padding:2px 8px;border-radius:20px; }

    .explication-box { font-size:11px;color:var(--t2);background:var(--bg3);border-radius:6px;padding:8px 10px;margin-top:8px;font-family:monospace;line-height:1.5; }

    /* ── Tableau comparatif ── */
    .tableau-card { background:var(--bg2);border:0.5px solid var(--brd);border-radius:12px;padding:20px;margin-bottom:24px;overflow-x:auto; }
    table { width:100%;border-collapse:collapse;font-size:12px; }
    th { text-align:left;padding:10px 14px;font-size:10px;font-weight:700;color:var(--t2);text-transform:uppercase;letter-spacing:.05em;border-bottom:0.5px solid var(--brd); }
    td { padding:12px 14px;border-bottom:0.5px solid var(--brd);color:var(--t1);vertical-align:top; }
    tr:last-child td { border-bottom:none; }
    tr:hover td { background:var(--bg3);color:var(--text); }
    .verdict-retenir  { color:var(--y1);font-weight:700; }
    .verdict-interess { color:#2D87F0;font-weight:600; }
    .verdict-ecarter  { color:#a03030; }

    /* ── Analyse comparative ── */
    .analyse-card { background:var(--bg2);border:0.5px solid var(--brd);border-radius:12px;padding:22px;margin-bottom:24px; }
    .analyse-text { font-size:13px;color:var(--text);line-height:1.8;white-space:pre-line; }

    /* ── Méthodologie ── */
    .methodo-grid { display:grid;grid-template-columns:repeat(4,1fr);gap:10px;margin-bottom:24px; }
    .methodo-card { background:var(--bg2);border:0.5px solid var(--brd);border-radius:10px;padding:14px;text-align:center; }
    .methodo-pct { font-size:24px;font-weight:800;color:var(--y1);font-family:'Nunito',sans-serif; }
    .methodo-label { font-size:11px;color:var(--t1);margin-top:3px; }
    .methodo-desc { font-size:10px;color:var(--t2);margin-top:4px;line-height:1.4; }

    .select-all-btn { font-size:12px;color:var(--y1);cursor:pointer;font-weight:600;margin-bottom:8px;display:inline-block; }
    .select-all-btn:hover { text-decoration:underline; }

    .alert { padding:12px 16px;border-radius:8px;font-size:13px;margin-bottom:20px;display:flex;align-items:center;gap:8px; }
    .alert-error { background:rgba(200,50,50,.08);border:0.5px solid #e07070;color:#c03030; }
  </style>
</head>
<body>
<nav class="topnav">
  <a href="dashboard_recruteur.php" class="brand">CVmatch ia</a>
  <div class="links">
    <a href="dashboard_recruteur.php">← Dashboard</a>
    <a href="logout.php">Déconnexion</a>
  </div>
</nav>

<main>
  <div class="page-title">Comparaison intelligente de CV</div>
  <div class="page-sub">Scoring multicritères + analyse DeepSeek — Trouvez le meilleur candidat avec justification détaillée</div>

  <!-- MÉTHODOLOGIE -->
  <div class="methodo-grid">
    <div class="methodo-card">
      <div class="methodo-pct">40%</div>
      <div class="methodo-label">Score Sémantique</div>
      <div class="methodo-desc">Similarité vectorielle (sentence-transformers all-MiniLM-L6-v2)</div>
    </div>
    <div class="methodo-card">
      <div class="methodo-pct">30%</div>
      <div class="methodo-label">Score Compétences</div>
      <div class="methodo-desc">Correspondance exacte + fuzzy des compétences requises</div>
    </div>
    <div class="methodo-card">
      <div class="methodo-pct">20%</div>
      <div class="methodo-label">Score Expérience</div>
      <div class="methodo-desc">Parsing intelligent des années d'expérience vs demande</div>
    </div>
    <div class="methodo-card">
      <div class="methodo-pct">10%</div>
      <div class="methodo-label">Score Localisation</div>
      <div class="methodo-desc">Correspondance ville / région / pays</div>
    </div>
  </div>

  <!-- FORMULAIRE -->
  <div class="form-card">
    <?php if ($error): ?>
    <div class="alert alert-error">⚠️ <?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <form method="POST">
      <div class="form-title">Poste recherché</div>
      <div class="form-group" style="margin-bottom:18px">
        <input type="text" name="query" value="<?= htmlspecialchars($query) ?>"
               placeholder="Ex : Développeur PHP senior, MySQL, disponible Abidjan, 3 ans d'expérience minimum"
               style="font-size:14px;padding:12px 16px">
      </div>

      <div class="form-title">Sélectionnez les candidats à comparer</div>
      <span class="select-all-btn" onclick="toggleAll()">Tout sélectionner / désélectionner</span>
      <div class="candidats-grid" id="candidats-grid">
        <?php foreach ($tous_cvs as $cv): ?>
        <label class="cand-check">
          <input type="checkbox" name="candidats_ids[]" value="<?= $cv['id'] ?>"
                 <?= (isset($_POST['candidats_ids']) && in_array($cv['id'], $_POST['candidats_ids'])) ? 'checked' : '' ?>>
          <div>
            <div class="cand-check-name"><?= htmlspecialchars($cv['prenom'].' '.$cv['nom']) ?></div>
            <div class="cand-check-info"><?= htmlspecialchars($cv['ville']?:'—') ?> · <?= htmlspecialchars($cv['experience']?:'—') ?></div>
          </div>
        </label>
        <?php endforeach; ?>
        <?php if (!$tous_cvs): ?>
        <div style="color:var(--t2);font-size:13px;padding:16px">Aucun candidat dans la base de données.</div>
        <?php endif; ?>
      </div>

      <div style="display:flex;align-items:center;gap:16px;margin-top:18px">
        <div class="form-group" style="margin-bottom:0;flex-shrink:0">
          <label style="font-size:12px;color:var(--t1)">Afficher le top</label>
          <select name="top_n" style="padding:8px 14px;width:80px">
            <option value="3" <?= ($_POST['top_n']??3)==3?'selected':'' ?>>3</option>
            <option value="5" <?= ($_POST['top_n']??3)==5?'selected':'' ?>>5</option>
            <option value="10" <?= ($_POST['top_n']??3)==10?'selected':'' ?>>10</option>
          </select>
        </div>
        <button type="submit" class="btn-compare" style="margin-top:16px">
          Comparer avec l'IA →
        </button>
      </div>
    </form>
  </div>

  <?php if ($resultat): ?>

  <!-- GAGNANT -->
  <?php if (!empty($resultat['meilleur'])): $m = $resultat['meilleur']; $ms = $m['scoring']; ?>
  <div class="winner-card">
    <div class="winner-badge">🏆</div>
    <div style="flex:1">
      <div style="font-size:11px;font-weight:700;color:var(--y1);text-transform:uppercase;letter-spacing:.06em;margin-bottom:4px">Meilleur candidat</div>
      <div class="winner-name"><?= htmlspecialchars($m['nom']) ?></div>
      <div class="winner-meta"><?= htmlspecialchars($m['ville']?:'—') ?> · <?= htmlspecialchars($m['experience']?:'—') ?></div>
      <?php if (!empty($resultat['justification'])): ?>
      <div class="winner-justif">"<?= htmlspecialchars($resultat['justification']) ?>"</div>
      <?php endif; ?>
    </div>
    <div style="text-align:center;flex-shrink:0">
      <div class="winner-score"><?= $ms['score_global'] ?>%</div>
      <div style="font-size:12px;color:var(--y1);font-weight:600"><?= htmlspecialchars($ms['niveau_match']) ?></div>
    </div>
  </div>
  <?php endif; ?>

  <!-- SCORES DÉTAILLÉS PAR CANDIDAT -->
  <div class="score-section">
    <div class="score-section-title">Scores détaillés — <?= count($resultat['classement']) ?> candidat(s)</div>

    <?php foreach ($resultat['classement'] as $i => $r):
      $s = $r['scoring'];
      $initiales = strtoupper(substr($r['nom'], 0, 2));
    ?>
    <div class="candidat-scores">
      <div class="cand-header">
        <div class="cand-header-left">
          <div class="mini-av" style="<?= $i===0?'background:var(--y1)':'background:var(--bg4);color:var(--t1)' ?>"><?= $i===0?'🥇':($i===1?'🥈':($i===2?'🥉':$initiales)) ?></div>
          <div>
            <div class="cand-n">#<?= $i+1 ?> — <?= htmlspecialchars($r['nom']) ?></div>
            <div class="cand-m"><?= htmlspecialchars($r['ville']?:'—') ?> · <?= htmlspecialchars($r['experience']?:'—') ?></div>
          </div>
        </div>
        <span class="niveau-badge niveau-<?= htmlspecialchars($s['niveau_match']) ?>"><?= htmlspecialchars($s['niveau_match']) ?></span>
      </div>

      <div class="score-bars">
        <div class="score-bar-row bar-semantique">
          <div class="bar-label"><strong>Sémantique</strong> (40%)</div>
          <div class="bar-track"><div class="bar-fill" style="width:<?= $s['score_semantique'] ?>%"></div></div>
          <div class="bar-score" style="color:var(--y1)"><?= $s['score_semantique'] ?>%</div>
        </div>
        <div class="score-bar-row bar-competences">
          <div class="bar-label"><strong>Compétences</strong> (30%)</div>
          <div class="bar-track"><div class="bar-fill" style="width:<?= $s['score_competences'] ?>%"></div></div>
          <div class="bar-score" style="color:#2D87F0"><?= $s['score_competences'] ?>%</div>
        </div>
        <div class="score-bar-row bar-experience">
          <div class="bar-label"><strong>Expérience</strong> (20%)</div>
          <div class="bar-track"><div class="bar-fill" style="width:<?= $s['score_experience'] ?>%"></div></div>
          <div class="bar-score" style="color:#5BAD6F"><?= $s['score_experience'] ?>%</div>
        </div>
        <div class="score-bar-row bar-localisation">
          <div class="bar-label"><strong>Localisation</strong> (10%)</div>
          <div class="bar-track"><div class="bar-fill" style="width:<?= $s['score_localisation'] ?>%"></div></div>
          <div class="bar-score" style="color:#E07B39"><?= $s['score_localisation'] ?>%</div>
        </div>
      </div>

      <!-- Compétences -->
      <?php if (!empty($s['competences_trouvees']) || !empty($s['competences_manquantes'])): ?>
      <div class="competences-found">
        <?php foreach ($s['competences_trouvees'] as $c): ?>
        <span class="tag-found">✓ <?= htmlspecialchars($c) ?></span>
        <?php endforeach; ?>
        <?php foreach ($s['competences_manquantes'] as $c): ?>
        <span class="tag-missing">✗ <?= htmlspecialchars($c) ?></span>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>

      <!-- Explication du calcul -->
      <div class="explication-box"><?= htmlspecialchars($s['explication']) ?></div>

      <!-- Analyse DeepSeek individuelle -->
      <?php if (!empty($r['analyse_ia'])): ?>
      <div style="font-size:12px;color:var(--text);line-height:1.6;margin-top:10px;padding:10px 12px;background:var(--y4);border-left:3px solid var(--y1);border-radius:0 6px 6px 0">
        <?= nl2br(htmlspecialchars($r['analyse_ia'])) ?>
      </div>
      <?php endif; ?>
    </div>
    <?php endforeach; ?>
  </div>

  <!-- TABLEAU COMPARATIF DEEPSEEK -->
  <?php if (!empty($resultat['tableau_comparatif'])): ?>
  <div class="tableau-card">
    <div style="font-size:15px;font-weight:700;font-family:'Nunito',sans-serif;color:var(--text);margin-bottom:14px">Tableau comparatif — Analyse DeepSeek</div>
    <table>
      <thead>
        <tr>
          <th>Candidat</th>
          <th>Score</th>
          <th>Forces</th>
          <th>Faiblesses</th>
          <th>Recommandation</th>
          <th>Verdict</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($resultat['tableau_comparatif'] as $row): ?>
        <tr>
          <td style="font-weight:600;color:var(--text)"><?= htmlspecialchars($row['nom'] ?? '—') ?></td>
          <td style="font-weight:800;color:var(--y1)"><?= htmlspecialchars((string)($row['score'] ?? '—')) ?>%</td>
          <td>
            <?php foreach (($row['forces'] ?? []) as $f): ?>
            <div style="font-size:11px;color:#5BAD6F">✓ <?= htmlspecialchars($f) ?></div>
            <?php endforeach; ?>
          </td>
          <td>
            <?php foreach (($row['faiblesses'] ?? []) as $f): ?>
            <div style="font-size:11px;color:#a03030">✗ <?= htmlspecialchars($f) ?></div>
            <?php endforeach; ?>
          </td>
          <td style="font-size:11px"><?= htmlspecialchars($row['recommandation'] ?? '—') ?></td>
          <td>
            <?php
              $v = $row['verdict'] ?? '';
              $cls = str_contains($v, 'retenir') ? 'verdict-retenir' : (str_contains($v,'ntéressant') ? 'verdict-interess' : 'verdict-ecarter');
            ?>
            <span class="<?= $cls ?>"><?= htmlspecialchars($v) ?></span>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>

  <!-- ANALYSE COMPARATIVE DEEPSEEK -->
  <?php if (!empty($resultat['analyse_comparative'])): ?>
  <div class="analyse-card">
    <div style="font-size:15px;font-weight:700;font-family:'Nunito',sans-serif;color:var(--text);margin-bottom:14px;display:flex;align-items:center;gap:8px">
      Analyse comparative DeepSeek
      <span style="font-size:10px;background:rgba(26,111,212,.12);color:var(--y1);padding:2px 8px;border-radius:10px;border:0.5px solid var(--y1)">IA</span>
    </div>
    <div class="analyse-text"><?= nl2br(htmlspecialchars($resultat['analyse_comparative'])) ?></div>
  </div>
  <?php endif; ?>

  <?php endif; ?>

</main>

<script>
function toggleAll() {
  const boxes = document.querySelectorAll('[name="candidats_ids[]"]');
  const allChecked = [...boxes].every(b => b.checked);
  boxes.forEach(b => b.checked = !allChecked);
}
</script>
</body>
</html>
