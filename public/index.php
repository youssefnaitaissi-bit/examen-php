<?php
// ============================================================
//  EventHub Pro — Point d'entrée unique (Front Controller)
//  public/index.php
//
//  TOUTES les requêtes HTTP passent par ce fichier (via .htaccess).
//  Responsabilités :
//    1. Charger la configuration et les classes
//    2. Instancier le Router
//    3. Déclarer les routes → Controller@méthode
//    4. Dispatcher la requête courante
//
//  En MVC, ce fichier ne contient AUCUNE logique métier,
//  AUCUNE requête SQL, AUCUN HTML — seulement le câblage.
// ============================================================

declare(strict_types=1);

// ── Configuration ─────────────────────────────────────────────
define('DB_HOST',    'localhost');
define('DB_NAME',    'eventhub');
define('DB_USER',    'root');
define('DB_PASS',    '');
define('DB_CHARSET', 'utf8mb4');

define('BASE_PATH', dirname(__DIR__));

// ── Autoloading ───────────────────────────────────────────────
// Composer (PHPMailer, TCPDF)
require BASE_PATH . '/vendor/autoload.php';

// Core MVC
require BASE_PATH . '/core/Database.php';
require BASE_PATH . '/core/Controller.php';
require BASE_PATH . '/core/Router.php';

// Models
require BASE_PATH . '/app/Models/EventModel.php';
require BASE_PATH . '/app/Models/RegistrationModel.php';
require BASE_PATH . '/app/Models/UserModel.php';

// Controllers
require BASE_PATH . '/app/Controllers/EventController.php';
require BASE_PATH . '/app/Controllers/RegistrationController.php';
require BASE_PATH . '/app/Controllers/MailController.php';
require BASE_PATH . '/app/Controllers/PdfController.php';
require BASE_PATH . '/app/Controllers/AuthController.php';

// ── CORS (pour les requêtes AJAX) ─────────────────────────────
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type');

// ── Routeur ───────────────────────────────────────────────────
$router = new Router();

// API — Événements
$router->any('/api/events',          'EventController@list');
$router->post('/api/events/create',  'EventController@create');
$router->get('/api/stats',           'EventController@stats');

// Inscriptions (anciens chemins conservés pour compatibilité JS)
$router->post('/events/register',    'RegistrationController@register');
$router->post('/events/create.php',  'EventController@create');   // rétrocompat
$router->any('/api/events.php',      'EventController@list');     // rétrocompat
$router->get('/api/stats.php',       'EventController@stats');    // rétrocompat

// Authentification
$router->post('/auth/login',         'AuthController@login');
$router->post('/auth/login.php',     'AuthController@login');     // rétrocompat
$router->post('/auth/logout',        'AuthController@logout');

// Désinscription (lien unique par email)
$router->get('/unsubscribe/:token',  'RegistrationController@unsubscribe');

// Page principale (SPA — sert le HTML de index.html)
$router->get('/', function() {
    readfile(BASE_PATH . '/index.html');
    exit;
});

// ── Dispatch ──────────────────────────────────────────────────
try {
    $router->dispatch();
} catch (Throwable $e) {
    http_response_code(500);
    header('Content-Type: application/json');
    error_log('Router error: ' . $e->getMessage());
    echo json_encode([
        'success' => false,
        'message' => 'Erreur interne du serveur.',
        // En développement seulement :
        // 'debug' => $e->getMessage(),
    ]);
}
