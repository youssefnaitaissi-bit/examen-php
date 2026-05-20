<?php
/**
 * ╔══════════════════════════════════════════════════════════════╗
 * ║  EventHub Pro — pdf/report.php                               ║
 * ║  Génération de rapport PDF (Point d'accès & fonction globale)║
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
 * Fonction globale demandée pour la génération de rapport au format PDF.
 *
 * @param PDO    $pdo
 * @param int    $eventId
 * @param string $outputMode  'I' (Inline), 'D' (Download), 'F' (Save to local file)
 * @param string $outputPath  Chemin si $outputMode = 'F'
 * @return string|null        Chemin absolu ou contenu généré
 */
function generateReportPDF(PDO $pdo, int $eventId, string $outputMode = 'I', string $outputPath = ''): ?string
{
    try {
        $pdfController = new PdfController($pdo);
        $tempPath = $pdfController->generateReport($eventId);

        if (!$tempPath) {
            throw new Exception("Événement introuvable.");
        }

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
                header('Content-Disposition: attachment; filename="rapport_' . $eventId . '.pdf"');
            } else {
                header('Content-Disposition: inline; filename="rapport_' . $eventId . '.pdf"');
            }
            header('Content-Length: ' . filesize($tempPath));
            readfile($tempPath);
            exit;
        }

        return null;
    } catch (Exception $e) {
        error_log('[EventHub] generateReportPDF error: ' . $e->getMessage());
        return null;
    }
}

// ── Point d'accès direct par URL (ex: /pdf/report.php?event_id=X)
if (basename($_SERVER['SCRIPT_FILENAME']) === 'report.php') {
    // Sécurité : On peut vérifier que l'utilisateur est authentifié comme organisateur
    session_start();
    if (!isset($_SESSION['user_id'])) {
        http_response_code(401);
        die("Accès non autorisé.");
    }

    $pdo = Database::getInstance();
    $eventId = isset($_GET['event_id']) ? (int)$_GET['event_id'] : 0;

    if ($eventId <= 0) {
        http_response_code(400);
        die("Requête invalide : ID de l'événement manquant.");
    }

    generateReportPDF($pdo, $eventId, 'I');
}
