<?php
// ============================================================
//  EventHub Pro — Singleton PDO
//  core/Database.php
//
//  Patron Singleton : une seule connexion PDO partagée dans
//  toute l'application — économie de ressources + cohérence.
// ============================================================

class Database
{
    // Instance unique (Singleton)
    private static ?PDO $instance = null;

    // Empêcher l'instanciation directe et le clonage
    private function __construct() {}
    private function __clone() {}

    /**
     * Retourne l'unique instance PDO.
     * La crée à la première demande (lazy instantiation).
     */
    public static function getInstance(): PDO
    {
        if (self::$instance === null) {
            $host    = defined('DB_HOST')    ? DB_HOST    : 'localhost';
            $dbname  = defined('DB_NAME')    ? DB_NAME    : 'eventhub';
            $user    = defined('DB_USER')    ? DB_USER    : 'root';
            $pass    = defined('DB_PASS')    ? DB_PASS    : '';
            $charset = defined('DB_CHARSET') ? DB_CHARSET : 'utf8mb4';

            $dsn     = "mysql:host={$host};dbname={$dbname};charset={$charset}";
            $options = [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ];

            try {
                self::$instance = new PDO($dsn, $user, $pass, $options);
            } catch (PDOException $e) {
                http_response_code(500);
                header('Content-Type: application/json');
                echo json_encode(['success' => false, 'message' => 'Erreur de connexion à la base de données.']);
                exit;
            }
        }

        return self::$instance;
    }
}
