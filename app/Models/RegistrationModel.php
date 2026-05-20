<?php
// ============================================================
//  EventHub Pro — Model : Inscriptions
//  app/Models/RegistrationModel.php
//
//  RÈGLE MVC : uniquement des requêtes PDO ici.
//  Logique métier (seuil 80%, emails) → RegistrationController.
// ============================================================

class RegistrationModel
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    /**
     * Vérifie si un email est déjà inscrit à un événement.
     */
    public function exists(int $eventId, string $email): bool
    {
        $stmt = $this->db->prepare(
            'SELECT id FROM registrations WHERE event_id = :eid AND email = :email'
        );
        $stmt->execute([':eid' => $eventId, ':email' => $email]);
        return (bool)$stmt->fetch();
    }

    /**
     * Insère une inscription et retourne le ticket_ref généré.
     */
    public function create(int $eventId, string $name, string $email): string
    {
        // Génère une référence unique non-devinable (16 chars hex majuscules)
        $ticketRef = strtoupper(bin2hex(random_bytes(8)));

        // On insère à la fois dans ticket_ref et token pour la compatibilité avec toutes les requêtes du projet
        $stmt = $this->db->prepare(
            'INSERT INTO registrations (event_id, name, email, ticket_ref, token)
             VALUES (:eid, :name, :email, :ref, :ref)'
        );
        $stmt->execute([
            ':eid'   => $eventId,
            ':name'  => $name,
            ':email' => $email,
            ':ref'   => $ticketRef,
        ]);

        return $ticketRef;
    }

    /**
     * Retourne toutes les inscriptions d'un événement.
     */
    public function findByEvent(int $eventId): array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM registrations WHERE event_id = :eid ORDER BY name ASC'
        );
        $stmt->execute([':eid' => $eventId]);
        return $stmt->fetchAll();
    }

    /**
     * Retourne une inscription par ticket_ref.
     */
    public function findByRef(string $ref): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM registrations WHERE ticket_ref = :ref OR token = :token LIMIT 1'
        );
        $stmt->execute([':ref' => $ref, ':token' => $ref]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * Supprime une inscription (désinscription via token).
     */
    public function delete(string $ticketRef): bool
    {
        $stmt = $this->db->prepare(
            'DELETE FROM registrations WHERE ticket_ref = :ref'
        );
        $stmt->execute([':ref' => $ticketRef]);
        return $stmt->rowCount() > 0;
    }

    /**
     * Compte le nombre d'inscrits pour un événement.
     */
    public function countByEvent(int $eventId): int
    {
        $stmt = $this->db->prepare(
            'SELECT COUNT(*) FROM registrations WHERE event_id = :eid'
        );
        $stmt->execute([':eid' => $eventId]);
        return (int)$stmt->fetchColumn();
    }
}
