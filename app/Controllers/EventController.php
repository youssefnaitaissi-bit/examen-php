<?php
// ============================================================
//  EventHub Pro — Contrôleur : Événements
//  app/Controllers/EventController.php
//
//  RÈGLE MVC : Ce fichier contient UNIQUEMENT la logique métier.
//  - Validation des entrées
//  - Appel aux Models pour les données
//  - Décision de ce qu'on renvoie (vue HTML ou JSON)
//  Aucune requête SQL directe ici — tout passe par EventModel.
// ============================================================

class EventController extends Controller
{
    private EventModel $eventModel;

    public function __construct()
    {
        parent::__construct();  // Initialise $this->db via le Singleton
        $this->eventModel = new EventModel($this->db);
    }

    // ── GET / — Page principale (SPA) ─────────────────────────
    public function index(array $params = []): void
    {
        $this->render('layouts/header', ['title' => 'EventHub Pro — Gestion d\'Événements']);
        $this->render('events/index');
        $this->render('dashboard/index');
        $this->render('events/create');
        $this->render('layouts/footer');
    }

    // ── GET /api/events — Liste / Recherche ───────────────────
    /**
     * Endpoint AJAX : retourne la liste filtrée des événements.
     * Appelé depuis assets/js/app.js → loadEvents()
     */
    public function list(array $params = []): void
    {
        header('Access-Control-Allow-Origin: *');

        $raw     = file_get_contents('php://input');
        $filters = json_decode($raw, true) ?? [];

        $events = $this->eventModel->search($filters);

        // Formater pour le front (noms courts pour réduire le payload JSON)
        $result = array_map(fn(array $e) => [
            'id'    => (int)$e['id'],
            'title' => $e['title'],
            'cat'   => $e['category'],
            'date'  => $e['date'],
            'loc'   => $e['location'],
            'cap'   => (int)$e['capacity'],
            'reg'   => (int)$e['registered'],
            'color' => $e['color'],
            'desc'  => $e['description'],
        ], $events);

        $this->jsonSuccess(['events' => $result]);
    }

    // ── POST /events/create — Création d'un événement ─────────
    /**
     * Reçoit un JSON, valide, insère via EventModel.
     *
     * Erreurs initiales du code fourni (corrigées ici) :
     * 1. Aucune validation → maintenant complète avec messages explicites.
     * 2. Concaténation SQL directe → remplacée par EventModel::create() (requêtes préparées).
     * 3. "return true" sans vérifier l'insertion → on retourne l'ID réel.
     */
    public function create(array $params = []): void
    {
        header('Access-Control-Allow-Origin: *');
        header('Access-Control-Allow-Methods: POST, OPTIONS');
        header('Access-Control-Allow-Headers: Content-Type');

        $this->requireMethod('POST');
        $data = $this->readJson();

        // ── Validation & sanitisation ────────────────────────
        $title    = trim($data['title']       ?? '');
        $desc     = trim($data['description'] ?? '');
        $date     = trim($data['date']        ?? '');
        $location = trim($data['location']    ?? '');
        $capacity = (int)($data['capacity']   ?? 0);
        $category = trim($data['category']    ?? '');
        $orgEmail = trim($data['org_email']   ?? '');

        $errors = [];
        if ($title    === '')                                          $errors[] = 'Le titre est obligatoire.';
        if ($date     === '' || strtotime($date) === false)           $errors[] = 'Date invalide.';
        if ($location === '')                                          $errors[] = 'Le lieu est obligatoire.';
        if ($capacity < 1)                                            $errors[] = 'La capacité doit être > 0.';
        if (!in_array($category, ['tech','design','business','science'], true))
                                                                       $errors[] = 'Catégorie invalide.';
        if (!filter_var($orgEmail, FILTER_VALIDATE_EMAIL))            $errors[] = 'Email organisateur invalide.';

        if ($errors) {
            $this->jsonError(implode(' ', $errors), 422);
        }

        // Couleur dynamique selon catégorie
        $colors = ['tech' => '#2563eb', 'design' => '#7c3aed', 'business' => '#ea580c', 'science' => '#dc2626'];

        try {
            $id = $this->eventModel->create([
                'title'       => $title,
                'description' => $desc,
                'date'        => $date,
                'location'    => $location,
                'capacity'    => $capacity,
                'category'    => $category,
                'color'       => $colors[$category],
                'org_email'   => $orgEmail,
            ]);

            $this->jsonSuccess(['id' => $id], 'Événement créé avec succès !');

        } catch (PDOException $e) {
            error_log('EventController::create PDO error: ' . $e->getMessage());
            $this->jsonError('Erreur lors de la création de l\'événement.', 500);
        }
    }

    // ── GET /api/stats — Statistiques dashboard ───────────────
    public function stats(array $params = []): void
    {
        header('Access-Control-Allow-Origin: *');

        try {
            $data = $this->eventModel->getStats();

            $top3 = array_map(fn($e) => [
                'id'       => (int)$e['id'],
                'title'    => $e['title'],
                'category' => $e['category'],
                'color'    => $e['color'],
                'cap'      => (int)$e['capacity'],
                'reg'      => (int)$e['registered'],
                'pct'      => $e['capacity'] > 0
                    ? round($e['registered'] / $e['capacity'] * 100)
                    : 0,
            ], $data['top3']);

            $this->jsonSuccess([
                'total'     => $data['total'],
                'new24'     => $data['new24'],
                'taux'      => $data['taux'],
                'alerts'    => $data['alerts'],
                'top3'      => $top3,
                'justFull'  => array_column($data['justFull'], 'title'),
                'updatedAt' => date('H:i:s'),
            ]);

        } catch (PDOException $e) {
            error_log('EventController::stats PDO error: ' . $e->getMessage());
            $this->jsonError('Erreur lors du chargement des statistiques.', 500);
        }
    }
}
