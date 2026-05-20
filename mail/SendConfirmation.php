<?php
/**
 * ╔══════════════════════════════════════════════════════════════╗
 * ║  EventHub Pro — mail/SendConfirmation.php                   ║
 * ║  Email de confirmation d'inscription                        ║
 * ║  ENSA Marrakech — Examen PHP Avancé                         ║
 * ╚══════════════════════════════════════════════════════════════╝
 */

require_once __DIR__ . '/../config/mailer.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../pdf/ticket.php';

class SendConfirmation
{
    /**
     * Envoie l'email de confirmation d'inscription.
     *
     * @param  PDO    $pdo
     * @param  array  $event   Données de l'événement (depuis la BD)
     * @param  string $name    Nom du participant
     * @param  string $email   Email du participant
     * @param  string $token   Token unique de désinscription
     * @return bool            true si envoi réussi, false sinon
     */
    public static function send(PDO $pdo, array $event, string $name, string $email, string $token): bool
    {
        // 1. Récupérer l'ID d'inscription correspondant au token
        try {
            $stmt = $pdo->prepare('SELECT id FROM registrations WHERE token = :token');
            $stmt->execute([':token' => $token]);
            $reg = $stmt->fetch();
            $registrationId = $reg ? (int)$reg['id'] : 0;
        } catch (PDOException $e) {
            error_log('[EventHub] SendConfirmation failed to get registration_id: ' . $e->getMessage());
            $registrationId = 0;
        }

        // 2. Formater la date en français robuste (indépendant du système)
        $eventDate = $event['date'] ?? $event['event_date'] ?? '';
        $timestamp = strtotime($eventDate);
        $days = ['Dimanche', 'Lundi', 'Mardi', 'Mercredi', 'Jeudi', 'Vendredi', 'Samedi'];
        $months = ['', 'Janvier', 'Février', 'Mars', 'Avril', 'Mai', 'Juin', 'Juillet', 'Août', 'Septembre', 'Octobre', 'Novembre', 'Décembre'];
        $dateStr = $days[date('w', $timestamp)] . ' ' . date('d', $timestamp) . ' ' . $months[date('n', $timestamp)] . ' ' . date('Y à H\hi', $timestamp);

        // 3. Construire les liens
        $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
        $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        
        $ticketLink = $protocol . '://' . $host . '/pdf/ticket.php?registration_id=' . $registrationId . '&token=' . $token;
        $unsubLink = $protocol . '://' . $host . '/unsubscribe/' . $token;

        // 4. Charger et personnaliser le template HTML
        $templatePath = __DIR__ . '/templates/confirmation.html';
        if (!file_exists($templatePath)) {
            error_log('[EventHub] Confirmation template not found at: ' . $templatePath);
            return false;
        }

        $html = file_get_contents($templatePath);
        $html = str_replace('{{PARTICIPANT_NAME}}', htmlspecialchars($name), $html);
        $html = str_replace('{{EVENT_TITLE}}',      htmlspecialchars($event['title']), $html);
        $html = str_replace('{{EVENT_DATE}}',       $dateStr, $html);
        $html = str_replace('{{EVENT_LOCATION}}',   htmlspecialchars($event['location']), $html);
        $html = str_replace('{{TICKET_LINK}}',      $ticketLink, $html);
        $html = str_replace('{{UNSUBSCRIBE_LINK}}', $unsubLink, $html);
        $html = str_replace('{{YEAR}}',             date('Y'), $html);

        // 5. Générer le ticket PDF temporaire à attacher
        $tempDir = sys_get_temp_dir();
        $tempPdf = $tempDir . '/ticket_' . $registrationId . '_' . time() . '.pdf';
        
        try {
            generateTicketPDF($pdo, $registrationId, $token, 'F', $tempPdf);
        } catch (Exception $e) {
            error_log('[EventHub] Ticket PDF generation failed: ' . $e->getMessage());
            $tempPdf = '';
        }

        // 6. Envoyer avec PHPMailer
        try {
            $mail = createMailer();
            $mail->addAddress($email, $name);
            $mail->Subject = 'Votre inscription — ' . $event['title'];
            $mail->Body    = $html;
            $mail->AltBody = strip_tags($html);

            if ($tempPdf && file_exists($tempPdf)) {
                $mail->addAttachment($tempPdf, 'ticket_' . $registrationId . '.pdf');
            }

            $mail->send();

            // Nettoyage du fichier temporaire
            if ($tempPdf && file_exists($tempPdf)) {
                @unlink($tempPdf);
            }

            return true;

        } catch (Exception $e) {
            logMailError($pdo, 'confirmation', $email, $e->getMessage());
            
            // Nettoyage du fichier temporaire si échec d'envoi
            if ($tempPdf && file_exists($tempPdf)) {
                @unlink($tempPdf);
            }
            return false;
        }
    }
}
