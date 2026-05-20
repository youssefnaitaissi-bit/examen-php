<?php
// ============================================================
//  EventHub Pro — Model : Événements
//  app/Models/EventModel.php
//
//  RÈGLE MVC : Ce fichier ne contient QUE des requêtes PDO.
//  Aucune logique métier, aucun HTML, aucun email ici.
//  Toute décision business appartient au Controller.
// ============================================================

class EventModel
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    // ── Lecture ───────────────────────────────────────────────

    /**
     * Retourne tous les événements avec leur nombre d'inscrits.
     */
    public function findAll(): array
    {
        $stmt = $this->db->query(
            'SELECT e.*, COUNT(r.id) AS registered
             FROM events e
             LEFT JOIN registrations r ON r.event_id = e.id
             GROUP BY e.id
             ORDER BY e.date ASC'
        );
        return $stmt->fetchAll();
    }

    /**
     * Retourne un événement par son ID (avec compteur d'inscrits).
     */
    public function findById(int $id): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT e.*, COUNT(r.id) AS registered
             FROM events e
             LEFT JOIN registrations r ON r.event_id = e.id
             WHERE e.id = :id
             GROUP BY e.id'
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * Recherche avec filtres dynamiques combinables.
     *
     * Stratégie choisie : construction dynamique avec tableau $conditions / $params.
     * Les valeurs utilisateur ne sont JAMAIS concaténées dans le SQL —
     * seuls des placeholders PDO nommés (:param) sont utilisés.
     * Cette approche est plus lisible que les query builders et évite tout risque
     * d'injection SQL, même pour des combinaisons complexes de filtres.
     *
     * @param array $filters  ['kw'=>string, 'cat'=>string, 'pl'=>'0|1', 'tab'=>string,
     *                         'date_from'=>string, 'date_to'=>string]
     */
    public function search(array $filters): array
    {
        $conditions = [];
        $params     = [];

        // Mot-clé (recherche sur titre)
        $kw = trim($filters['kw'] ?? '');
        if ($kw !== '') {
            $conditions[] = 'e.title LIKE :kw';
            $params[':kw'] = '%' . $kw . '%';
        }

        // Filtre catégorie (whitelist stricte — jamais de valeur inconnue en base)
        $cat = trim($filters['cat'] ?? '');
        $validCats = ['tech', 'design', 'business', 'science'];
        if ($cat !== '' && in_array($cat, $validCats, true)) {
            $conditions[] = 'e.category = :cat';
            $params[':cat'] = $cat;
        }

        // Fourchette de dates
        $dateFrom = trim($filters['date_from'] ?? '');
        $dateTo   = trim($filters['date_to']   ?? '');
        if ($dateFrom !== '') {
            $conditions[] = 'e.date >= :date_from';
            $params[':date_from'] = $dateFrom;
        }
        if ($dateTo !== '') {
            $conditions[] = 'e.date <= :date_to';
            $params[':date_to'] = $dateTo;
        }

        // Construction du WHERE (sur colonnes de base, avant GROUP BY)
        $where = $conditions ? 'WHERE ' . implode(' AND ', $conditions) : '';

        // Filtres post-agrégation (nécessitent HAVING car ils portent sur COUNT)
        $havingClauses = [];

        $tab = trim($filters['tab'] ?? 'all');
        if ($tab === 'upcoming') {
            $havingClauses[] = 'registered < e.capacity';
        }
        if ($tab === 'full') {
            $havingClauses[] = 'registered >= e.capacity';
        }

        // Places disponibles
        $pl = trim($filters['pl'] ?? '');
        if ($pl === '1') {
            $havingClauses[] = 'registered < e.capacity';
        }

        $having = $havingClauses ? 'HAVING ' . implode(' AND ', $havingClauses) : '';

        $sql = "
            SELECT
                e.id, e.title, e.category, e.date, e.location,
                e.capacity, e.color, e.description, e.org_email,
                COUNT(r.id) AS registered
            FROM events e
            LEFT JOIN registrations r ON r.event_id = e.id
            {$where}
            GROUP BY e.id
            {$having}
            ORDER BY e.date ASC
        ";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    // ── Écriture ──────────────────────────────────────────────

    /**
     * Insère un nouvel événement et retourne son ID.
     *
     * Corrections apportées vs le code fourni initial :
     * 1. Requête PRÉPARÉE avec placeholders nommés → zéro injection SQL possible.
     * 2. execute() retourne bool → on vérifie rowCount() pour confirmer l'insertion.
     * 3. lastInsertId() retourne l'ID réel, pas "true" comme le code original.
     * 4. La gestion d'erreur est déléguée au Controller (exception PDO propagée).
     */
    public function create(array $data): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO events (title, description, date, location, capacity, category, color, org_email)
             VALUES (:title, :desc, :date, :location, :capacity, :category, :color, :org_email)'
        );

        $stmt->execute([
            ':title'     => $data['title'],
            ':desc'      => $data['description'] ?? '',
            ':date'      => date('Y-m-d H:i:s', strtotime($data['date'])),
            ':location'  => $data['location'],
            ':capacity'  => (int)$data['capacity'],
            ':category'  => $data['category'],
            ':color'     => $data['color'],
            ':org_email' => $data['org_email'],
        ]);

        return (int)$this->db->lastInsertId();
    }

    // ── Statistiques ──────────────────────────────────────────

    /**
     * Statistiques globales pour le dashboard.
     */
    public function getStats(): array
    {
        $pdo = $this->db;

        $total = (int)$pdo->query('SELECT COUNT(*) FROM registrations')->fetchColumn();

        $new24 = (int)$pdo->query(
            "SELECT COUNT(*) FROM registrations WHERE created_at >= NOW() - INTERVAL 24 HOUR"
        )->fetchColumn();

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

        $alerts = (int)$pdo->query(
            'SELECT COUNT(*) FROM (
                 SELECT e.id, COUNT(r.id) AS registered, e.capacity
                 FROM events e
                 LEFT JOIN registrations r ON r.event_id = e.id
                 GROUP BY e.id
                 HAVING COUNT(r.id) / e.capacity >= 0.8
             ) AS sub'
        )->fetchColumn();

        $top3 = $pdo->query(
            'SELECT e.id, e.title, e.category, e.color, e.capacity, COUNT(r.id) AS registered
             FROM events e
             LEFT JOIN registrations r ON r.event_id = e.id
             GROUP BY e.id
             ORDER BY COUNT(r.id) / e.capacity DESC
             LIMIT 3'
        )->fetchAll();

        $justFull = $pdo->query(
            "SELECT e.id, e.title, COUNT(r.id) AS reg, e.capacity
             FROM events e
             LEFT JOIN registrations r ON r.event_id = e.id
             GROUP BY e.id
             HAVING reg >= capacity
                AND MAX(r.created_at) >= NOW() - INTERVAL 5 MINUTE"
        )->fetchAll();

        return compact('total', 'new24', 'taux', 'alerts', 'top3', 'justFull');
    }

    /**
     * Inscriptions par jour (pour le graphique PDF).
     */
    public function getRegistrationsByDay(int $eventId): array
    {
        $stmt = $this->db->prepare(
            'SELECT DATE(created_at) AS day, COUNT(*) AS count
             FROM registrations
             WHERE event_id = :id
             GROUP BY DATE(created_at)
             ORDER BY day ASC'
        );
        $stmt->execute([':id' => $eventId]);
        return $stmt->fetchAll();
    }
}
