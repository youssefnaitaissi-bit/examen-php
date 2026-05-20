<?php
/**
 * ╔══════════════════════════════════════════════════════════════╗
 * ║  EventHub Pro — events/register.php                         ║
 * ║  Point d'inscription traditionnel & détection seuil 80%     ║
 * ║  ENSA Marrakech — Examen PHP Avancé                         ║
 * ╚══════════════════════════════════════════════════════════════╝
 */

declare(strict_types=1);

// Configuration et dépendances
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/mailer.php';
require_once __DIR__ . '/../mail/SendConfirmation.php';
require_once __DIR__ . '/../mail/AlertMailer.php';

// Entêtes CORS et JSON
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');
header('Content-Type: application/json');

// Gérer les requêtes OPTIONS (preflight CORS)
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

// Bloquer si ce n'est pas du POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode([
        'success' => false,
        'message' => 'Méthode non autorisée. Utilisez POST.'
    ]);
    exit;
}

try {
    // 1. Connexion à la base de données
    // On utilise les constantes de config/db.php pour initialiser une instance PDO sécurisée
    $dsn = "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET;
    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];
    $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);

    // 2. Récupérer les paramètres d'inscription (JSON ou URL encoded POST)
    $eventId = 0;
    $name = '';
    $email = '';

    // Lecture du body JSON
    $inputRaw = file_get_contents('php://input');
    $inputJson = json_decode($inputRaw, true);

    if (is_array($inputJson)) {
        $eventId = isset($inputJson['eventId']) ? (int)$inputJson['eventId'] : (isset($inputJson['event_id']) ? (int)$inputJson['event_id'] : 0);
        $name = isset($inputJson['name']) ? trim($inputJson['name']) : '';
        $email = isset($inputJson['email']) ? trim($inputJson['email']) : '';
    } else {
        // Fallback sur $_POST traditionnel
        $eventId = isset($_POST['eventId']) ? (int)$_POST['eventId'] : (isset($_POST['event_id']) ? (int)$_POST['event_id'] : 0);
        $name = isset($_POST['name']) ? trim($_POST['name']) : '';
        $email = isset($_POST['email']) ? trim($_POST['email']) : '';
    }

    // 3. Validation des champs obligatoires
    $errors = [];
    if ($eventId <= 0) {
        $errors[] = "L'ID de l'événement est requis et doit être valide.";
    }
    if ($name === '') {
        $errors[] = "Le nom du participant est obligatoire.";
    }
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = "Un email valide est obligatoire.";
    }

    if (!empty($errors)) {
        http_response_code(422);
        echo json_encode([
            'success' => false,
            'message' => implode(' ', $errors)
        ]);
        exit;
    }

    // 4. Récupérer l'événement et son compteur actuel d'inscrits avec verrouillage / préparation sécurisée
    $stmt = $pdo->prepare(
        'SELECT e.*, COUNT(r.id) AS registered
         FROM events e
         LEFT JOIN registrations r ON r.event_id = e.id
         WHERE e.id = :id
         GROUP BY e.id'
    );
    $stmt->execute([':id' => $eventId]);
    $event = $stmt->fetch();

    if (!$event) {
        http_response_code(404);
        echo json_encode([
            'success' => false,
            'message' => 'Événement introuvable.'
        ]);
        exit;
    }

    $capacity = (int)$event['capacity'];
    $registered = (int)$event['registered'];

    // 5. Vérifier la capacité maximale
    if ($registered >= $capacity) {
        http_response_code(409);
        echo json_encode([
            'success' => false,
            'message' => 'Cet événement est complet.'
        ]);
        exit;
    }

    // 6. Vérifier les doublons d'inscriptions (même email pour le même événement)
    $dupStmt = $pdo->prepare('SELECT id FROM registrations WHERE event_id = :eid AND email = :email');
    $dupStmt->execute([':eid' => $eventId, ':email' => $email]);
    if ($dupStmt->fetch()) {
        http_response_code(409);
        echo json_encode([
            'success' => false,
            'message' => 'Vous êtes déjà inscrit à cet événement.'
        ]);
        exit;
    }

    // 7. Générer un token unique de désinscription / référence
    $token = strtoupper(bin2hex(random_bytes(8)));

    // 8. Insérer l'inscription en base de données
    $insStmt = $pdo->prepare(
        'INSERT INTO registrations (event_id, name, email, ticket_ref, token, created_at)
         VALUES (:eid, :name, :email, :ref, :token, NOW())'
    );
    $insStmt->execute([
        ':eid'   => $eventId,
        ':name'  => $name,
        ':email' => $email,
        ':ref'   => $token,
        ':token' => $token,
    ]);

    // 9. Mettre à jour le compteur d'inscrits local
    $newRegistered = $registered + 1;
    $pct = round(($newRegistered / $capacity) * 100);

    // Mettre à jour l'objet d'événement courant pour l'envoi d'emails
    $event['registered'] = $newRegistered;

    // 10. Envoyer l'email de confirmation à l'inscrit
    // La méthode SendConfirmation::send() gère la génération du PDF ticket,
    // l'attachement, l'envoi et logue les exceptions PHPMailer dans `mail_logs`
    SendConfirmation::send($pdo, $event, $name, $email, $token);

    // 11. Détection du seuil 80% (Partie 2.2)
    // Quand le taux de remplissage atteint ou dépasse 80%, on envoie une alerte avec le rapport détaillé.
    if ($pct >= 80) {
        // La méthode AlertMailer::sendCapacityAlert() intègre le mécanisme anti-doublon optimiste
        AlertMailer::sendCapacityAlert($pdo, $event);
    }

    // 12. Réponse JSON standard de succès
    echo json_encode([
        'success'    => true,
        'message'    => 'Inscription réussie ! Votre confirmation et ticket ont été envoyés par email.',
        'ticketRef'  => $token,
        'registered' => $newRegistered,
        'capacity'   => $capacity,
        'pct'        => $pct,
    ]);

} catch (PDOException $e) {
    error_log('[EventHub] Inscription SQL error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Erreur serveur lors du traitement de l\'inscription.'
    ]);
} catch (Exception $e) {
    error_log('[EventHub] Inscription error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Erreur générale interne du serveur.'
    ]);
}
