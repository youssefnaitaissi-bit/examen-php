<?php
// ============================================================
//  EventHub Pro — API : liste des événements
//  POST /api/events.php
//  Body JSON : { kw, cat, pl, tab }
// ============================================================

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); exit; }

require_once __DIR__ . '/../db/database.php';

$raw  = file_get_contents('php://input');
$data = json_decode($raw, true) ?? [];

// Paramètres de filtrage
$kw  = trim($data['kw']  ?? '');
$cat = trim($data['cat'] ?? '');
$pl  = trim($data['pl']  ?? '');   // '1' = avec places dispo
$tab = trim($data['tab'] ?? 'all'); // all | upcoming | full

// ── Construction de la requête dynamique ─────────────────────
// On utilise UNIQUEMENT des placeholders PDO — aucune concaténation
// de valeurs utilisateur dans le SQL.
$conditions = [];
$params     = [];

if ($kw !== '') {
    $conditions[] = 'e.title LIKE :kw';
    $params[':kw'] = '%' . $kw . '%';
}
if ($cat !== '' && in_array($cat, ['tech','design','business','science'], true)) {
    $conditions[] = 'e.category = :cat';
    $params[':cat'] = $cat;
}
// Filtre onglet
if ($tab === 'upcoming') {
    $conditions[] = 'registered < e.capacity';
}
if ($tab === 'full') {
    $conditions[] = 'registered >= e.capacity';
}
// Filtre "avec places dispo"
if ($pl === '1') {
    $conditions[] = 'registered < e.capacity';
}

$where = $conditions ? 'HAVING ' . implode(' AND ', $conditions) : '';

$sql = "
    SELECT
        e.id,
        e.title,
        e.category,
        e.date,
        e.location,
        e.capacity,
        e.color,
        e.description,
        COUNT(r.id) AS registered
    FROM events e
    LEFT JOIN registrations r ON r.event_id = e.id
    GROUP BY e.id
    {$where}
    ORDER BY e.date ASC
";

try {
    $pdo  = getDB();
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $events = $stmt->fetchAll();

    // Formater pour le front
    $result = array_map(function(array $e): array {
        return [
            'id'         => (int)$e['id'],
            'title'      => $e['title'],
            'cat'        => $e['category'],
            'date'       => $e['date'],
            'loc'        => $e['location'],
            'cap'        => (int)$e['capacity'],
            'reg'        => (int)$e['registered'],
            'color'      => $e['color'],
            'desc'       => $e['description'],
        ];
    }, $events);

    echo json_encode(['success' => true, 'events' => $result]);

} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Erreur lors du chargement des événements.']);
}
