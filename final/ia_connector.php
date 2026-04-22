<?php
// ================================================================
// CVMatch IA — Connecteur IA v4.0 FINAL
// Remplacez l'URL par votre URL Hugging Face Spaces
// ================================================================

define('IA_API_URL', 'https://affia-cvmatch-ia.hf.space');
define('IA_TIMEOUT', 55);

function appelAgent(string $message, array $cvs = [], array $historique = [], array $stats = []): ?array {
    return _call('/agent', json_encode([
        'message'      => $message,
        'cvs'          => _fmt($cvs),
        'historique'   => $historique,
        'nb_candidats' => count($cvs),
        'stats'        => $stats,
    ], JSON_UNESCAPED_UNICODE));
}

function matcherCVs(string $query, array $cvs, float $score_min = 0, bool $avec_analyse = true): ?array {
    return _call('/match', json_encode([
        'query'        => $query,
        'cvs'          => _fmt($cvs),
        'score_min'    => $score_min,
        'avec_analyse' => $avec_analyse,
    ], JSON_UNESCAPED_UNICODE), 55);
}

function comparerCVs(string $query, array $cvs, int $top_n = 3): ?array {
    return _call('/compare', json_encode([
        'query' => $query,
        'cvs'   => _fmt($cvs),
        'top_n' => $top_n,
    ], JSON_UNESCAPED_UNICODE), 60);
}

function extraireTexteCv(string $path, string $nom): ?string {
    $data = file_get_contents($path);
    if (!$data) return null;
    $r = _call('/extract', json_encode(['fichier_base64' => base64_encode($data), 'nom_fichier' => $nom]));
    return $r['texte'] ?? null;
}

function verifierServiceIA(): array {
    $ch = curl_init(IA_API_URL.'/health');
    curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>5]);
    $r=curl_exec($ch);$c=curl_getinfo($ch,CURLINFO_HTTP_CODE);curl_close($ch);
    if($c!==200) return['online'=>false,'deepseek'=>false];
    $d=json_decode($r,true);
    return['online'=>true,'deepseek'=>$d['deepseek']??false,'version'=>$d['version']??'?'];
}

function _fmt(array $cvs): array {
    return array_map(fn($cv)=>[
        'id'          => (string)($cv['id']??''),
        'nom'         => trim(($cv['prenom']??'').' '.($cv['nom']??'')),
        'texte'       => trim(($cv['competences']??'').' '.($cv['experience']??'').' '.($cv['ville']??'')),
        'ville'       => $cv['ville']??'',
        'experience'  => $cv['experience']??'',
        'competences' => $cv['competences']??'',
        'email'       => $cv['email']??'',
    ], $cvs);
}

function _call(string $route, string $payload, int $timeout=null): ?array {
    $ch=curl_init(IA_API_URL.$route);
    curl_setopt_array($ch,[
        CURLOPT_RETURNTRANSFER=>true,CURLOPT_POST=>true,
        CURLOPT_POSTFIELDS=>$payload,
        CURLOPT_HTTPHEADER=>['Content-Type: application/json'],
        CURLOPT_TIMEOUT=>$timeout??IA_TIMEOUT,
        CURLOPT_SSL_VERIFYPEER=>false,
    ]);
    $r=curl_exec($ch);$c=curl_getinfo($ch,CURLINFO_HTTP_CODE);$e=curl_error($ch);curl_close($ch);
    if($e||$c!==200||!$r){error_log("CVMatch API [$route] HTTP $c : $e");return null;}
    return json_decode($r,true);
}
