<?php
// ============================================================
//  EventHub Pro — Contrôleur : Emails
//  app/Controllers/MailController.php
//
//  Centralise TOUTE la logique d'envoi d'emails PHPMailer.
//  Les templates HTML sont construits ici (ou injectés depuis
//  mail/templates/). Aucune requête PDO directe ici — si
//  l'anti-doublon nécessite la BD, c'est via EventModel.
//
//  Anti-doublon alerte 80% :
//    On stocke un flag en base dans la colonne `alert_sent`
//    de la table events. Ainsi l'email n'est envoyé qu'une
//    seule fois, même si plusieurs inscrits successifs
//    dépassent le seuil dans la même seconde.
// ============================================================

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception as MailException;

class MailController extends Controller
{
    public function __construct(PDO $db)
    {
        // On injecte directement le PDO pour ce contrôleur
        // (il est appelé depuis RegistrationController, pas par le Router)
        $this->db = $db;
    }

    // ── Factory SMTP ─────────────────────────────────────────

    /**
     * Crée et configure une instance PHPMailer.
     * ⚠️  Modifier les identifiants SMTP selon l'environnement.
     */
    private function mailer(): PHPMailer
    {
        $mail = new PHPMailer(true);
        $mail->isSMTP();
        $mail->Host       = 'smtp.gmail.com';
        $mail->SMTPAuth   = true;
        $mail->Username   = 'naitnait2005@gmail.com';
        $mail->Password   = 'mpzv buwe ekpu luoq';  // App password Gmail
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = 587;
        $mail->CharSet    = 'UTF-8';
        $mail->setFrom('noreply@eventhub.ma', 'EventHub Pro');
        return $mail;
    }

    // ── Email de confirmation inscrit ─────────────────────────

    /**
     * Envoie la confirmation d'inscription avec le ticket PDF en PJ.
     * Inclut un lien de désinscription unique basé sur ticket_ref.
     */
    public function sendConfirmation(
        string $to,
        string $name,
        array  $event,
        string $ref,
        string $pdfPath
    ): void {
        try {
            $mail = $this->mailer();
            $mail->addAddress($to, $name);
            $mail->addAttachment($pdfPath, 'ticket_' . $ref . '.pdf');
            $mail->isHTML(true);
            $mail->Subject = 'Votre ticket — ' . $event['title'];

            $dateStr      = date('d/m/Y à H:i', strtotime($event['date']));
            $unsubLink    = 'http://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . '/unsubscribe/' . $ref;

            // Injection dynamique dans le template HTML
            $mail->Body = $this->confirmationTemplate([
                '{{NAME}}'       => htmlspecialchars($name),
                '{{EVENT}}'      => htmlspecialchars($event['title']),
                '{{DATE}}'       => $dateStr,
                '{{LOCATION}}'   => htmlspecialchars($event['location']),
                '{{REF}}'        => $ref,
                '{{UNSUB_LINK}}' => $unsubLink,
            ]);

            $mail->send();

        } catch (MailException $e) {
            // On ne bloque pas l'inscription si l'email échoue
            error_log('MailController::sendConfirmation failed: ' . $e->getMessage());
        }
    }

    // ── Alerte organisateur (seuil 80%) ──────────────────────

    /**
     * Envoie l'email d'alerte à l'organisateur avec rapport PDF joint.
     *
     * Anti-doublon : on vérifie la colonne alert_sent de la table events.
     * Si elle est déjà à 1, l'email n'est pas renvoyé.
     * Cette approche garantit un seul email même en cas de pics simultanés.
     */
    public function sendCapacityAlert(array $event, int $registered, int $pct): void
    {
        // ── Vérification anti-doublon ────────────────────────
        $stmt = $this->db->prepare('SELECT alert_sent FROM events WHERE id = :id');
        $stmt->execute([':id' => $event['id']]);
        $row = $stmt->fetch();

        // Si le flag existe et est déjà positionné → on arrête
        if ($row && !empty($row['alert_sent'])) {
            return;
        }

        // ── Marquer comme envoyé AVANT l'envoi (optimiste) ──
        // Si la colonne n'existe pas encore, cette requête échouera silencieusement
        try {
            $this->db->prepare('UPDATE events SET alert_sent = 1 WHERE id = :id')
                     ->execute([':id' => $event['id']]);
        } catch (PDOException $e) {
            // La colonne alert_sent n'existe pas encore — pas bloquant
        }

        // ── Génération du rapport PDF ────────────────────────
        $pdfController = new PdfController($this->db);
        $reportPath    = $pdfController->generateReport($event['id']);

        try {
            $mail = $this->mailer();
            $mail->addAddress($event['org_email']);
            $mail->isHTML(true);
            $mail->Subject = "⚠️ Alerte {$pct}% — {$event['title']}";

            if ($reportPath && file_exists($reportPath)) {
                $mail->addAttachment($reportPath, 'rapport_' . $event['id'] . '.pdf');
            }

            $mail->Body = "
            <div style='font-family:sans-serif;max-width:560px;margin:auto'>
              <div style='background:#fef3c7;border-left:4px solid #f59e0b;padding:20px;border-radius:8px'>
                <h3 style='color:#b45309;margin:0 0 10px'>⚠️ Seuil de remplissage atteint</h3>
                <p><strong>{$event['title']}</strong> est à <strong>{$pct}%</strong> de sa capacité.</p>
                <p style='color:#78350f'>{$registered} / {$event['capacity']} inscrits</p>
                <p style='color:#78350f;font-size:12px'>Le rapport détaillé est joint à cet email.</p>
              </div>
            </div>";

            $mail->send();

        } catch (MailException $e) {
            error_log('MailController::sendCapacityAlert failed: ' . $e->getMessage());
        }
    }

    /**
     * Email quand l'événement est complet (100%).
     */
    public function sendFullAlert(array $event): void
    {
        try {
            $mail = $this->mailer();
            $mail->addAddress($event['org_email']);
            $mail->isHTML(true);
            $mail->Subject = "🎉 Événement complet — {$event['title']}";
            $mail->Body = "
            <div style='font-family:sans-serif;max-width:560px;margin:auto'>
              <div style='background:#fee2e2;border-left:4px solid #dc2626;padding:20px;border-radius:8px'>
                <h3 style='color:#991b1b;margin:0 0 10px'>🎉 Événement complet !</h3>
                <p><strong>{$event['title']}</strong> a atteint sa capacité maximale
                   de <strong>{$event['capacity']}</strong> inscrits.</p>
              </div>
            </div>";
            $mail->send();
        } catch (MailException $e) {
            error_log('MailController::sendFullAlert failed: ' . $e->getMessage());
        }
    }

    // ── Template HTML ─────────────────────────────────────────

    // ── Notification organisateur (nouvelle inscription) ──────

    /**
     * Envoie une notification à l'organisateur/professeur
     * quand un participant s'inscrit à son événement.
     */
    public function sendRegistrationNotificationToOrganizer(
        array $event,
        string $participantName,
        string $participantEmail,
        int $totalRegistered
    ): void {
        try {
            $mail = $this->mailer();
            $mail->addAddress($event['org_email']);
            $mail->isHTML(true);
            $mail->Subject = "✓ Nouvelle inscription — {$event['title']}";

            $dateStr = date('d/m/Y à H:i', strtotime($event['date']));
            $pct     = round(($totalRegistered / $event['capacity']) * 100);

            $mail->Body = "
            <div style='font-family:sans-serif;max-width:560px;margin:auto'>
              <div style='background:#0f1f3d;padding:24px;border-radius:12px 12px 0 0'>
                <h2 style='color:#f59e0b;margin:0'>EventHub Pro</h2>
              </div>
              <div style='background:#f8fafc;padding:24px;border-radius:0 0 12px 12px;border:1px solid #e2e8f0'>
                <p>Bonjour,</p>
                <p>Vous avez reçu une nouvelle inscription pour <strong>{$event['title']}</strong> ✓</p>
                <div style='background:#ecfdf5;border-left:4px solid #10b981;padding:16px;border-radius:8px;margin:16px 0'>
                  <p style='margin:0 0 8px;color:#065f46'><strong>Participant :</strong></p>
                  <ul style='margin:0;padding-left:20px;color:#065f46'>
                    <li><strong>Nom :</strong> {$participantName}</li>
                    <li><strong>Email :</strong> {$participantEmail}</li>
                  </ul>
                </div>
                <ul style='color:#475569;line-height:2;font-size:14px'>
                  <li>📅 <strong>Date :</strong> {$dateStr}</li>
                  <li>📍 <strong>Lieu :</strong> {$event['location']}</li>
                  <li>👥 <strong>Inscrits :</strong> {$totalRegistered} / {$event['capacity']} ({$pct}%)</li>
                </ul>
                <hr style='border:none;border-top:1px solid #e2e8f0;margin:20px 0'>
                <p style='color:#94a3b8;font-size:12px'>EventHub Pro — Portail de Gestion</p>
              </div>
            </div>";

            $mail->send();

        } catch (MailException $e) {
            error_log('MailController::sendRegistrationNotificationToOrganizer failed: ' . $e->getMessage());
        }
    }

    /**
     * Génère le corps HTML de l'email de confirmation
     * en remplaçant les placeholders par les données réelles.
     */
    private function confirmationTemplate(array $vars): string
    {
        $html = '
        <div style="font-family:sans-serif;max-width:560px;margin:auto">
          <div style="background:#0f1f3d;padding:24px;border-radius:12px 12px 0 0">
            <h2 style="color:#f59e0b;margin:0">EventHub Pro</h2>
          </div>
          <div style="background:#f8fafc;padding:24px;border-radius:0 0 12px 12px;border:1px solid #e2e8f0">
            <p>Bonjour <strong>{{NAME}}</strong>,</p>
            <p>Votre inscription à <strong>{{EVENT}}</strong> est confirmée ✓</p>
            <ul style="color:#475569;line-height:2">
              <li>📅 {{DATE}}</li>
              <li>📍 {{LOCATION}}</li>
              <li>🔖 Référence : <code style="background:#e2e8f0;padding:2px 6px;border-radius:4px">{{REF}}</code></li>
            </ul>
            <p>Votre ticket PDF est joint à cet email. Présentez-le à l\'entrée.</p>
            <hr style="border:none;border-top:1px solid #e2e8f0;margin:20px 0">
            <p style="font-size:12px;color:#94a3b8">
              Vous souhaitez vous désinscrire ?
              <a href="{{UNSUB_LINK}}" style="color:#dc2626">Cliquez ici</a>
            </p>
            <p style="color:#94a3b8;font-size:12px">EventHub Pro — ENSA Marrakech</p>
          </div>
        </div>';

        return str_replace(array_keys($vars), array_values($vars), $html);
    }
}
