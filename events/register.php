<?php
// ============================================================
//  EventHub Pro — Inscription à un événement
//  POST /events/register.php
//  Body JSON : { eventId, name, email }
// ============================================================

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); exit; }
if ($_SERVER['REQUEST_METHOD'] !== 'POST')    { http_response_code(405); echo json_encode(['success'=>false,'message'=>'Méthode non autorisée']); exit; }

require_once __DIR__ . '/../db/database.php';
require_once __DIR__ . '/../vendor/autoload.php'; // Composer : PHPMailer + TCPDF/Dompdf

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception as MailException;

// ── Lecture JSON ──────────────────────────────────────────────
$raw  = file_get_contents('php://input');
$data = json_decode($raw, true);

if (!$data) { http_response_code(400); echo json_encode(['success'=>false,'message'=>'Corps JSON invalide.']); exit; }

$eventId = (int)($data['eventId'] ?? 0);
$name    = trim($data['name']    ?? '');
$email   = trim($data['email']   ?? '');

// ── Validation ────────────────────────────────────────────────
$errors = [];
if ($eventId <= 0)                                        $errors[] = 'Événement invalide.';
if ($name    === '')                                      $errors[] = 'Le nom est obligatoire.';
if (!filter_var($email, FILTER_VALIDATE_EMAIL))          $errors[] = 'Email invalide.';
if ($errors) { http_response_code(422); echo json_encode(['success'=>false,'message'=>implode(' ',$errors)]); exit; }

// ── Vérifications en base ─────────────────────────────────────
try {
    $pdo = getDB();

    // 1. Récupérer l'événement avec son nombre d'inscrits
    $stmtEvt = $pdo->prepare(
        'SELECT e.*, COUNT(r.id) AS registered
         FROM events e
         LEFT JOIN registrations r ON r.event_id = e.id
         WHERE e.id = :id
         GROUP BY e.id'
    );
    $stmtEvt->execute([':id' => $eventId]);
    $event = $stmtEvt->fetch();

    if (!$event) { http_response_code(404); echo json_encode(['success'=>false,'message'=>'Événement introuvable.']); exit; }

    // 2. Complet ?
    if ($event['registered'] >= $event['capacity']) {
        http_response_code(409);
        echo json_encode(['success'=>false,'message'=>'Cet événement est complet.']);
        exit;
    }

    // 3. Déjà inscrit ?
    $stmtDup = $pdo->prepare('SELECT id FROM registrations WHERE event_id=:eid AND email=:email');
    $stmtDup->execute([':eid'=>$eventId, ':email'=>$email]);
    if ($stmtDup->fetch()) {
        http_response_code(409);
        echo json_encode(['success'=>false,'message'=>'Vous êtes déjà inscrit à cet événement.']);
        exit;
    }

    // ── Insertion ─────────────────────────────────────────────
    $ticketRef = strtoupper(bin2hex(random_bytes(8)));  // ex: A3F2B91C4D7E0022
    $stmtIns   = $pdo->prepare(
        'INSERT INTO registrations (event_id, name, email, ticket_ref) VALUES (:eid, :name, :email, :ref)'
    );
    $stmtIns->execute([':eid'=>$eventId, ':name'=>$name, ':email'=>$email, ':ref'=>$ticketRef]);

    // Recalculer les inscrits après insertion
    $newRegistered = $event['registered'] + 1;
    $pct           = ($newRegistered / $event['capacity']) * 100;

    // ── Génération PDF du ticket ──────────────────────────────
    $pdfPath = generateTicketPDF($event, $name, $email, $ticketRef);

    // ── Email de confirmation à l'inscrit ─────────────────────
    sendConfirmationEmail($email, $name, $event, $ticketRef, $pdfPath);

    // ── Alerte organisateur si ≥ 80% ─────────────────────────
    if ($pct >= 80 && $pct < 100) {
        sendAlertEmail($event['org_email'], $event, $newRegistered, round($pct));
    }
    if ($newRegistered >= $event['capacity']) {
        sendFullEmail($event['org_email'], $event);
    }

    echo json_encode([
        'success'      => true,
        'message'      => 'Inscription réussie ! Votre ticket PDF a été envoyé par email.',
        'ticketRef'    => $ticketRef,
        'registered'   => $newRegistered,
        'capacity'     => (int)$event['capacity'],
        'pct'          => round($pct),
    ]);

} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['success'=>false,'message'=>'Erreur serveur lors de l\'inscription.']);
}

// ─────────────────────────────────────────────────────────────
//  Génération du ticket PDF avec TCPDF
// ─────────────────────────────────────────────────────────────
function generateTicketPDF(array $event, string $name, string $email, string $ref): string {
    $pdf = new TCPDF('L', 'mm', [210, 99], true, 'UTF-8');
    $pdf->SetCreator('EventHub Pro');
    $pdf->SetAuthor('EventHub Pro — ENSA Marrakech');
    $pdf->SetTitle('Ticket — ' . $event['title']);
    $pdf->setPrintHeader(false);
    $pdf->setPrintFooter(false);
    $pdf->SetMargins(0, 0, 0);
    $pdf->AddPage();

    // Fond bleu marine
    $pdf->SetFillColor(15, 31, 61);
    $pdf->Rect(0, 0, 210, 99, 'F');

    // Bande colorée à gauche
    list($r,$g,$b) = sscanf($event['color'], '#%02x%02x%02x');
    $pdf->SetFillColor($r, $g, $b);
    $pdf->Rect(0, 0, 8, 99, 'F');

    // Titre de l'événement
    $pdf->SetXY(16, 10);
    $pdf->SetFont('helvetica', 'B', 16);
    $pdf->SetTextColor(255, 255, 255);
    $pdf->Cell(130, 10, $event['title'], 0, 1, 'L');

    // Infos
    $pdf->SetFont('helvetica', '', 9);
    $pdf->SetTextColor(200, 210, 230);
    $pdf->SetXY(16, 23);
    $dateStr = date('d/m/Y à H:i', strtotime($event['date']));
    $pdf->Cell(130, 6, '📅  ' . $dateStr, 0, 1);
    $pdf->SetXY(16, 29);
    $pdf->Cell(130, 6, '📍  ' . $event['location'], 0, 1);
    $pdf->SetXY(16, 35);
    $pdf->SetFont('helvetica', '', 8);
    $pdf->SetTextColor(150, 170, 200);
    $catLabel = strtoupper($event['category']);
    $pdf->Cell(130, 6, '🏷️  ' . $catLabel, 0, 1);

    // Ligne séparatrice
    $pdf->SetDrawColor(50, 80, 120);
    $pdf->Line(16, 44, 194, 44);

    // Nom et email de l'inscrit
    $pdf->SetXY(16, 48);
    $pdf->SetFont('helvetica', 'B', 11);
    $pdf->SetTextColor(255, 255, 255);
    $pdf->Cell(130, 7, $name, 0, 1);
    $pdf->SetXY(16, 55);
    $pdf->SetFont('helvetica', '', 8);
    $pdf->SetTextColor(150, 170, 200);
    $pdf->Cell(130, 6, $email, 0, 1);

    // Référence ticket
    $pdf->SetXY(16, 63);
    $pdf->SetFont('helvetica', 'B', 8);
    $pdf->SetTextColor(245, 158, 11);  // amber
    $pdf->Cell(130, 6, 'REF: ' . $ref, 0, 1);

    // QR code (représentation simplifiée — chemin vers image si disponible)
    // Pour un vrai QR, utiliser: $pdf->write2DBarcode($ref, 'QRCODE,L', 170, 10, 32, 32);
    $pdf->write2DBarcode($ref, 'QRCODE,L', 170, 10, 32, 32, ['fgcolor'=>[255,255,255], 'bgcolor'=>[15,31,61]]);

    // Footer
    $pdf->SetXY(16, 88);
    $pdf->SetFont('helvetica', 'I', 7);
    $pdf->SetTextColor(80, 100, 140);
    $pdf->Cell(180, 5, 'EventHub Pro — MVP Examen PHP · ENSA Marrakech · Université Cadi Ayyad', 0, 0, 'C');

    // Sauvegarde
    $dir  = __DIR__ . '/../tickets/';
    if (!is_dir($dir)) mkdir($dir, 0755, true);
    $path = $dir . 'ticket_' . $ref . '.pdf';
    $pdf->Output($path, 'F');
    return $path;
}

// ─────────────────────────────────────────────────────────────
//  PHPMailer helpers
// ─────────────────────────────────────────────────────────────
function mailer(): PHPMailer {
    $mail = new PHPMailer(true);
    // ⚠️  REMPLIR : configurez votre serveur SMTP
    $mail->isSMTP();
    $mail->Host       = 'smtp.gmail.com';   // ← changer
    $mail->SMTPAuth   = true;
    $mail->Username   = 'naitnait2005@gmail.com'; // ← changer
    $mail->Password   = 'mpzv buwe ekpu luoq';      // ← changer
    $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
    $mail->Port       = 587;
    $mail->CharSet    = 'UTF-8';
    $mail->setFrom('noreply@eventhub.ma', 'EventHub Pro');
    return $mail;
}

function sendConfirmationEmail(string $to, string $name, array $event, string $ref, string $pdfPath): void {
    try {
        $mail = mailer();
        $mail->addAddress($to, $name);
        $mail->addAttachment($pdfPath, 'ticket_' . $ref . '.pdf');
        $mail->isHTML(true);
        $mail->Subject = 'Votre ticket — ' . $event['title'];
        $dateStr = date('d/m/Y à H:i', strtotime($event['date']));
        $mail->Body = "
        <div style='font-family:sans-serif;max-width:560px;margin:auto'>
          <div style='background:#0f1f3d;padding:24px;border-radius:12px 12px 0 0'>
            <h2 style='color:#f59e0b;margin:0'>EventHub Pro</h2>
          </div>
          <div style='background:#f8fafc;padding:24px;border-radius:0 0 12px 12px;border:1px solid #e2e8f0'>
            <p>Bonjour <strong>{$name}</strong>,</p>
            <p>Votre inscription à <strong>{$event['title']}</strong> est confirmée.</p>
            <ul style='color:#475569'>
              <li>📅 {$dateStr}</li>
              <li>📍 {$event['location']}</li>
              <li>🔖 Référence : <code style='background:#e2e8f0;padding:2px 6px;border-radius:4px'>{$ref}</code></li>
            </ul>
            <p>Votre ticket PDF est joint à cet email. Présentez-le à l'entrée.</p>
            <hr style='border:none;border-top:1px solid #e2e8f0;margin:20px 0'>
            <p style='color:#94a3b8;font-size:12px'>EventHub Pro — ENSA Marrakech</p>
          </div>
        </div>";
        $mail->send();
    } catch (MailException $e) {
        // Ne pas bloquer l'inscription si l'email échoue — loguer en prod
        error_log('Confirmation email failed: ' . $e->getMessage());
    }
}

function sendAlertEmail(string $orgEmail, array $event, int $registered, int $pct): void {
    try {
        $mail = mailer();
        $mail->addAddress($orgEmail);
        $mail->isHTML(true);
        $mail->Subject = "⚠️ Alerte 80% — {$event['title']}";
        $mail->Body = "
        <div style='font-family:sans-serif;max-width:560px;margin:auto'>
          <div style='background:#fef3c7;border-left:4px solid #f59e0b;padding:20px;border-radius:8px'>
            <h3 style='color:#b45309;margin:0 0 10px'>⚠️ Seuil de remplissage atteint</h3>
            <p><strong>{$event['title']}</strong> est à <strong>{$pct}%</strong> de sa capacité.</p>
            <p style='color:#78350f'>{$registered} / {$event['capacity']} inscrits</p>
          </div>
        </div>";
        $mail->send();
    } catch (MailException $e) {
        error_log('Alert email failed: ' . $e->getMessage());
    }
}

function sendFullEmail(string $orgEmail, array $event): void {
    try {
        $mail = mailer();
        $mail->addAddress($orgEmail);
        $mail->isHTML(true);
        $mail->Subject = "🎉 Événement complet — {$event['title']}";
        $mail->Body = "
        <div style='font-family:sans-serif;max-width:560px;margin:auto'>
          <div style='background:#fee2e2;border-left:4px solid #dc2626;padding:20px;border-radius:8px'>
            <h3 style='color:#991b1b;margin:0 0 10px'>🎉 Événement complet !</h3>
            <p><strong>{$event['title']}</strong> a atteint sa capacité maximale de <strong>{$event['capacity']}</strong> inscrits.</p>
          </div>
        </div>";
        $mail->send();
    } catch (MailException $e) {
        error_log('Full event email failed: ' . $e->getMessage());
    }
}
