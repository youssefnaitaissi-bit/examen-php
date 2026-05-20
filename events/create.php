<?php
// ============================================================
//  EventHub Pro — Créer un événement
//  POST /events/create.php
//  Body JSON : { title, description, date, location, capacity, category, org_email }
// ============================================================

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); exit; }
if ($_SERVER['REQUEST_METHOD'] !== 'POST')    { http_response_code(405); echo json_encode(['success'=>false,'message'=>'Méthode non autorisée']); exit; }

require_once __DIR__ . '/../db/database.php';

// ── Lecture du body JSON ──────────────────────────────────────
$raw  = file_get_contents('php://input');
$data = json_decode($raw, true);

if (!$data) {
    http_response_code(400);
    echo json_encode(['success'=>false,'message'=>'Corps JSON invalide.']);
    exit;
}

// ── Validation & sanitisation ─────────────────────────────────
$title    = trim($data['title']    ?? '');
$desc     = trim($data['description'] ?? '');
$date     = trim($data['date']     ?? '');
$location = trim($data['location'] ?? '');
$capacity = (int)($data['capacity'] ?? 0);
$category = trim($data['category'] ?? '');
$orgEmail = trim($data['org_email'] ?? '');

$errors = [];
if ($title    === '')                       $errors[] = 'Le titre est obligatoire.';
if ($date     === '')                       $errors[] = 'La date est obligatoire.';
if ($location === '')                       $errors[] = 'Le lieu est obligatoire.';
if ($capacity  < 1)                        $errors[] = 'La capacité doit être supérieure à 0.';
if (!in_array($category, ['tech','design','business','science'], true))
                                            $errors[] = 'Catégorie invalide.';
if (!filter_var($orgEmail, FILTER_VALIDATE_EMAIL)) $errors[] = 'Email organisateur invalide.';
if ($date !== '' && strtotime($date) === false) $errors[] = 'Format de date invalide.';

if ($errors) {
    http_response_code(422);
    echo json_encode(['success'=>false,'message'=>implode(' ', $errors)]);
    exit;
}

// Couleurs par catégorie
$colors = ['tech'=>'#2563eb','design'=>'#7c3aed','business'=>'#ea580c','science'=>'#dc2626'];
$color  = $colors[$category];

// ── Insertion via requête préparée (AUCUNE injection SQL possible) ──
try {
    $pdo  = getDB();
    $stmt = $pdo->prepare(
        'INSERT INTO events (title, description, date, location, capacity, category, color, org_email)
         VALUES (:title, :desc, :date, :location, :capacity, :category, :color, :org_email)'
    );
    $stmt->execute([
        ':title'     => $title,
        ':desc'      => $desc,
        ':date'      => date('Y-m-d H:i:s', strtotime($date)),
        ':location'  => $location,
        ':capacity'  => $capacity,
        ':category'  => $category,
        ':color'     => $color,
        ':org_email' => $orgEmail,
    ]);
    $newId = $pdo->lastInsertId();

    echo json_encode([
        'success' => true,
        'message' => 'Événement créé avec succès !',
        'id'      => (int)$newId,
    ]);
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['success'=>false,'message'=>'Erreur lors de la création de l\'événement.']);
}
