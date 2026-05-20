<?php
// ============================================================
//  EventHub Pro — Contrôleur : Inscriptions
//  app/Controllers/RegistrationController.php
//
//  Logique métier :
//    - Validation de la demande d'inscription
//    - Vérification capacité / doublon (via Models)
//    - Déclenchement PDF (PdfController) et emails (MailController)
//    - Détection seuil 80% → alerte organisateur
// ============================================================

class RegistrationController extends Controller
{
    private EventModel        $eventModel;
    private RegistrationModel $regModel;

    public function __construct()
    {
        parent::__construct();
        $this->eventModel = new EventModel($this->db);
        $this->regModel   = new RegistrationModel($this->db);
    }

    // ── POST /events/register ────────────────────────────────
    public function register(array $params = []): void
    {
        header('Access-Control-Allow-Origin: *');
        header('Access-Control-Allow-Methods: POST, OPTIONS');
        header('Access-Control-Allow-Headers: Content-Type');

        $this->requireMethod('POST');
        $data = $this->readJson();

        // ── Validation ───────────────────────────────────────
        $eventId = (int)($data['eventId'] ?? 0);
        $name    = trim($data['name']     ?? '');
        $email   = trim($data['email']    ?? '');

        $errors = [];
        if ($eventId <= 0)                                    $errors[] = 'Événement invalide.';
        if ($name    === '')                                  $errors[] = 'Le nom est obligatoire.';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL))      $errors[] = 'Email invalide.';
        if ($errors) $this->jsonError(implode(' ', $errors), 422);

        try {
            // ── Récupérer l'événement ────────────────────────
            $event = $this->eventModel->findById($eventId);
            if (!$event) $this->jsonError('Événement introuvable.', 404);

            // ── Vérifications métier ─────────────────────────
            if ($event['registered'] >= $event['capacity']) {
                $this->jsonError('Cet événement est complet.', 409);
            }

            if ($this->regModel->exists($eventId, $email)) {
                $this->jsonError('Vous êtes déjà inscrit à cet événement.', 409);
            }

            // ── Insertion ────────────────────────────────────
            $ticketRef     = $this->regModel->create($eventId, $name, $email);
            $newRegistered = $event['registered'] + 1;
            $pct           = round(($newRegistered / $event['capacity']) * 100);

            // ── Génération PDF (délégué à PdfController) ─────
            $pdfController = new PdfController($this->db);
            $pdfPath       = $pdfController->generateTicket($event, $name, $email, $ticketRef);

            // ── Emails (délégué à MailController) ────────────
            $mailController = new MailController($this->db);
            $mailController->sendConfirmation($email, $name, $event, $ticketRef, $pdfPath);
            
            // Notification à l'organisateur/professeur
            $mailController->sendRegistrationNotificationToOrganizer($event, $name, $email, $newRegistered);

            // Alerte organisateur si seuil 80% atteint
            // La méthode sendCapacityAlert() gère elle-même l'anti-doublon
            if ($pct >= 80 && $pct < 100) {
                $mailController->sendCapacityAlert($event, $newRegistered, (int)$pct);
            }
            if ($newRegistered >= $event['capacity']) {
                $mailController->sendFullAlert($event);
            }

            $this->jsonSuccess([
                'ticketRef'  => $ticketRef,
                'registered' => $newRegistered,
                'capacity'   => (int)$event['capacity'],
                'pct'        => $pct,
            ], 'Inscription réussie ! Votre ticket PDF a été envoyé par email.');

        } catch (PDOException $e) {
            error_log('RegistrationController::register PDO error: ' . $e->getMessage());
            $this->jsonError('Erreur serveur lors de l\'inscription.', 500);
        }
    }

    // ── GET /unsubscribe/:token ───────────────────────────────
    /**
     * Lien de désinscription unique envoyé dans l'email de confirmation.
     * Sécurité : le token (ticket_ref) est non-devinable (16 bytes random).
     */
    public function unsubscribe(array $params = []): void
    {
        $ref = $params['token'] ?? '';
        if ($ref === '') {
            http_response_code(400);
            echo '<p>Token invalide.</p>';
            return;
        }

        try {
            $reg = $this->regModel->findByRef($ref);
            if (!$reg) {
                http_response_code(404);
                echo '<p>Inscription introuvable ou déjà annulée.</p>';
                return;
            }

            $this->regModel->delete($ref);

            // Vue simple (pas de layout complet pour ne pas bloquer si JS absent)
            echo '<!DOCTYPE html><html lang="fr"><head><meta charset="UTF-8">
                  <title>Désinscription — EventHub Pro</title>
                  <style>body{font-family:sans-serif;text-align:center;padding:60px;color:#334155}
                  .ok{color:#16a34a;font-size:2rem}p{color:#64748b}</style></head><body>
                  <div class="ok">✓ Désinscrit(e)</div>
                  <p>Votre inscription a été supprimée avec succès.</p>
                  <a href="/">← Retour à l\'accueil</a>
                  </body></html>';

        } catch (PDOException $e) {
            error_log('RegistrationController::unsubscribe error: ' . $e->getMessage());
            http_response_code(500);
            echo '<p>Erreur serveur.</p>';
        }
    }
}
