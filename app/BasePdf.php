<?php

declare(strict_types=1);

namespace Legends;

/**
 * Shared Legends Global PDF "furniture": branded header/footer, section
 * bars, labelled field rows, text blocks, the attachments list and the
 * signature block — plus the UTF-8 → cp1252 bridge FPDF needs.
 *
 * Concrete builders (PdfBuilder for onboarding, CertPdfBuilder for the
 * staff certification update) provide the document title/sub-line and
 * their own render() layout.
 */
abstract class BasePdf extends \FPDF
{
    // Brand palette
    protected const INK      = [17, 17, 17];
    protected const GREY     = [120, 120, 120];
    protected const BAR_BG   = [222, 222, 222];
    protected const RULE     = [200, 200, 200];
    protected const BOX_BG   = [247, 247, 247];

    protected float $usableW;

    public function __construct(
        protected array $data,
        protected array $files,
        protected ?string $signaturePath,
        protected array $meta
    ) {
        parent::__construct('P', 'mm', 'Letter');
        $this->SetMargins(14, 30, 14);
        $this->SetAutoPageBreak(true, 16);
        $this->AliasNbPages();
        $this->usableW = $this->GetPageWidth() - 28;
    }

    /** Large right-aligned heading in the page header. */
    abstract protected function docTitle(): string;

    /** Small grey line under the header rule (left side). */
    abstract protected function docSubLine(): string;

    // ================================================================== //
    //  Page furniture
    // ================================================================== //
    public function Header(): void
    {
        // Logo ring
        $cx = 19.5;
        $cy = 16;
        $this->SetDrawColor(...self::INK);
        $this->SetFillColor(...self::INK);
        $this->Ellipse($cx, $cy, 5.4, 5.4, 'F');
        $this->SetFillColor(255, 255, 255);
        $this->Ellipse($cx, $cy, 3.1, 3.1, 'F');
        $this->SetFillColor(...self::INK);
        $this->Ellipse($cx + 3.4, $cy - 3.4, 1.2, 1.2, 'F'); // little accent dot

        // Wordmark
        $this->SetXY(27, 11);
        $this->SetTextColor(...self::INK);
        $this->SetFont('Helvetica', 'B', 12);
        $this->Cell(0, 5, 'LEGENDS', 0, 2);
        $this->SetFont('Helvetica', '', 7);
        $this->Cell(0, 4, 'G L O B A L', 0, 0);

        // Title
        $this->SetXY(14, 10);
        $this->SetFont('Helvetica', 'B', 20);
        $this->Cell($this->usableW, 12, $this->docTitle(), 0, 0, 'R');

        // Sub line
        $this->SetXY(14, 22.5);
        $this->SetFont('Helvetica', '', 8);
        $this->SetTextColor(...self::GREY);
        $ref = (string) ($this->meta['reference'] ?? '');
        $ts  = (string) ($this->meta['timestamp'] ?? '');
        $this->Cell($this->usableW, 4, $this->docSubLine(), 0, 0, 'L');
        $this->Cell(0, 4, trim("Ref {$ref}   {$ts}"), 0, 0, 'R');

        $this->SetDrawColor(...self::INK);
        $this->SetLineWidth(0.5);
        $this->Line(14, 27, 14 + $this->usableW, 27);
        $this->SetLineWidth(0.2);
        $this->SetTextColor(...self::INK);
        $this->SetY(31);
    }

    public function Footer(): void
    {
        $this->SetY(-13);
        $this->SetFont('Helvetica', '', 7.5);
        $this->SetTextColor(...self::GREY);
        $this->Cell($this->usableW / 2, 5, 'Legends Global – Confidential employee record', 0, 0, 'L');
        $this->Cell($this->usableW / 2, 5, 'Page ' . $this->PageNo() . ' of {nb}', 0, 0, 'R');
        $this->SetTextColor(...self::INK);
    }

    // ================================================================== //
    //  Layout helpers
    // ================================================================== //
    protected function sectionBar(string $title): void
    {
        $this->ensure(11);
        $this->Ln(1.5);
        $y = $this->GetY();
        $this->SetFillColor(...self::BAR_BG);
        $this->Rect(14, $y, $this->usableW, 6.4, 'F');
        $this->SetXY(16, $y + 0.4);
        $this->SetFont('Helvetica', 'B', 9.5);
        $this->SetTextColor(...self::INK);
        $this->Cell($this->usableW - 4, 5.6, $title, 0, 0, 'L');
        $this->SetY($y + 6.4 + 2);
    }

    protected function subLabel(string $text): void
    {
        $this->ensure(7);
        $this->SetFont('Helvetica', 'B', 8.5);
        $this->SetTextColor(...self::INK);
        $this->Cell(0, 5, $text, 0, 1, 'L');
        $this->SetY($this->GetY() + 0.5);
    }

    /** Render a row of fields, splitting usable width by each cell's weight. */
    protected function row(array $cells, float $h = 10.0): void
    {
        $this->ensure($h);
        $y = $this->GetY();
        $totalWeight = 0.0;
        foreach ($cells as $c) {
            $totalWeight += (float) ($c['w'] ?? 1);
        }
        $x = 14.0;
        foreach ($cells as $c) {
            $w = $this->usableW * (((float) ($c['w'] ?? 1)) / $totalWeight);
            $this->fieldAt($x, $y, $w - 5, (string) $c['label'], (string) $c['value']);
            $x += $w;
        }
        $this->SetY($y + $h);
    }

    protected function fieldAt(float $x, float $y, float $w, string $label, string $value): void
    {
        $this->SetXY($x, $y);
        $this->SetFont('Helvetica', '', 6.5);
        $this->SetTextColor(...self::GREY);
        $this->Cell($w, 3.2, strtoupper($label), 0, 0, 'L');

        $this->SetXY($x, $y + 3.4);
        $this->SetFont('Helvetica', '', 10);
        $this->SetTextColor(...self::INK);
        $this->Cell($w, 5, $this->fit($value, $w, 10), 0, 0, 'L');

        $this->SetDrawColor(...self::RULE);
        $this->Line($x, $y + 8.8, $x + $w, $y + 8.8);
        $this->SetDrawColor(...self::INK);
    }

    /** Full-width labelled block (for multi-line text). */
    protected function block(string $label, string $value): void
    {
        if ($value === '' || $value === '—') {
            $value = '—';
        }
        $this->SetFont('Helvetica', '', 10);
        $lines = max(1, $this->countLines($value, $this->usableW - 6, 10));
        $boxH  = 6 + $lines * 4.6;
        $this->ensure($boxH + 6);

        $this->SetFont('Helvetica', '', 6.5);
        $this->SetTextColor(...self::GREY);
        $this->Cell(0, 4, strtoupper($label), 0, 1, 'L');

        $y = $this->GetY();
        $this->SetFillColor(...self::BOX_BG);
        $this->SetDrawColor(...self::RULE);
        $this->Rect(14, $y, $this->usableW, $boxH, 'DF');
        $this->SetXY(17, $y + 2.5);
        $this->SetFont('Helvetica', '', 10);
        $this->SetTextColor(...self::INK);
        $this->MultiCell($this->usableW - 6, 4.6, $value, 0, 'L');
        $this->SetDrawColor(...self::INK);
        $this->SetY($y + $boxH + 2.5);
    }

    protected function paragraph(string $text): void
    {
        $this->SetFont('Helvetica', '', 8.5);
        $this->SetTextColor(...self::GREY);
        $this->MultiCell($this->usableW, 4.2, $text, 0, 'L');
        $this->SetTextColor(...self::INK);
        $this->Ln(1.5);
    }

    protected function attachmentsList(): void
    {
        if ($this->files === []) {
            $this->paragraph('No documents were attached.');
            return;
        }
        $this->SetFont('Helvetica', '', 9.5);
        foreach ($this->files as $f) {
            $this->ensure(5.5);
            $line = sprintf(
                '•  %s  —  %s (%s)',
                $f['label'],
                strtoupper($f['ext']),
                Support::bytesHuman((int) $f['size'])
            );
            $this->SetTextColor(...self::INK);
            $this->Cell(0, 5, $line, 0, 1, 'L');
        }
        $this->Ln(1);
        $this->SetFont('Helvetica', 'I', 8);
        $this->SetTextColor(...self::GREY);
        $this->MultiCell($this->usableW, 4, 'The listed documents are included as separate files inside this encrypted package.', 0, 'L');
        $this->SetTextColor(...self::INK);
    }

    protected function signatureBlock(): void
    {
        $this->ensure(26);
        $y = $this->GetY() + 2;
        $this->SetFont('Helvetica', '', 6.5);
        $this->SetTextColor(...self::GREY);
        $this->SetXY(14, $y);
        $this->Cell(0, 3.2, 'SIGNATURE', 0, 1, 'L');
        $y += 3.6;
        if ($this->signaturePath && is_file($this->signaturePath)) {
            $info = @getimagesize($this->signaturePath);
            $w = 60;
            $h = 20;
            if ($info && $info[0] > 0) {
                $h = min(20, $w * ($info[1] / $info[0]));
            }
            $this->Image($this->signaturePath, 14, $y, $w, 0, 'PNG');
            $this->SetY($y + $h + 1);
        }
        $this->SetDrawColor(...self::INK);
        $this->Line(14, $this->GetY(), 14 + 70, $this->GetY());
        $this->SetY($this->GetY() + 1);
        $this->SetFont('Helvetica', '', 8);
        $this->SetTextColor(...self::GREY);
        $this->Cell(0, 4, $this->disp('employee_name') . '   ·   ' . $this->disp('signature_date'), 0, 1, 'L');
        $this->SetTextColor(...self::INK);
    }

    protected function embedImage(string $path, float $w): void
    {
        if (!is_file($path)) {
            return;
        }
        $info = @getimagesize($path);
        $h = $info && $info[0] > 0 ? $w * ($info[1] / $info[0]) : $w;
        $this->ensure($h + 4);
        $type = ($info && ($info[2] ?? 0) === IMAGETYPE_PNG) ? 'PNG' : 'JPG';
        $this->Image($path, 14, $this->GetY(), $w, 0, $type);
        $this->SetY($this->GetY() + $h + 3);
    }

    // ================================================================== //
    //  UTF-8 → Windows-1252 bridge (FPDF core fonts are cp1252)
    // ================================================================== //
    protected function tx(string $s): string
    {
        if (function_exists('iconv')) {
            $out = @iconv('UTF-8', 'Windows-1252//TRANSLIT', $s);
            if ($out !== false) {
                return $out;
            }
        }
        if (function_exists('mb_convert_encoding')) {
            $out = @mb_convert_encoding($s, 'Windows-1252', 'UTF-8');
            if ($out !== false) {
                return $out;
            }
        }
        return $s;
    }

    // phpcs:disable
    function Cell($w, $h = 0, $txt = '', $border = 0, $ln = 0, $align = '', $fill = false, $link = '')
    {
        parent::Cell($w, $h, $this->tx((string) $txt), $border, $ln, $align, $fill, $link);
    }

    function MultiCell($w, $h, $txt, $border = 0, $align = 'J', $fill = false)
    {
        parent::MultiCell($w, $h, $this->tx((string) $txt), $border, $align, $fill);
    }
    // phpcs:enable

    // ================================================================== //
    //  Value formatting
    // ================================================================== //
    protected function disp(string $key): string
    {
        $v = trim((string) ($this->data[$key] ?? ''));
        return $v === '' ? '—' : $v;
    }

    protected function yesNo(string $key): string
    {
        return ($this->data[$key] ?? '') === '1' ? 'Yes' : 'No';
    }

    /** Yes/No/— for a 'yesno' field. */
    protected function yn(string $key): string
    {
        $v = $this->data[$key] ?? '';
        return $v === 'yes' ? 'Yes' : ($v === 'no' ? 'No' : '—');
    }

    // Truncate a value to fit a cell width at a given font size.
    protected function fit(string $s, float $w, float $size): string
    {
        if ($s === '') {
            return '';
        }
        $this->SetFontSize($size);
        if ($this->GetStringWidth($this->tx($s)) <= $w) {
            return $s;
        }
        while ($s !== '' && $this->GetStringWidth($this->tx($s . '…')) > $w) {
            $s = mb_substr($s, 0, -1);
        }
        return $s . '…';
    }

    /**
     * Count how many lines FPDF's MultiCell will use for $text at width $w.
     * Mirrors FPDF's wrapping (break at last space, or force-break mid-token
     * when a single word is wider than the line) so the box is never
     * undersized by a long unbroken token.
     */
    protected function countLines(string $text, float $w, float $size): int
    {
        $this->SetFontSize($size);
        $total = 0;
        foreach (explode("\n", str_replace("\r", '', $text)) as $para) {
            $s = $this->tx($para); // Windows-1252, single-byte — safe to index
            $n = strlen($s);
            if ($n === 0) {
                $total++;
                continue;
            }
            $sep = -1;
            $i = 0;
            $j = 0;
            $len = 0.0;
            $lineCount = 1;
            while ($i < $n) {
                $c = $s[$i];
                if ($c === ' ') {
                    $sep = $i;
                }
                $len += $this->GetStringWidth($c);
                if ($len > $w) {
                    if ($sep === -1) {
                        if ($i === $j) {
                            $i++;
                        }
                    } else {
                        $i = $sep + 1;
                    }
                    $sep = -1;
                    $j = $i;
                    $len = 0.0;
                    $lineCount++;
                } else {
                    $i++;
                }
            }
            $total += $lineCount;
        }
        return max(1, $total);
    }

    protected function ensure(float $need): void
    {
        if ($this->GetY() + $need > $this->GetPageHeight() - 16) {
            $this->AddPage();
        }
    }

    // ================================================================== //
    //  FPDF ellipse/circle add-on (public-domain, Olivier Plathey)
    // ================================================================== //
    protected function Ellipse(float $x, float $y, float $rx, float $ry, string $style = 'D'): void
    {
        $op = match ($style) {
            'F' => 'f',
            'FD', 'DF' => 'B',
            default => 'S',
        };
        $lx = 4 / 3 * (M_SQRT2 - 1) * $rx;
        $ly = 4 / 3 * (M_SQRT2 - 1) * $ry;
        $k = $this->k;
        $h = $this->h;
        $this->_out(sprintf(
            '%.2F %.2F m %.2F %.2F %.2F %.2F %.2F %.2F c',
            ($x + $rx) * $k, ($h - $y) * $k,
            ($x + $rx) * $k, ($h - ($y - $ly)) * $k,
            ($x + $lx) * $k, ($h - ($y - $ry)) * $k,
            $x * $k, ($h - ($y - $ry)) * $k
        ));
        $this->_out(sprintf(
            '%.2F %.2F %.2F %.2F %.2F %.2F c',
            ($x - $lx) * $k, ($h - ($y - $ry)) * $k,
            ($x - $rx) * $k, ($h - ($y - $ly)) * $k,
            ($x - $rx) * $k, ($h - $y) * $k
        ));
        $this->_out(sprintf(
            '%.2F %.2F %.2F %.2F %.2F %.2F c',
            ($x - $rx) * $k, ($h - ($y + $ly)) * $k,
            ($x - $lx) * $k, ($h - ($y + $ry)) * $k,
            $x * $k, ($h - ($y + $ry)) * $k
        ));
        $this->_out(sprintf(
            '%.2F %.2F %.2F %.2F %.2F %.2F c %s',
            ($x + $lx) * $k, ($h - ($y + $ry)) * $k,
            ($x + $rx) * $k, ($h - ($y + $ly)) * $k,
            ($x + $rx) * $k, ($h - $y) * $k,
            $op
        ));
    }
}
