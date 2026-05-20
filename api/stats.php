<?php
// ============================================================
//  EventHub Pro — API : statistiques dashboard
//  GET  /api/stats.php
// ============================================================

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');

require_once __DIR__ . '/../db/database.php';

try {
    $pdo = getDB();

    // ── Total inscrits (tous événements) ─────────────────────
    $total = (int)$pdo->query('SELECT COUNT(*) FROM registrations')->fetchColumn();

    // ── Nouvelles inscriptions des dernières 24h ──────────────
    $new24 = (int)$pdo->query(
        "SELECT COUNT(*) FROM registrations WHERE created_at >= NOW() - INTERVAL 24 HOUR"
    )->fetchColumn();

    // ── Taux moyen de remplissage ─────────────────────────────
    $tauxRow = $pdo->query(
        'SELECT AVG(registered / capacity * 100) AS taux
         FROM (
             SELECT e.capacity, COUNT(r.id) AS registered
             FROM events e
             LEFT JOIN registrations r ON r.event_id = e.id
             GROUP BY e.id
         ) AS sub'
    )->fetch();
    $taux = round((float)($tauxRow['taux'] ?? 0));

    // ── Événements ayant atteint ≥ 80% (alertes) ─────────────
    $alerts = (int)$pdo->query(
        'SELECT COUNT(*) FROM (
             SELECT e.id, COUNT(r.id) AS registered, e.capacity
             FROM events e
             LEFT JOIN registrations r ON r.event_id = e.id
             GROUP BY e.id
             HAVING registered / capacity >= 0.8
         ) AS sub'
    )->fetchColumn();

    // ── Top 3 événements (par taux de remplissage) ───────────
    $top3Stmt = $pdo->query(
        'SELECT e.id, e.title, e.category, e.color, e.capacity, COUNT(r.id) AS registered
         FROM events e
         LEFT JOIN registrations r ON r.event_id = e.id
         GROUP BY e.id
         ORDER BY registered / capacity DESC
         LIMIT 3'
    );
    $top3 = $top3Stmt->fetchAll();

    $top3 = array_map(fn($e) => [
        'id'         => (int)$e['id'],
        'title'      => $e['title'],
        'category'   => $e['category'],
        'color'      => $e['color'],
        'cap'        => (int)$e['capacity'],
        'reg'        => (int)$e['registered'],
        'pct'        => $e['capacity'] > 0 ? round($e['registered'] / $e['capacity'] * 100) : 0,
    ], $top3);

    // ── Événements tout juste passés à 100% (pour toast front) ─
    // On retourne ceux dont le dernier inscrit date de < 5 min
    $justFullStmt = $pdo->query(
        "SELECT e.id, e.title, COUNT(r.id) AS reg, e.capacity
         FROM events e
         LEFT JOIN registrations r ON r.event_id = e.id
         GROUP BY e.id
         HAVING reg >= capacity
            AND MAX(r.created_at) >= NOW() - INTERVAL 5 MINUTE"
    );
    $justFull = $justFullStmt->fetchAll();

    echo json_encode([
        'success'   => true,
        'total'     => $total,
        'new24'     => $new24,
        'taux'      => $taux,
        'alerts'    => $alerts,
        'top3'      => $top3,
        'justFull'  => array_column($justFull, 'title'),
        'updatedAt' => date('H:i:s'),
    ]);

} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Erreur lors du chargement des statistiques.']);
}
