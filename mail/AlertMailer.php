<?php
/**
 * ╔══════════════════════════════════════════════════════════════╗
 * ║  EventHub Pro — mail/AlertMailer.php                         ║
 * ║  Alerte capacité organisateur (80%)                         ║
 * ║  ENSA Marrakech — Examen PHP Avancé                         ║
 * ╚══════════════════════════════════════════════════════════════╝
 */

require_once __DIR__ . '/../config/mailer.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../pdf/report.php';

class AlertMailer
{
    /**
     * Envoie l'email d'alerte de capacité (seuil 80%) à l'organisateur.
     *
     * @param  PDO   $pdo
     * @param  array $event  Données de l'événement (depuis la BD)
     * @return bool          true si envoi réussi ou déjà envoyé (anti-doublon), false sinon
     */
    public static function sendCapacityAlert(PDO $pdo, array $event): bool
    {
        $eventId = (int)$event['id'];

        // 1. Solution anti-doublon (concurrence) :
        // Pour éviter d'envoyer plusieurs emails d'alerte en cas d'inscriptions en rafale,
        // nous utilisons une approche optimiste de transaction avec verrouillage DB.
        // Nous effectuons d'abord une requête UPDATE conditionnelle avec "alert_sent = 0".
        // Si aucune ligne n'est modifiée (rows affected = 0), cela signifie que l'alerte a déjà
        // été envoyée ou est en cours d'envoi.
        try {
            $stmt = $pdo->prepare('UPDATE events SET alert_sent = 1 WHERE id = :id AND alert_sent = 0');
            $stmt->execute([':id' => $eventId]);
            
            // Si aucune ligne n'a été modifiée, l'alerte a déjà été envoyée ou traitée.
            if ($stmt->rowCount() === 0) {
                return true; 
            }
        } catch (PDOException $e) {
            error_log('[EventHub] Anti-doublon capacity alert check failed: ' . $e->getMessage());
            return false;
        }

        // 2. Calculer le taux de remplissage
        $registered = (int)$event['registered'];
        $capacity = (int)$event['capacity'];
        if ($capacity <= 0) {
            return false;
        }
        $pct = round(($registered / $capacity) * 100);
        $available = $capacity - $registered;

        // 3. Récupérer les informations de l'organisateur
        $orgEmail = $event['org_email'] ?? '';
        $orgName = $event['org_name'] ?? 'Organisateur';

        if (empty($orgEmail)) {
            // Tentative de récupération depuis la table users si le créateur est lié
            if (!empty($event['user_id'])) {
                try {
                    $uStmt = $pdo->prepare('SELECT email, name FROM users WHERE id = :uid');
                    $uStmt->execute([':uid' => $event['user_id']]);
                    $user = $uStmt->fetch();
                    if ($user) {
                        $orgEmail = $user['email'];
                        $orgName = $user['name'];
                    }
                } catch (PDOException $e) {
                    error_log('[EventHub] Failed to get user email for capacity alert: ' . $e->getMessage());
                }
            }
        }

        if (empty($orgEmail)) {
            // Email de repli par défaut (ex. administrateur)
            $orgEmail = 'naitnait2005@gmail.com'; 
        }

        // 4. Générer le rapport PDF temporaire à attacher
        $tempDir = sys_get_temp_dir();
        $tempPdf = $tempDir . '/report_' . $eventId . '_' . time() . '.pdf';
        
        try {
            // Appel de la fonction globale de génération de rapport
            generateReportPDF($pdo, $eventId, 'F', $tempPdf);
        } catch (Exception $e) {
            error_log('[EventHub] Report PDF generation failed: ' . $e->getMessage());
            $tempPdf = '';
        }

        // 5. Charger et personnaliser le template HTML
        $templatePath = __DIR__ . '/templates/alert.html';
        if (!file_exists($templatePath)) {
            error_log('[EventHub] Alert template not found at: ' . $templatePath);
            // Remonter le flag alert_sent à 0 pour retenter plus tard
            $pdo->prepare('UPDATE events SET alert_sent = 0 WHERE id = :id')->execute([':id' => $eventId]);
            if ($tempPdf && file_exists($tempPdf)) {
                @unlink($tempPdf);
            }
            return false;
        }

        $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
        $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $dashboardLink = $protocol . '://' . $host . '/';

        $html = file_get_contents($templatePath);
        $html = str_replace('{{ORGANIZER_NAME}}', htmlspecialchars($orgName), $html);
        $html = str_replace('{{EVENT_TITLE}}',      htmlspecialchars($event['title']), $html);
        $html = str_replace('{{FILL_PCT}}',         (string)$pct, $html);
        $html = str_replace('{{REGISTERED}}',       (string)$registered, $html);
        $html = str_replace('{{CAPACITY}}',         (string)$capacity, $html);
        $html = str_replace('{{AVAILABLE}}',        (string)$available, $html);
        $html = str_replace('{{DASHBOARD_LINK}}',   $dashboardLink, $html);
        $html = str_replace('{{YEAR}}',             date('Y'), $html);

        // 6. Envoyer l'email
        try {
            $mail = createMailer();
            $mail->addAddress($orgEmail, $orgName);
            $mail->Subject = '⚠️ Alerte Capacité ' . $pct . '% — ' . $event['title'];
            $mail->Body    = $html;
            $mail->AltBody = strip_tags($html);

            if ($tempPdf && file_exists($tempPdf)) {
                $mail->addAttachment($tempPdf, 'rapport_evenement_' . $eventId . '.pdf');
            }

            $mail->send();

            // Nettoyage du fichier temporaire
            if ($tempPdf && file_exists($tempPdf)) {
                @unlink($tempPdf);
            }
            return true;

        } catch (Exception $e) {
            // Journaliser l'erreur dans la base de données
            logMailError($pdo, 'capacity_alert', $orgEmail, $e->getMessage());

            // En cas d'erreur d'envoi SMTP ou réseau, on repasse le flag à 0 pour permettre une tentative ultérieure
            try {
                $pdo->prepare('UPDATE events SET alert_sent = 0 WHERE id = :id')->execute([':id' => $eventId]);
            } catch (PDOException $dbEx) {
                error_log('[EventHub] Failed to reset alert_sent flag: ' . $dbEx->getMessage());
            }

            if ($tempPdf && file_exists($tempPdf)) {
                @unlink($tempPdf);
            }
            return false;
        }
    }
}
