<?php
// ============================================================
//  EventHub Pro — Contrôleur de base (abstrait)
//  core/Controller.php
//
//  Toutes les classes Controller héritent de celle-ci.
//  Elle centralise :
//    - l'accès à la BDD (via Database singleton)
//    - les helpers JSON (pour les endpoints AJAX)
//    - le rendu des vues
// ============================================================

abstract class Controller
{
    /** PDO partagé via le Singleton */
    protected PDO $db;

    public function __construct()
    {
        // Chaque contrôleur obtient la même connexion PDO
        $this->db = Database::getInstance();
    }

    // ── Helpers JSON ─────────────────────────────────────────

    /**
     * Envoie une réponse JSON et termine l'exécution.
     */
    protected function json(array $data, int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data);
        exit;
    }

    protected function jsonSuccess(array $data = [], string $message = 'OK'): void
    {
        $this->json(array_merge(['success' => true, 'message' => $message], $data));
    }

    protected function jsonError(string $message, int $status = 400): void
    {
        $this->json(['success' => false, 'message' => $message], $status);
    }

    // ── Rendu des vues ───────────────────────────────────────

    /**
     * Inclut un fichier de vue en injectant des variables.
     *
     * @param string $view  Chemin relatif à app/Views/ (ex: 'events/index')
     * @param array  $data  Variables à extraire dans la vue
     */
    protected function render(string $view, array $data = []): void
    {
        extract($data, EXTR_SKIP);   // Rend $data disponible comme variables locales
        $viewFile = __DIR__ . '/../app/Views/' . $view . '.php';
        if (!file_exists($viewFile)) {
            throw new RuntimeException("Vue introuvable : {$view}");
        }
        require $viewFile;
    }

    // ── Sécurité ─────────────────────────────────────────────

    /** Vérifie que la session est active et l'utilisateur connecté */
    protected function requireAuth(): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        if (empty($_SESSION['user_id'])) {
            $this->jsonError('Non authentifié.', 401);
        }
    }

    /** Vérifie que la méthode HTTP correspond */
    protected function requireMethod(string $method): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== strtoupper($method)) {
            $this->jsonError('Méthode non autorisée.', 405);
        }
    }

    /** Lit et décode le corps JSON de la requête */
    protected function readJson(): array
    {
        $raw  = file_get_contents('php://input');
        $data = json_decode($raw, true);
        if (!is_array($data)) {
            $this->jsonError('Corps JSON invalide.', 400);
        }
        return $data;
    }
}
