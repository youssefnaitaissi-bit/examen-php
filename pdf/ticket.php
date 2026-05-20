<?php
/**
 * ╔══════════════════════════════════════════════════════════════╗
 * ║  EventHub Pro — pdf/ticket.php                               ║
 * ║  Génération de ticket PDF (Point d'accès & fonction globale) ║
 * ║  ENSA Marrakech — Examen PHP Avancé                         ║
 * ╚══════════════════════════════════════════════════════════════╝
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../core/Database.php';
require_once __DIR__ . '/../core/Controller.php';
require_once __DIR__ . '/../app/Models/EventModel.php';
require_once __DIR__ . '/../app/Models/RegistrationModel.php';
require_once __DIR__ . '/../app/Controllers/PdfController.php';

/**
 * Fonction globale demandée pour la génération de ticket au format PDF.
 *
 * @param PDO    $pdo
 * @param int    $registrationId
 * @param string $token
 * @param string $outputMode  'I' (Inline), 'D' (Download), 'F' (Save to local file)
 * @param string $outputPath  Chemin si $outputMode = 'F'
 * @return string|null        Chemin absolu ou contenu généré
 */
function generateTicketPDF(PDO $pdo, int $registrationId, string $token, string $outputMode = 'I', string $outputPath = ''): ?string
{
    try {
        $regModel = new RegistrationModel($pdo);
        $eventModel = new EventModel($pdo);

        // Récupérer l'inscription
        $reg = $regModel->findByRef($token);
        if (!$reg && $registrationId > 0) {
            // Repli par ID si token est vide ou non trouvé
            $stmt = $pdo->prepare('SELECT * FROM registrations WHERE id = :id');
            $stmt->execute([':id' => $registrationId]);
            $reg = $stmt->fetch();
        }

        if (!$reg) {
            throw new Exception("Inscription introuvable.");
        }

        $event = $eventModel->findById((int)$reg['event_id']);
        if (!$event) {
            throw new Exception("Événement introuvable.");
        }

        // Utiliser le contrôleur existant pour générer le ticket
        $pdfController = new PdfController($pdo);
        $tempPath = $pdfController->generateTicket($event, $reg['name'], $reg['email'], $reg['token'] ?? $reg['ticket_ref']);

        if ($outputMode === 'F') {
            if ($outputPath !== '') {
                // Copier le fichier au chemin souhaité
                $dir = dirname($outputPath);
                if (!is_dir($dir)) {
                    mkdir($dir, 0755, true);
                }
                copy($tempPath, $outputPath);
                return $outputPath;
            }
            return $tempPath;
        }

        // Pour 'I' ou 'D', envoyer directement le fichier au navigateur
        if (file_exists($tempPath)) {
            header('Content-Type: application/pdf');
            if ($outputMode === 'D') {
                header('Content-Disposition: attachment; filename="ticket_' . $registrationId . '.pdf"');
            } else {
                header('Content-Disposition: inline; filename="ticket_' . $registrationId . '.pdf"');
            }
            header('Content-Length: ' . filesize($tempPath));
            readfile($tempPath);
            exit;
        }

        return null;
    } catch (Exception $e) {
        error_log('[EventHub] generateTicketPDF error: ' . $e->getMessage());
        return null;
    }
}

// ── Point d'accès direct par URL (ex: /pdf/ticket.php?registration_id=X&token=Y)
if (basename($_SERVER['SCRIPT_FILENAME']) === 'ticket.php') {
    // Obtenir l'instance globale de PDO
    $pdo = Database::getInstance();
    $registrationId = isset($_GET['registration_id']) ? (int)$_GET['registration_id'] : 0;
    $token = isset($_GET['token']) ? trim($_GET['token']) : '';

    if ($registrationId <= 0 && $token === '') {
        http_response_code(400);
        die("Requête invalide : paramètres manquants.");
    }

    generateTicketPDF($pdo, $registrationId, $token, 'I');
}
