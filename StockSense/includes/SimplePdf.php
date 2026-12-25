<?php
// includes/SimplePdf.php - Lightweight Pure-PHP PDF 1.4 Generator for StockSense Bills & Reports

class StockSensePdf {
    private array $pages = [];
    private int $page = 0;
    private float $w;      // Page width in mm
    private float $h;      // Page height in mm
    private float $k = 72 / 25.4; // Points per mm
    private float $lMargin = 12.0;
    private float $tMargin = 12.0;
    private float $rMargin = 12.0;
    private float $bMargin = 14.0;
    private float $x = 12.0;
    private float $y = 12.0;

    private string $fontFamily = 'Helvetica';
    private string $fontStyle = '';
    private float $fontSizePt = 9.5;
    private string $currentFontKey = 'F1';

    private string $drawColor = '0.800 0.840 0.890 RG';
    private string $fillColor = '0.973 0.980 0.988 rg';
    private string $textColor = '0.059 0.090 0.165 rg';
    private float $lineWidthPt = 0.5;

    private string $footerBusiness = 'StockSense';
    private string $footerTitle = 'Document';
    private string $footerGenerated = '';
    private string $orientation = 'P';
    private string $format = 'A4';
    private bool $dense = false;

    /**
     * Approximate Helvetica character widths (1/1000 em) for accurate wrapping.
     */
    private static array $helvWidths = [
        32=>278,33=>278,34=>355,35=>556,36=>556,37=>889,38=>667,39=>191,40=>333,41=>333,42=>389,43=>584,44=>278,45=>333,46=>278,47=>278,
        48=>556,49=>556,50=>556,51=>556,52=>556,53=>556,54=>556,55=>556,56=>556,57=>556,58=>278,59=>278,60=>584,61=>584,62=>584,63=>556,
        64=>1015,65=>667,66=>667,67=>722,68=>722,69=>667,70=>611,71=>778,72=>722,73=>278,74=>500,75=>667,76=>556,77=>833,78=>722,79=>778,
        80=>667,81=>778,82=>722,83=>667,84=>611,85=>722,86=>667,87=>944,88=>667,89=>667,90=>611,91=>278,92=>278,93=>278,94=>469,95=>556,
        96=>333,97=>556,98=>556,99=>500,100=>556,101=>556,102=>278,103=>556,104=>556,105=>222,106=>222,107=>500,108=>222,109=>833,110=>556,111=>556,
        112=>556,113=>556,114=>333,115=>500,116=>278,117=>556,118=>500,119=>722,120=>500,121=>500,122=>500,123=>334,124=>260,125=>334,126=>584
    ];

    public function __construct(string $orientation = 'P', string $format = 'A4', bool $dense = false) {
        $this->orientation = strtoupper($orientation);
        $this->format = $format;
        $this->dense = $dense;
        $this->footerGenerated = date('d M Y, h:i A');

        if (strtoupper($format) === 'THERMAL80' || strtoupper($format) === '80MM') {
            $this->w = 80.0;
            $this->h = 297.0;
            $this->lMargin = 4.5;
            $this->rMargin = 4.5;
            $this->tMargin = 6.0;
            $this->bMargin = 8.0;
            $this->dense = true;
        } elseif (strtoupper($format) === 'LETTER') {
            $baseW = 215.9;
            $baseH = 279.4;
            $this->w = ($this->orientation === 'L') ? $baseH : $baseW;
            $this->h = ($this->orientation === 'L') ? $baseW : $baseH;
        } else {
            // A4
            $baseW = 210.0;
            $baseH = 297.0;
            $this->w = ($this->orientation === 'L') ? $baseH : $baseW;
            $this->h = ($this->orientation === 'L') ? $baseW : $baseH;
            if ($dense) {
                $this->lMargin = 9.0;
                $this->rMargin = 9.0;
                $this->tMargin = 9.0;
                $this->bMargin = 11.0;
            }
        }

        $this->x = $this->lMargin;
        $this->y = $this->tMargin;
    }

    public function isThermal(): bool {
        return $this->w <= 90.0;
    }

    public function isDense(): bool {
        return $this->dense;
    }

    public function getPageWidth(): float {
        return $this->w;
    }

    public function getPageHeight(): float {
        return $this->h;
    }

    public function getUsableWidth(): float {
        return $this->w - $this->lMargin - $this->rMargin;
    }

    public function getLeftMargin(): float {
        return $this->lMargin;
    }

    public function getY(): float {
        return $this->y;
    }

    public function setY(float $y): void {
        $this->y = $y;
        $this->x = $this->lMargin;
    }

    public function ln(float $h = 4.0): void {
        $this->y += $h;
        $this->x = $this->lMargin;
    }

    public function setFooterMeta(string $businessName, string $title): void {
        $this->footerBusiness = $businessName ?: 'StockSense';
        $this->footerTitle = $title ?: 'Document';
    }

    public function addPage(): void {
        $this->page++;
        $this->pages[$this->page] = '';
        $this->x = $this->lMargin;
        $this->y = $this->tMargin;
        $this->out(sprintf('%.2F w', $this->lineWidthPt));
    }

    public function checkPageBreak(float $neededHeight): bool {
        if ($this->page === 0) {
            $this->addPage();
            return true;
        }
        if ($this->y + $neededHeight > ($this->h - $this->bMargin)) {
            $this->addPage();
            return true;
        }
        return false;
    }

    public function setDrawColor(int $r, int $g, int $b): void {
        $this->drawColor = sprintf('%.3F %.3F %.3F RG', $r / 255, $g / 255, $b / 255);
        if ($this->page > 0) $this->out($this->drawColor);
    }

    public function setFillColor(int $r, int $g, int $b): void {
        $this->fillColor = sprintf('%.3F %.3F %.3F rg', $r / 255, $g / 255, $b / 255);
        if ($this->page > 0) $this->out($this->fillColor);
    }

    public function setTextColor(int $r, int $g, int $b): void {
        $this->textColor = sprintf('%.3F %.3F %.3F rg', $r / 255, $g / 255, $b / 255);
    }

    public function setLineWidthMm(float $mm): void {
        $this->lineWidthPt = $mm * $this->k;
        if ($this->page > 0) $this->out(sprintf('%.2F w', $this->lineWidthPt));
    }

    public function setFont(string $family = 'Helvetica', string $style = '', float $sizePt = 9.5): void {
        $this->fontFamily = $family;
        $this->fontStyle = strtoupper($style);
        $this->fontSizePt = $sizePt;

        if (strtolower($family) === 'courier') {
            $this->currentFontKey = 'F4';
        } elseif ($this->fontStyle === 'B') {
            $this->currentFontKey = 'F2';
        } elseif ($this->fontStyle === 'I') {
            $this->currentFontKey = 'F3';
        } else {
            $this->currentFontKey = 'F1';
        }
    }

    /**
     * Sanitize UTF-8 text cleanly for WinAnsi PDF Helvetica.
     */
    public static function cleanText(?string $text): string {
        if ($text === null || $text === '') return '';
        $text = str_replace(
            ['₹', '–', '—', '•', '“', '”', '‘', '’', "\r\n", "\r"],
            ['Rs. ', '-', '-', '*', '"', '"', "'", "'", "\n", "\n"],
            $text
        );
        // Collapse double space after Rs. if currency already had space
        $text = str_replace('Rs.  ', 'Rs. ', $text);
        if (function_exists('iconv')) {
            $converted = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $text);
            if ($converted !== false) {
                $text = $converted;
            }
        }
        return $text;
    }

    private function pdfEscape(string $str): string {
        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $str);
    }

    public function getStringWidth(string $text): float {
        $text = self::cleanText($text);
        $wUnits = 0;
        $len = strlen($text);
        $isBold = ($this->fontStyle === 'B');
        $isMono = (strtolower($this->fontFamily) === 'courier');

        for ($i = 0; $i < $len; $i++) {
            $ord = ord($text[$i]);
            if ($isMono) {
                $wUnits += 600;
            } else {
                $cw = self::$helvWidths[$ord] ?? 556;
                if ($isBold && $ord > 32) {
                    $cw = (int)($cw * 1.06);
                }
                $wUnits += $cw;
            }
        }
        return ($wUnits / 1000.0) * ($this->fontSizePt / $this->k);
    }

    /**
     * Wrap text cleanly to fit inside given mm width.
     */
    public function wrapText(?string $text, float $maxWidthMm): array {
        $text = self::cleanText($text);
        if ($text === '') return [''];
        $maxW = max(2.0, $maxWidthMm);
        $paragraphs = explode("\n", $text);
        $lines = [];

        foreach ($paragraphs as $para) {
            $para = trim($para);
            if ($para === '') {
                $lines[] = '';
                continue;
            }
            $words = preg_split('/\s+/', $para);
            $currentLine = '';

            foreach ($words as $word) {
                $test = ($currentLine === '') ? $word : $currentLine . ' ' . $word;
                if ($this->getStringWidth($test) <= $maxW) {
                    $currentLine = $test;
                } else {
                    if ($currentLine !== '') {
                        $lines[] = $currentLine;
                        $currentLine = '';
                    }
                    // Break ultra-long tokens (like SKUs/URLs) character-by-character if needed
                    if ($this->getStringWidth($word) > $maxW) {
                        $chunk = '';
                        $wLen = strlen($word);
                        for ($i = 0; $i < $wLen; $i++) {
                            $ch = $word[$i];
                            if ($this->getStringWidth($chunk . $ch) <= $maxW) {
                                $chunk .= $ch;
                            } else {
                                if ($chunk !== '') $lines[] = $chunk;
                                $chunk = $ch;
                            }
                        }
                        $currentLine = $chunk;
                    } else {
                        $currentLine = $word;
                    }
                }
            }
            if ($currentLine !== '') {
                $lines[] = $currentLine;
            }
        }
        return !empty($lines) ? $lines : [''];
    }

    public function rect(float $x, float $y, float $w, float $h, string $style = 'D'): void {
        if ($this->page === 0) $this->addPage();
        $op = match (strtoupper($style)) {
            'F' => 'f',
            'FD', 'DF' => 'B',
            default => 'S'
        };
        if (str_contains(strtoupper($style), 'F')) {
            $this->out($this->fillColor);
        }
        if ($op === 'S' || $op === 'B') {
            $this->out($this->drawColor);
        }
        $this->out(sprintf(
            '%.2F %.2F %.2F %.2F re %s',
            $x * $this->k,
            ($this->h - $y) * $this->k,
            $w * $this->k,
            -$h * $this->k,
            $op
        ));
    }

    public function line(float $x1, float $y1, float $x2, float $y2): void {
        if ($this->page === 0) $this->addPage();
        $this->out($this->drawColor);
        $this->out(sprintf(
            '%.2F %.2F m %.2F %.2F l S',
            $x1 * $this->k,
            ($this->h - $y1) * $this->k,
            $x2 * $this->k,
            ($this->h - $y2) * $this->k
        ));
    }

    public function textAt(float $x, float $yBaselineMm, ?string $text): void {
        if ($this->page === 0) $this->addPage();
        $clean = str_replace("\n", ' ', self::cleanText($text));
        if ($clean === '') return;
        $this->out(sprintf(
            'BT /%s %.2F Tf %s %.2F %.2F Td (%s) Tj ET',
            $this->currentFontKey,
            $this->fontSizePt,
            $this->textColor,
            $x * $this->k,
            ($this->h - $yBaselineMm) * $this->k,
            $this->pdfEscape($clean)
        ));
    }

    public function cell(float $x, float $y, float $w, float $h, ?string $text, string $align = 'L', bool $fill = false, bool $border = false): void {
        if ($fill || $border) {
            $this->rect($x, $y, $w, $h, ($fill && $border) ? 'FD' : ($fill ? 'F' : 'D'));
        }
        $clean = str_replace("\n", ' ', self::cleanText($text));
        if ($clean === '') return;

        $padX = $this->isThermal() ? 1.0 : 2.0;
        $textW = $this->getStringWidth($clean);
        $tx = $x + $padX;
        if ($align === 'R') {
            $tx = max($x + $padX, $x + $w - $padX - $textW);
        } elseif ($align === 'C') {
            $tx = max($x + $padX, $x + ($w - $textW) / 2.0);
        }

        $fontH = $this->fontSizePt / $this->k;
        $baselineY = $y + ($h / 2.0) + ($fontH * 0.34);
        $this->textAt($tx, $baselineY, $clean);
    }

    public function multiCellBlock(float $x, float $y, float $w, float $lineH, ?string $text, string $align = 'L', bool $fill = false, bool $border = false, float $padY = 1.5): float {
        $padX = $this->isThermal() ? 1.0 : 2.0;
        $lines = $this->wrapText($text, max(4.0, $w - 2 * $padX));
        $totalH = max($lineH + 2 * $padY, count($lines) * $lineH + 2 * $padY);

        if ($fill || $border) {
            $this->rect($x, $y, $w, $totalH, ($fill && $border) ? 'FD' : ($fill ? 'F' : 'D'));
        }

        $fontH = $this->fontSizePt / $this->k;
        foreach ($lines as $idx => $lineText) {
            $lineW = $this->getStringWidth($lineText);
            $tx = $x + $padX;
            if ($align === 'R') {
                $tx = max($x + $padX, $x + $w - $padX - $lineW);
            } elseif ($align === 'C') {
                $tx = max($x + $padX, $x + ($w - $lineW) / 2.0);
            }
            $baselineY = $y + $padY + ($idx * $lineH) + ($lineH / 2.0) + ($fontH * 0.32);
            $this->textAt($tx, $baselineY, $lineText);
        }
        return $totalH;
    }

    /**
     * Draw store letterhead & document header block.
     */
    public function drawDocumentHeader(array $business, string $docTitle, string $docSubtitle, array $metaLines = []): void {
        if ($this->page === 0) $this->addPage();

        $usableW = $this->getUsableWidth();
        $x = $this->lMargin;
        $yStart = $this->y;

        $storeName = $business['name'] ?? APP_NAME;
        $storeDetails = [];
        if (!empty($business['owner_name'])) $storeDetails[] = 'Proprietor: ' . $business['owner_name'];
        if (!empty($business['address'])) $storeDetails[] = $business['address'];
        if (!empty($business['phone'])) $storeDetails[] = 'Phone: ' . $business['phone'];
        if (!empty($business['gstin'])) $storeDetails[] = 'GSTIN: ' . $business['gstin'];

        if ($this->isThermal()) {
            // Centered single-column receipt header for 80mm thermal paper
            $this->setFont('Helvetica', 'B', 11);
            $this->setTextColor(15, 23, 42);
            $h1 = $this->multiCellBlock($x, $this->y, $usableW, 4.2, $storeName, 'C', false, false, 0.5);
            $this->y += $h1;

            if (!empty($storeDetails)) {
                $this->setFont('Helvetica', '', 7.2);
                $this->setTextColor(71, 85, 105);
                $h2 = $this->multiCellBlock($x, $this->y, $usableW, 3.2, implode("\n", $storeDetails), 'C', false, false, 0.5);
                $this->y += $h2;
            }

            $this->setDrawColor(180, 190, 205);
            $this->line($x, $this->y + 1, $x + $usableW, $this->y + 1);
            $this->y += 2.5;

            $this->setFont('Helvetica', 'B', 10);
            $this->setTextColor(37, 99, 235);
            $h3 = $this->multiCellBlock($x, $this->y, $usableW, 4.0, $docTitle, 'C', false, false, 0.5);
            $this->y += $h3;

            if ($docSubtitle) {
                $this->setFont('Helvetica', '', 7.2);
                $this->setTextColor(100, 116, 139);
                $h4 = $this->multiCellBlock($x, $this->y, $usableW, 3.2, $docSubtitle, 'C', false, false, 0.2);
                $this->y += $h4;
            }

            if (!empty($metaLines)) {
                $this->setFont('Helvetica', '', 7.5);
                $this->setTextColor(15, 23, 42);
                $h5 = $this->multiCellBlock($x, $this->y, $usableW, 3.4, implode("\n", $metaLines), 'C', false, false, 0.5);
                $this->y += $h5;
            }

            $this->line($x, $this->y + 1, $x + $usableW, $this->y + 1);
            $this->y += 3.5;
            return;
        }

        // Standard A4 / Letter 2-column letterhead
        $leftW = $usableW * 0.56;
        $rightW = $usableW - $leftW;

        $this->setFont('Helvetica', 'B', $this->dense ? 13 : 15);
        $this->setTextColor(37, 99, 235);
        $leftH1 = $this->multiCellBlock($x, $yStart, $leftW, 5.5, $storeName, 'L', false, false, 0.5);

        $this->setFont('Helvetica', '', $this->dense ? 7.8 : 8.5);
        $this->setTextColor(71, 85, 105);
        $leftH2 = 0;
        if (!empty($storeDetails)) {
            $leftH2 = $this->multiCellBlock($x, $yStart + $leftH1, $leftW, 3.8, implode("\n", $storeDetails), 'L', false, false, 0.5);
        }

        // Right side: Doc Title + Meta
        $this->setFont('Helvetica', 'B', $this->dense ? 14 : 16);
        $this->setTextColor(15, 23, 42);
        $rightH1 = $this->multiCellBlock($x + $leftW, $yStart, $rightW, 5.8, $docTitle, 'R', false, false, 0.5);

        $rightH2 = 0;
        if ($docSubtitle) {
            $this->setFont('Helvetica', 'B', 7.5);
            $this->setTextColor(100, 116, 139);
            $rightH2 = $this->multiCellBlock($x + $leftW, $yStart + $rightH1, $rightW, 3.5, strtoupper($docSubtitle), 'R', false, false, 0.3);
        }

        $rightH3 = 0;
        if (!empty($metaLines)) {
            $this->setFont('Helvetica', '', $this->dense ? 8.0 : 8.8);
            $this->setTextColor(30, 41, 59);
            $rightH3 = $this->multiCellBlock($x + $leftW, $yStart + $rightH1 + $rightH2 + 1.0, $rightW, 4.0, implode("\n", $metaLines), 'R', false, false, 0.3);
        }

        $blockH = max($leftH1 + $leftH2, $rightH1 + $rightH2 + $rightH3 + 1.0);
        $this->y = $yStart + $blockH + 2.5;

        // Horizontal rule
        $this->setDrawColor(203, 213, 225);
        $this->setLineWidthMm(0.4);
        $this->line($x, $this->y, $x + $usableW, $this->y);
        $this->setLineWidthMm(0.2);
        $this->y += 4.5;
    }

    /**
     * Draw side-by-side Party / Status boxes (auto-stacks on thermal).
     */
    public function drawTwoColumnBoxes(string $leftTitle, array $leftLines, string $rightTitle, array $rightLines): void {
        $usableW = $this->getUsableWidth();
        $x = $this->lMargin;
        $lineH = $this->isThermal() ? 3.5 : ($this->dense ? 3.8 : 4.2);

        if ($this->isThermal()) {
            $this->setFillColor(248, 250, 252);
            $this->setDrawColor(226, 232, 240);
            $bodyLeft = $leftTitle . "\n" . implode("\n", $leftLines);
            $this->setFont('Helvetica', '', 7.5);
            $this->setTextColor(15, 23, 42);
            $h1 = $this->multiCellBlock($x, $this->y, $usableW, $lineH, $bodyLeft, 'L', true, true, 1.5);
            $this->y += $h1 + 2.0;

            if (!empty($rightLines)) {
                $bodyRight = $rightTitle . "\n" . implode("\n", $rightLines);
                $h2 = $this->multiCellBlock($x, $this->y, $usableW, $lineH, $bodyRight, 'L', true, true, 1.5);
                $this->y += $h2 + 3.0;
            }
            return;
        }

        $gap = 4.0;
        $colW = ($usableW - $gap) / 2.0;
        $this->setFont('Helvetica', '', $this->dense ? 8.0 : 8.5);

        // Pre-measure heights
        $leftText = implode("\n", array_filter($leftLines, fn($v) => $v !== null && $v !== ''));
        $rightText = implode("\n", array_filter($rightLines, fn($v) => $v !== null && $v !== ''));
        $leftWrap = $this->wrapText($leftText, $colW - 6);
        $rightWrap = $this->wrapText($rightText, $colW - 6);
        $boxH = max(
            12.0,
            6.5 + max(count($leftWrap), count($rightWrap)) * $lineH + 3.0
        );

        $this->checkPageBreak($boxH + 4.0);
        $y0 = $this->y;

        // Draw background boxes
        $this->setFillColor(248, 250, 252);
        $this->setDrawColor(226, 232, 240);
        $this->rect($x, $y0, $colW, $boxH, 'FD');
        $this->rect($x + $colW + $gap, $y0, $colW, $boxH, 'FD');

        // Titles
        $this->setFont('Helvetica', 'B', 7.5);
        $this->setTextColor(100, 116, 139);
        $this->cell($x + 1.5, $y0 + 1.5, $colW - 3, 4.5, strtoupper($leftTitle), 'L');
        $this->cell($x + $colW + $gap + 1.5, $y0 + 1.5, $colW - 3, 4.5, strtoupper($rightTitle), 'R');

        // Bodies
        $this->setFont('Helvetica', '', $this->dense ? 8.0 : 8.6);
        $this->setTextColor(15, 23, 42);
        $this->multiCellBlock($x + 1.5, $y0 + 6.0, $colW - 3, $lineH, $leftText, 'L', false, false, 0.5);
        $this->multiCellBlock($x + $colW + $gap + 1.5, $y0 + 6.0, $colW - 3, $lineH, $rightText, 'R', false, false, 0.5);

        $this->y = $y0 + $boxH + 4.5;
    }

    /**
     * Draw KPI summary cards across usable width.
     * $kpis = [['label' => '...', 'value' => '...'], ...]
     */
    public function drawKpiStrip(array $kpis): void {
        if (empty($kpis)) return;
        $usableW = $this->getUsableWidth();
        $x = $this->lMargin;
        $count = count($kpis);

        if ($this->isThermal()) {
            $this->setFillColor(248, 250, 252);
            $this->setDrawColor(226, 232, 240);
            $lines = [];
            foreach ($kpis as $k) {
                $lines[] = $k['label'] . ': ' . $k['value'];
            }
            $this->setFont('Helvetica', 'B', 7.5);
            $this->setTextColor(15, 23, 42);
            $h = $this->multiCellBlock($x, $this->y, $usableW, 3.6, implode("\n", $lines), 'L', true, true, 1.5);
            $this->y += $h + 3.0;
            return;
        }

        $gap = 3.0;
        $boxW = ($usableW - ($gap * ($count - 1))) / $count;
        $boxH = $this->dense ? 12.5 : 14.5;
        $this->checkPageBreak($boxH + 3.0);
        $y0 = $this->y;

        foreach ($kpis as $idx => $kpi) {
            $bx = $x + $idx * ($boxW + $gap);
            $this->setFillColor(248, 250, 252);
            $this->setDrawColor(226, 232, 240);
            $this->rect($bx, $y0, $boxW, $boxH, 'FD');

            $this->setFont('Helvetica', 'B', 6.8);
            $this->setTextColor(100, 116, 139);
            $this->cell($bx + 1, $y0 + 1.5, $boxW - 2, 4.0, strtoupper($kpi['label']), 'L');

            $this->setFont('Helvetica', 'B', $this->dense ? 9.2 : 10.5);
            $this->setTextColor(15, 23, 42);
            $this->cell($bx + 1, $y0 + 5.8, $boxW - 2, 6.0, $kpi['value'], 'L');
        }

        $this->y = $y0 + $boxH + 4.5;
    }

    /**
     * Draw an auto-adjusting multi-page table with word wrapping and totals row.
     *
     * @param array $columns [['label'=>'Item', 'weight'=>40, 'align'=>'L'], ...]
     * @param array $rows    [['col0', 'col1', ...], ...]
     * @param array $options ['totalsRow'=>[...], 'emptyText'=>'...', 'fontSize'=>8.5]
     */
    public function drawTable(array $columns, array $rows, array $options = []): void {
        if (empty($columns)) return;

        $usableW = $this->getUsableWidth();
        $totalWeight = array_sum(array_map(fn($c) => (float)($c['weight'] ?? 10), $columns));
        if ($totalWeight <= 0) $totalWeight = count($columns) * 10;

        $colWidths = [];
        foreach ($columns as $i => $col) {
            $colWidths[$i] = ($usableW * ((float)($col['weight'] ?? 10))) / $totalWeight;
        }

        $baseFont = (float)($options['fontSize'] ?? ($this->isThermal() ? 6.8 : ($this->dense ? 7.6 : 8.4)));
        $lineH = $this->isThermal() ? 3.2 : ($this->dense ? 3.6 : 4.0);
        $padY = $this->isThermal() ? 1.2 : ($this->dense ? 1.5 : 1.9);
        $headerH = $this->isThermal() ? 6.0 : ($this->dense ? 7.0 : 8.0);
        $xStart = $this->lMargin;

        // Draw Table Header helper
        $drawHeader = function () use ($columns, $colWidths, $xStart, $headerH, $baseFont) {
            $y0 = $this->y;
            $this->setFillColor(30, 41, 59); // Dark Slate header
            $this->setDrawColor(30, 41, 59);
            $this->setTextColor(255, 255, 255);
            $this->setFont('Helvetica', 'B', max(6.5, $baseFont - 0.3));

            $cx = $xStart;
            foreach ($columns as $i => $col) {
                $w = $colWidths[$i];
                $this->cell($cx, $y0, $w, $headerH, $col['label'] ?? '', $col['align'] ?? 'L', true, true);
                $cx += $w;
            }
            $this->y = $y0 + $headerH;
        };

        $this->checkPageBreak($headerH + 10.0);
        $drawHeader();

        if (empty($rows)) {
            $emptyText = $options['emptyText'] ?? 'No records found.';
            $this->setFillColor(255, 255, 255);
            $this->setDrawColor(226, 232, 240);
            $this->setTextColor(100, 116, 139);
            $this->setFont('Helvetica', 'I', $baseFont);
            $h = $this->multiCellBlock($xStart, $this->y, $usableW, $lineH, $emptyText, 'C', true, true, 3.5);
            $this->y += $h + 3.0;
            return;
        }

        // Data Rows
        foreach ($rows as $rowIdx => $row) {
            $this->setFont('Helvetica', '', $baseFont);
            $padX = $this->isThermal() ? 1.0 : 2.0;

            // Measure max wrapped line count across all cells
            $maxLines = 1;
            $cellWrapped = [];
            foreach ($columns as $i => $col) {
                $val = isset($row[$i]) ? (string)$row[$i] : '';
                $wrapped = $this->wrapText($val, max(3.0, $colWidths[$i] - 2 * $padX));
                $cellWrapped[$i] = $wrapped;
                if (count($wrapped) > $maxLines) {
                    $maxLines = count($wrapped);
                }
            }
            $rowH = max($lineH + 2 * $padY, ($maxLines * $lineH) + 2 * $padY);

            // Auto page break + repeat header
            if ($this->checkPageBreak($rowH)) {
                $drawHeader();
            }

            $y0 = $this->y;
            $isAlt = ($rowIdx % 2 === 1);
            if ($isAlt) {
                $this->setFillColor(248, 250, 252);
            } else {
                $this->setFillColor(255, 255, 255);
            }
            $this->setDrawColor(226, 232, 240);
            $this->rect($xStart, $y0, $usableW, $rowH, 'FD');

            $cx = $xStart;
            $this->setFont('Helvetica', '', $baseFont);
            $this->setTextColor(15, 23, 42);
            $fontH = $baseFont / $this->k;

            foreach ($columns as $i => $col) {
                $w = $colWidths[$i];
                $align = $col['align'] ?? 'L';
                // Vertical separator line between columns
                if ($i > 0) {
                    $this->line($cx, $y0, $cx, $y0 + $rowH);
                }
                foreach ($cellWrapped[$i] as $lIdx => $lineTxt) {
                    $lineW = $this->getStringWidth($lineTxt);
                    $tx = $cx + $padX;
                    if ($align === 'R') {
                        $tx = max($cx + $padX, $cx + $w - $padX - $lineW);
                    } elseif ($align === 'C') {
                        $tx = max($cx + $padX, $cx + ($w - $lineW) / 2.0);
                    }
                    $baselineY = $y0 + $padY + ($lIdx * $lineH) + ($lineH / 2.0) + ($fontH * 0.32);
                    $this->textAt($tx, $baselineY, $lineTxt);
                }
                $cx += $w;
            }
            $this->y = $y0 + $rowH;
        }

        // Totals Row
        if (!empty($options['totalsRow'])) {
            $tRow = $options['totalsRow'];
            $tRowH = $headerH;
            if ($this->checkPageBreak($tRowH)) {
                $drawHeader();
            }
            $y0 = $this->y;
            $this->setFillColor(241, 245, 249);
            $this->setDrawColor(148, 163, 184);
            $this->setTextColor(15, 23, 42);
            $this->setFont('Helvetica', 'B', $baseFont);

            $cx = $xStart;
            foreach ($columns as $i => $col) {
                $w = $colWidths[$i];
                $val = isset($tRow[$i]) ? (string)$tRow[$i] : '';
                $this->cell($cx, $y0, $w, $tRowH, $val, $col['align'] ?? 'L', true, true);
                $cx += $w;
            }
            $this->y = $y0 + $tRowH;
        }

        $this->y += 4.0;
    }

    /**
     * Draw right-aligned Summary Totals Block.
     * $rows = [['label'=>'Subtotal', 'value'=>'Rs. 1,000.00', 'bold'=>false, 'highlight'=>false], ...]
     */
    public function drawSummaryBlock(array $rows): void {
        if (empty($rows)) return;
        $usableW = $this->getUsableWidth();
        $boxW = $this->isThermal() ? $usableW : min(88.0, $usableW * 0.48);
        $xBox = $this->lMargin + $usableW - $boxW;
        $rowH = $this->isThermal() ? 5.2 : 6.2;
        $totalH = count($rows) * $rowH + 3.0;

        $this->checkPageBreak($totalH + 2.0);
        $y0 = $this->y;

        $this->setFillColor(248, 250, 252);
        $this->setDrawColor(203, 213, 225);
        $this->rect($xBox, $y0, $boxW, $totalH, 'FD');

        $cy = $y0 + 1.5;
        $fontSz = $this->isThermal() ? 7.5 : 8.8;

        foreach ($rows as $idx => $r) {
            $isBold = !empty($r['bold']) || !empty($r['highlight']);
            if (!empty($r['highlight'])) {
                $this->setDrawColor(148, 163, 184);
                $this->line($xBox + 2, $cy, $xBox + $boxW - 2, $cy);
                $this->setFillColor(239, 246, 255);
                $this->rect($xBox + 0.3, $cy + 0.3, $boxW - 0.6, $rowH, 'F');
            }

            $this->setFont('Helvetica', $isBold ? 'B' : '', !empty($r['highlight']) ? ($fontSz + 0.8) : $fontSz);
            if (($r['color'] ?? '') === 'danger') {
                $this->setTextColor(185, 28, 28);
            } elseif (($r['color'] ?? '') === 'success') {
                $this->setTextColor(21, 128, 61);
            } else {
                $this->setTextColor(15, 23, 42);
            }

            $labelW = $boxW * 0.56;
            $valW = $boxW * 0.44;
            $this->cell($xBox + 1.5, $cy, $labelW - 1.5, $rowH, $r['label'] ?? '', 'L');
            $this->cell($xBox + $labelW, $cy, $valW - 1.5, $rowH, $r['value'] ?? '', 'R');
            $cy += $rowH;
        }

        $this->y = $y0 + $totalH + 4.5;
    }

    public function drawNoteBox(string $title, string $text, string $type = 'info'): void {
        if (trim($text) === '') return;
        $usableW = $this->getUsableWidth();
        $x = $this->lMargin;
        $fontSz = $this->isThermal() ? 7.0 : 8.2;
        $lineH = $this->isThermal() ? 3.2 : 3.8;

        $this->setFont('Helvetica', '', $fontSz);
        $fullText = ($title ? $title . ': ' : '') . $text;
        $lines = $this->wrapText($fullText, $usableW - 6.0);
        $boxH = count($lines) * $lineH + 4.0;

        $this->checkPageBreak($boxH + 3.0);
        $y0 = $this->y;

        if ($type === 'success') {
            $this->setFillColor(236, 253, 245);
            $this->setDrawColor(167, 243, 208);
            $this->setTextColor(6, 95, 70);
        } elseif ($type === 'danger') {
            $this->setFillColor(254, 242, 242);
            $this->setDrawColor(254, 202, 202);
            $this->setTextColor(153, 27, 27);
        } else {
            $this->setFillColor(241, 245, 249);
            $this->setDrawColor(203, 213, 225);
            $this->setTextColor(51, 65, 85);
        }

        $h = $this->multiCellBlock($x, $y0, $usableW, $lineH, $fullText, 'L', true, true, 2.0);
        $this->y = $y0 + $h + 3.5;
    }

    public function drawSectionHeading(string $title): void {
        $this->checkPageBreak(12.0);
        $this->setFont('Helvetica', 'B', $this->isThermal() ? 8.5 : 10.0);
        $this->setTextColor(15, 23, 42);
        $this->cell($this->lMargin, $this->y, $this->getUsableWidth(), 6.0, $title, 'L');
        $this->y += 6.2;
    }

    public function drawSignatures(string $leftLabel = 'Prepared By / Store Seal', string $rightLabel = 'Authorized Signatory'): void {
        if ($this->isThermal()) {
            $this->checkPageBreak(10.0);
            $this->setFont('Helvetica', 'I', 7.0);
            $this->setTextColor(100, 116, 139);
            $this->cell($this->lMargin, $this->y, $this->getUsableWidth(), 5.0, '*** Thank You ***', 'C');
            $this->y += 6.0;
            return;
        }
        $this->checkPageBreak(18.0);
        $usableW = $this->getUsableWidth();
        $x = $this->lMargin;
        $sigW = 55.0;
        $yLine = $this->y + 9.0;

        $this->setDrawColor(148, 163, 184);
        $this->line($x, $yLine, $x + $sigW, $yLine);
        $this->line($x + $usableW - $sigW, $yLine, $x + $usableW, $yLine);

        $this->setFont('Helvetica', '', 7.8);
        $this->setTextColor(100, 116, 139);
        $this->cell($x, $yLine + 1.0, $sigW, 4.5, $leftLabel, 'L');
        $this->cell($x + $usableW - $sigW, $yLine + 1.0, $sigW, 4.5, $rightLabel, 'R');
        $this->y = $yLine + 7.0;
    }

    private function out(string $cmd): void {
        $this->pages[$this->page] .= $cmd . "\n";
    }

    /**
     * Stamp page footers and compile valid PDF 1.4 binary string.
     */
    public function renderBinary(): string {
        if ($this->page === 0) {
            $this->addPage();
        }
        $totalPages = $this->page;

        // Stamp footers on every page
        for ($p = 1; $p <= $totalPages; $p++) {
            $footerY = $this->h - $this->bMargin + 3.0;
            $x = $this->lMargin;
            $w = $this->getUsableWidth();
            $footLine = sprintf(
                'BT /F1 %.2F Tf 0.450 0.500 0.580 rg %.2F %.2F Td (%s) Tj ET',
                $this->isThermal() ? 6.0 : 7.2,
                $x * $this->k,
                ($this->h - $footerY - 3.0) * $this->k,
                $this->pdfEscape(self::cleanText($this->footerBusiness . ' - ' . $this->footerTitle . ' | Generated: ' . $this->footerGenerated))
            );
            $pageNumTxt = "Page {$p} of {$totalPages}";
            $this->setFont('Helvetica', '', $this->isThermal() ? 6.0 : 7.2);
            $pw = $this->getStringWidth($pageNumTxt);
            $pageNumCmd = sprintf(
                'BT /F1 %.2F Tf 0.450 0.500 0.580 rg %.2F %.2F Td (%s) Tj ET',
                $this->isThermal() ? 6.0 : 7.2,
                ($x + $w - $pw) * $this->k,
                ($this->h - $footerY - 3.0) * $this->k,
                $this->pdfEscape($pageNumTxt)
            );
            $lineCmd = sprintf(
                "0.850 0.880 0.920 RG 0.40 w %.2F %.2F m %.2F %.2F l S\n",
                $x * $this->k,
                ($this->h - $footerY) * $this->k,
                ($x + $w) * $this->k,
                ($this->h - $footerY) * $this->k
            );
            if ($this->isThermal()) {
                $this->pages[$p] .= $lineCmd . $pageNumCmd . "\n";
            } else {
                $this->pages[$p] .= $lineCmd . $footLine . "\n" . $pageNumCmd . "\n";
            }
        }

        // Build PDF objects
        $objects = [];
        $offsets = [];

        $wPt = $this->w * $this->k;
        $hPt = $this->h * $this->k;

        // Obj 1: Catalog (placeholder, updated after knowing count)
        // Obj 2: Pages (placeholder)
        // Obj 3..6: Fonts
        $fontObjs = [
            3 => "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>",
            4 => "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>",
            5 => "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Oblique /Encoding /WinAnsiEncoding >>",
            6 => "<< /Type /Font /Subtype /Type1 /BaseFont /Courier /Encoding /WinAnsiEncoding >>"
        ];

        $pageIds = [];
        $nextId = 7;
        for ($p = 1; $p <= $totalPages; $p++) {
            $pageObjId = $nextId++;
            $contentObjId = $nextId++;
            $pageIds[] = "$pageObjId 0 R";

            $stream = gzcompress($this->pages[$p]);
            $objects[$pageObjId] = sprintf(
                "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2F %.2F] /Resources << /Font << /F1 3 0 R /F2 4 0 R /F3 5 0 R /F4 6 0 R >> >> /Contents %d 0 R >>",
                $wPt, $hPt, $contentObjId
            );
            $objects[$contentObjId] = "<< /Length " . strlen($stream) . " /Filter /FlateDecode >>\nstream\n" . $stream . "\nendstream";
        }

        $objects[1] = "<< /Type /Catalog /Pages 2 0 R >>";
        $objects[2] = "<< /Type /Pages /Kids [" . implode(' ', $pageIds) . "] /Count {$totalPages} >>";
        foreach ($fontObjs as $fid => $fdef) {
            $objects[$fid] = $fdef;
        }
        ksort($objects);

        $buffer = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        foreach ($objects as $objId => $objBody) {
            $offsets[$objId] = strlen($buffer);
            $buffer .= "{$objId} 0 obj\n{$objBody}\nendobj\n";
        }

        $xrefOffset = strlen($buffer);
        $totalObjs = count($objects) + 1;
        $buffer .= "xref\n0 {$totalObjs}\n";
        $buffer .= "0000000000 65535 f \n";
        for ($i = 1; $i < $totalObjs; $i++) {
            $buffer .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }
        $buffer .= "trailer\n<< /Size {$totalObjs} /Root 1 0 R >>\n";
        $buffer .= "startxref\n{$xrefOffset}\n%%EOF";

        return $buffer;
    }

    /**
     * Stream PDF binary as attachment download.
     */
    public function output(string $filename = 'document.pdf', bool $inline = false): void {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        $pdfData = $this->renderBinary();
        header('Content-Type: application/pdf');
        header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . preg_replace('/[^a-zA-Z0-9._-]/', '_', $filename) . '"');
        header('Content-Length: ' . strlen($pdfData));
        header('Cache-Control: private, max-age=0, must-revalidate');
        echo $pdfData;
        exit;
    }
}
