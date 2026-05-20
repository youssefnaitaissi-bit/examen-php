<?php
// ============================================================
//  EventHub Pro — Authentification organisateur
//  POST /auth/login.php
//  Body JSON : { email, password }
// ============================================================

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); exit; }
if ($_SERVER['REQUEST_METHOD'] !== 'POST')    { http_response_code(405); echo json_encode(['success'=>false,'message'=>'Méthode non autorisée']); exit; }

// Démarrer la session de façon sécurisée
session_set_cookie_params([
    'lifetime' => 0,
    'path'     => '/',
    'secure'   => isset($_SERVER['HTTPS']),
    'httponly' => true,
    'samesite' => 'Strict',
]);
session_start();

require_once __DIR__ . '/../db/database.php';

$raw  = file_get_contents('php://input');
$data = json_decode($raw, true) ?? [];

$email    = trim($data['email']    ?? '');
$password = trim($data['password'] ?? '');

if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
    http_response_code(422);
    echo json_encode(['success'=>false,'message'=>'Email ou mot de passe manquant.']);
    exit;
}

try {
    $pdo  = getDB();
    $stmt = $pdo->prepare('SELECT id, name, email, password, role FROM users WHERE email = :email LIMIT 1');
    $stmt->execute([':email' => $email]);
    $user = $stmt->fetch();

    // password_verify compare le mot de passe en clair avec le hash bcrypt
    // Résistant aux timing attacks (comparaison en temps constant)
    if (!$user || !password_verify($password, $user['password'])) {
        http_response_code(401);
        // Message générique : ne pas préciser si c'est l'email ou le MDP qui est faux
        echo json_encode(['success'=>false,'message'=>'Identifiants incorrects.']);
        exit;
    }

    // Régénérer l'ID de session pour prévenir la fixation de session
    session_regenerate_id(true);

    $_SESSION['user_id']   = $user['id'];
    $_SESSION['user_name'] = $user['name'];
    $_SESSION['user_role'] = $user['role'];

    echo json_encode([
        'success' => true,
        'message' => 'Connecté avec succès.',
        'user'    => [
            'name'  => $user['name'],
            'email' => $user['email'],
            'role'  => $user['role'],
        ],
    ]);

} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['success'=>false,'message'=>'Erreur serveur.']);
}
