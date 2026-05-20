<?php
// ============================================================
//  EventHub Pro — Contrôleur : Authentification
//  app/Controllers/AuthController.php
// ============================================================

class AuthController extends Controller
{
    private UserModel $userModel;

    public function __construct()
    {
        parent::__construct();
        $this->userModel = new UserModel($this->db);
    }

    // ── POST /auth/login ─────────────────────────────────────
    public function login(array $params = []): void
    {
        header('Access-Control-Allow-Origin: *');
        header('Access-Control-Allow-Methods: POST, OPTIONS');
        header('Access-Control-Allow-Headers: Content-Type');

        $this->requireMethod('POST');

        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'secure'   => isset($_SERVER['HTTPS']),
            'httponly' => true,
            'samesite' => 'Strict',
        ]);
        session_start();

        $data     = $this->readJson();
        $email    = trim($data['email']    ?? '');
        $password = trim($data['password'] ?? '');

        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
            $this->jsonError('Email ou mot de passe manquant.', 422);
        }

        try {
            $user = $this->userModel->findByEmail($email);

            // Comparaison en temps constant (résistant aux timing attacks)
            if (!$user || !password_verify($password, $user['password'])) {
                $this->jsonError('Identifiants incorrects.', 401);
            }

            // Prévention session fixation
            session_regenerate_id(true);

            $_SESSION['user_id']   = $user['id'];
            $_SESSION['user_name'] = $user['name'];
            $_SESSION['user_role'] = $user['role'];

            $this->jsonSuccess([
                'user' => [
                    'name'  => $user['name'],
                    'email' => $user['email'],
                    'role'  => $user['role'],
                ],
            ], 'Connecté avec succès.');

        } catch (PDOException $e) {
            error_log('AuthController::login error: ' . $e->getMessage());
            $this->jsonError('Erreur serveur.', 500);
        }
    }

    // ── POST /auth/logout ────────────────────────────────────
    public function logout(array $params = []): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        session_destroy();
        $this->jsonSuccess([], 'Déconnecté.');
    }
}
