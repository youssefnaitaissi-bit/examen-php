<?php
// ============================================================
//  EventHub Pro — Contrôleur : Génération PDF
//  app/Controllers/PdfController.php
//
//  Bibliothèque choisie : TCPDF
//  Justification : TCPDF est disponible via Composer dans ce
//  projet, supporte les primitives de dessin (Rect, Line,
//  SetFillColor…) nécessaires au graphique en barres PHP pur,
//  et gère nativement les QR codes via tcpdf_barcodes_2d.
//  Dompdf est plus adapté au HTML→PDF mais moins flexible
//  pour le dessin vectoriel requis en Partie 3.
// ============================================================

require_once dirname(__DIR__, 2) . '/vendor/autoload.php';

// Custom TCPDF subclass to support custom footer callbacks
if (!class_exists('CustomTCPDF')) {
    class CustomTCPDF extends TCPDF
    {
        private $footerCallback;

        public function setFooterCallback(callable $callback)
        {
            $this->footerCallback = $callback;
        }

        public function Footer()
        {
            if ($this->footerCallback) {
                call_user_func($this->footerCallback, $this);
            } else {
                parent::Footer();
            }
        }
    }
}

class PdfController extends Controller
{
    private EventModel        $eventModel;
    private RegistrationModel $regModel;

    public function __construct(PDO $db)
    {
        $this->db         = $db;
        $this->eventModel = new EventModel($db);
        $this->regModel   = new RegistrationModel($db);
    }

    // ── Ticket d'inscription ─────────────────────────────────

    /**
     * Génère le PDF du ticket et le sauvegarde sur disque.
     * Retourne le chemin absolu du fichier généré.
     *
     * Le même PDF peut être :
     *   - Téléchargé : Output($path, 'D')  → force le download
     *   - Envoyé par email : addAttachment($path)
     *   - Affiché dans le navigateur : Output($path, 'I')
     */
    public function generateTicket(
        array  $event,
        string $name,
        string $email,
        string $ref
    ): string {
        $pdf = new CustomTCPDF('L', 'mm', [210, 99], true, 'UTF-8');
        $pdf->SetCreator('EventHub Pro MVC');
        $pdf->SetAuthor('EventHub Pro — ENSA Marrakech');
        $pdf->SetTitle('Ticket — ' . $event['title']);
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetMargins(0, 0, 0);
        $pdf->AddPage();

        // ── Fond principal bleu marine ───────────────────────
        $pdf->SetFillColor(15, 31, 61);
        $pdf->Rect(0, 0, 210, 99, 'F');

        // ── Bande colorée à gauche (couleur dynamique / catégorie) ──
        // Défi créatif : la couleur varie selon la catégorie de l'événement
        [$r, $g, $b] = $this->hexToRgb($event['color']);
        $pdf->SetFillColor($r, $g, $b);
        $pdf->Rect(0, 0, 8, 99, 'F');

        // ── Titre de l'événement ─────────────────────────────
        $pdf->SetXY(16, 10);
        $pdf->SetFont('helvetica', 'B', 16);
        $pdf->SetTextColor(255, 255, 255);
        $pdf->Cell(130, 10, $event['title'], 0, 1, 'L');

        // ── Informations événement ───────────────────────────
        $pdf->SetFont('helvetica', '', 9);
        $pdf->SetTextColor(200, 210, 230);
        $dateStr = date('d/m/Y à H:i', strtotime($event['date']));

        $pdf->SetXY(16, 23);
        $pdf->Cell(130, 6, '  ' . $dateStr, 0, 1);
        $pdf->SetXY(16, 29);
        $pdf->Cell(130, 6, '  ' . $event['location'], 0, 1);
        $pdf->SetXY(16, 35);
        $pdf->SetFont('helvetica', '', 8);
        $pdf->SetTextColor(150, 170, 200);
        $pdf->Cell(130, 6, strtoupper($event['category']), 0, 1);

        // ── Ligne séparatrice ────────────────────────────────
        $pdf->SetDrawColor(50, 80, 120);
        $pdf->Line(16, 44, 155, 44);

        // ── Nom et email du participant ──────────────────────
        $pdf->SetXY(16, 48);
        $pdf->SetFont('helvetica', 'B', 11);
        $pdf->SetTextColor(255, 255, 255);
        $pdf->Cell(130, 7, $name, 0, 1);

        $pdf->SetXY(16, 55);
        $pdf->SetFont('helvetica', '', 8);
        $pdf->SetTextColor(150, 170, 200);
        $pdf->Cell(130, 6, $email, 0, 1);

        // ── Référence ticket (amber) ─────────────────────────
        $pdf->SetXY(16, 63);
        $pdf->SetFont('helvetica', 'B', 8);
        $pdf->SetTextColor(245, 158, 11);
        $pdf->Cell(130, 6, 'REF: ' . $ref, 0, 1);

        // ── QR Code unique ───────────────────────────────────
        // Encode : eventId|userId|token pour validation à l'entrée
        $qrData = $event['id'] . '|' . $email . '|' . $ref;
        $pdf->write2DBarcode(
            $qrData,
            'QRCODE,L',
            165, 8, 38, 38,
            ['fgcolor' => [255, 255, 255], 'bgcolor' => [15, 31, 61]]
        );

        // ── Filigrane "EVENTHUB" (défi créatif) ─────────────
        $pdf->SetAlpha(0.05);
        $pdf->SetFont('helvetica', 'B', 48);
        $pdf->SetTextColor(255, 255, 255);
        $pdf->StartTransform();
        $pdf->Rotate(20, 60, 55);
        $pdf->Text(20, 55, 'EVENTHUB');
        $pdf->StopTransform();
        $pdf->SetAlpha(1);

        // ── Footer ───────────────────────────────────────────
        $pdf->SetXY(0, 88);
        $pdf->SetFont('helvetica', 'I', 7);
        $pdf->SetTextColor(80, 100, 140);
        $pdf->Cell(210, 5, 'EventHub Pro — MVP Examen PHP · ENSA Marrakech · Université Cadi Ayyad', 0, 0, 'C');

        // ── Sauvegarde ───────────────────────────────────────
        $dir = dirname(__DIR__, 2) . '/public/tickets/';
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        $path = $dir . 'ticket_' . $ref . '.pdf';
        $pdf->Output($path, 'F');

        return $path;
    }

    // ── Rapport organisateur ─────────────────────────────────

    /**
     * Génère le rapport multi-pages pour l'organisateur.
     * Page 1 : Résumé exécutif
     * Page 2 : Liste des inscrits (tableau paginé)
     * Page 3 : Graphique en barres (inscriptions par jour, PHP pur)
     */
    public function generateReport(int $eventId): ?string
    {
        $event = $this->eventModel->findById($eventId);
        if (!$event) {
            return null;
        }
        $registrations = $this->regModel->findByEvent($eventId);
        $byDay         = $this->eventModel->getRegistrationsByDay($eventId);

        $pdf = new CustomTCPDF('P', 'mm', 'A4', true, 'UTF-8');
        $pdf->SetCreator('EventHub Pro MVC');
        $pdf->SetAuthor('EventHub Pro');
        $pdf->SetTitle('Rapport — ' . $event['title']);
        $pdf->setPrintHeader(false);

        // Pied de page avec numérotation
        $pdf->setFooterCallback(function ($pdf) use ($event) {
            $pdf->SetY(-15);
            $pdf->SetFont('helvetica', 'I', 8);
            $pdf->SetTextColor(150, 150, 150);
            $pdf->Cell(0, 10,
                'EventHub Pro · Rapport généré le ' . date('d/m/Y à H:i') .
                ' · Page ' . $pdf->getAliasNumPage() . '/' . $pdf->getAliasNbPages(),
                0, 0, 'C'
            );
        });
        $pdf->SetMargins(20, 20, 20);
        $pdf->SetFooterMargin(10);
        $pdf->SetAutoPageBreak(true, 25);

        // ─────────────────────────────────────────────────────
        //  PAGE 1 — Résumé exécutif
        // ─────────────────────────────────────────────────────
        $pdf->AddPage();
        [$r, $g, $b] = $this->hexToRgb($event['color']);

        // Bandeau titre
        $pdf->SetFillColor($r, $g, $b);
        $pdf->Rect(0, 0, 210, 40, 'F');
        $pdf->SetXY(20, 10);
        $pdf->SetFont('helvetica', 'B', 20);
        $pdf->SetTextColor(255, 255, 255);
        $pdf->Cell(0, 10, 'RAPPORT ORGANISATEUR', 0, 1);
        $pdf->SetXY(20, 22);
        $pdf->SetFont('helvetica', '', 12);
        $pdf->Cell(0, 8, $event['title'], 0, 1);

        $pdf->SetY(50);
        $pdf->SetTextColor(30, 30, 30);

        $pct        = $event['capacity'] > 0
            ? round($event['registered'] / $event['capacity'] * 100)
            : 0;
        $dateStr    = date('d/m/Y à H:i', strtotime($event['date']));
        $genDate    = date('d/m/Y à H:i');

        $rows = [
            ['Événement',         $event['title']],
            ['Date',              $dateStr],
            ['Lieu',              $event['location']],
            ['Catégorie',         strtoupper($event['category'])],
            ['Capacité',          $event['capacity'] . ' places'],
            ['Inscrits',          $event['registered'] . ' personnes'],
            ['Taux de remplissage', $pct . '%'],
            ['Rapport généré le', $genDate],
        ];

        foreach ($rows as [$label, $value]) {
            $pdf->SetFont('helvetica', 'B', 10);
            $pdf->Cell(70, 9, $label . ' :', 0, 0);
            $pdf->SetFont('helvetica', '', 10);
            $pdf->Cell(0, 9, $value, 0, 1);
        }

        // Jauge de remplissage
        $pdf->SetY($pdf->GetY() + 8);
        $pdf->SetFont('helvetica', 'B', 10);
        $pdf->Cell(0, 6, 'Taux de remplissage :', 0, 1);
        $pdf->SetY($pdf->GetY() + 2);
        $pdf->SetFillColor(230, 230, 230);
        $pdf->Rect(20, $pdf->GetY(), 170, 8, 'F');
        $fillW = min(170, (int)(170 * $pct / 100));
        $pct >= 80
            ? $pdf->SetFillColor(220, 38, 38)
            : $pdf->SetFillColor($r, $g, $b);
        $pdf->Rect(20, $pdf->GetY(), $fillW, 8, 'F');
        $pdf->SetXY(20, $pdf->GetY());
        $pdf->SetFont('helvetica', 'B', 8);
        $pdf->SetTextColor(255, 255, 255);
        $pdf->Cell($fillW, 8, $pct . '%', 0, 1, 'C');
        $pdf->SetTextColor(30, 30, 30);

        // ─────────────────────────────────────────────────────
        //  PAGE 2 — Liste des inscrits
        // ─────────────────────────────────────────────────────
        $pdf->AddPage();
        $pdf->SetFont('helvetica', 'B', 16);
        $pdf->SetTextColor(30, 30, 30);
        $pdf->Cell(0, 10, 'Liste des inscrits', 0, 1);
        $pdf->SetFont('helvetica', '', 9);
        $pdf->SetTextColor(100, 100, 100);
        $pdf->Cell(0, 6, count($registrations) . ' participant(s) — triés par nom alphabétique', 0, 1);
        $pdf->SetY($pdf->GetY() + 4);

        // En-tête du tableau
        $pdf->SetFillColor($r, $g, $b);
        $pdf->SetTextColor(255, 255, 255);
        $pdf->SetFont('helvetica', 'B', 9);
        $pdf->Cell(10,  8, '#',            1, 0, 'C', true);
        $pdf->Cell(60,  8, 'Nom',          1, 0, 'L', true);
        $pdf->Cell(80,  8, 'Email',        1, 0, 'L', true);
        $pdf->Cell(40,  8, "Date d'inscr.", 1, 1, 'C', true);

        $pdf->SetTextColor(30, 30, 30);
        $pdf->SetFont('helvetica', '', 8);
        foreach ($registrations as $i => $reg) {
            $fill = $i % 2 === 0;
            $pdf->SetFillColor(245, 247, 250);
            $pdf->Cell(10,  7, $i + 1,
                1, 0, 'C', $fill);
            $pdf->Cell(60,  7, $reg['name'],
                1, 0, 'L', $fill);
            $pdf->Cell(80,  7, $reg['email'],
                1, 0, 'L', $fill);
            $pdf->Cell(40,  7,
                date('d/m/Y H:i', strtotime($reg['created_at'])),
                1, 1, 'C', $fill);
        }

        // ─────────────────────────────────────────────────────
        //  PAGE 3 — Graphique en barres (PHP pur, sans JS)
        //  Primitives TCPDF : Rect, Line, SetFillColor, Cell
        // ─────────────────────────────────────────────────────
        $pdf->AddPage();
        $pdf->SetFont('helvetica', 'B', 14);
        $pdf->SetTextColor(30, 30, 30);
        $pdf->Cell(0, 10, 'Inscriptions par jour', 0, 1);
        $pdf->SetFont('helvetica', '', 9);
        $pdf->SetTextColor(100, 100, 100);
        $pdf->Cell(0, 6, 'Évolution quotidienne des nouvelles inscriptions', 0, 1);

        if (empty($byDay)) {
            $pdf->SetY($pdf->GetY() + 10);
            $pdf->SetFont('helvetica', 'I', 10);
            $pdf->Cell(0, 8, 'Aucune donnée disponible.', 0, 1, 'C');
        } else {
            // Paramètres du graphique
            $chartX   = 25;    // Origine X
            $chartY   = 80;    // Origine Y (bas du graphique)
            $chartW   = 160;   // Largeur totale
            $chartH   = 80;    // Hauteur max des barres
            $maxVal   = max(array_column($byDay, 'count'));
            $barCount = count($byDay);
            $barW     = min(20, ($chartW / $barCount) - 4);
            $gap      = ($chartW - $barW * $barCount) / ($barCount + 1);

            // Axes
            $pdf->SetDrawColor(180, 180, 180);
            $pdf->Line($chartX, $chartY - $chartH - 5, $chartX, $chartY);         // Axe Y
            $pdf->Line($chartX, $chartY, $chartX + $chartW + 5, $chartY);         // Axe X

            // Graduation axe Y (5 niveaux)
            $pdf->SetFont('helvetica', '', 7);
            $pdf->SetTextColor(120, 120, 120);
            for ($i = 1; $i <= 5; $i++) {
                $yVal    = round($maxVal * $i / 5);
                $yPixel  = $chartY - ($chartH * $i / 5);
                // Ligne de grille
                $pdf->SetDrawColor(220, 220, 220);
                $pdf->Line($chartX, $yPixel, $chartX + $chartW, $yPixel);
                // Label
                $pdf->SetXY($chartX - 15, $yPixel - 3);
                $pdf->Cell(13, 6, $yVal, 0, 0, 'R');
            }

            // Barres
            $pdf->SetFillColor($r, $g, $b);
            foreach ($byDay as $i => $row) {
                $barH   = $maxVal > 0 ? ($row['count'] / $maxVal) * $chartH : 0;
                $x      = $chartX + $gap + $i * ($barW + $gap);
                $y      = $chartY - $barH;

                // Barre principale
                $pdf->Rect($x, $y, $barW, $barH, 'F');

                // Valeur au-dessus
                $pdf->SetFont('helvetica', 'B', 7);
                $pdf->SetTextColor(30, 30, 30);
                $pdf->SetXY($x - 2, $y - 7);
                $pdf->Cell($barW + 4, 6, $row['count'], 0, 0, 'C');

                // Label date en dessous (formaté court)
                $pdf->SetFont('helvetica', '', 6);
                $pdf->SetTextColor(100, 100, 100);
                $label = date('d/m', strtotime($row['day']));
                $pdf->SetXY($x - 2, $chartY + 2);
                $pdf->Cell($barW + 4, 6, $label, 0, 0, 'C');
            }

            // Titre axe X
            $pdf->SetXY($chartX, $chartY + 12);
            $pdf->SetFont('helvetica', 'I', 8);
            $pdf->SetTextColor(100, 100, 100);
            $pdf->Cell($chartW, 6, 'Jours', 0, 0, 'C');
        }

        // ── Sauvegarde ───────────────────────────────────────
        $dir = dirname(__DIR__, 2) . '/public/pdf/samples/';
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        $path = $dir . 'report_' . $eventId . '.pdf';
        $pdf->Output($path, 'F');

        return $path;
    }

    // ── Utilitaire ───────────────────────────────────────────

    /** Convertit un code couleur hexadécimal en tableau [R, G, B] */
    private function hexToRgb(string $hex): array
    {
        $hex = ltrim($hex, '#');
        return [
            hexdec(substr($hex, 0, 2)),
            hexdec(substr($hex, 2, 2)),
            hexdec(substr($hex, 4, 2)),
        ];
    }
}
