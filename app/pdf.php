<?php
/**
 * Dependency-free A4 PDF writer for reports, statements and requisition copies.
 * Uses the PDF core Helvetica fonts (WinAnsi), real glyph widths, wrapped table cells,
 * repeated table headers and "Page x of y" footers naming who generated the file and when.
 */
declare(strict_types=1);

final class Pdf
{
    private const HELV = [278,278,355,556,556,889,667,191,333,333,389,584,278,333,278,278,556,556,556,556,556,556,556,556,556,556,278,278,584,584,584,556,1015,667,667,722,722,667,611,778,722,278,500,667,556,833,722,778,667,778,722,667,611,722,667,944,667,667,611,278,278,278,469,556,333,556,556,500,556,556,278,556,556,222,222,500,222,833,556,556,556,556,333,500,278,556,500,722,500,500,500,334,260,334,584];
    private const HELVB = [278,333,474,556,556,889,722,238,333,333,389,584,278,333,278,278,556,556,556,556,556,556,556,556,556,556,333,333,584,584,584,611,975,722,722,722,722,667,611,778,722,278,556,722,611,833,722,778,667,778,722,667,611,722,667,944,667,667,611,333,278,333,584,556,333,556,611,556,611,556,333,611,611,278,278,556,278,889,611,611,611,611,389,556,333,611,556,778,556,556,500,389,280,389,584];

    private const INK = [23, 58, 51];
    private const TEXT = [36, 44, 41];
    private const MUTED = [104, 115, 110];
    private const RULE = [214, 220, 215];
    private const ZEBRA = [244, 246, 243];
    private const GREEN = [46, 122, 76];
    private const BRICK = [168, 67, 46];
    private const AMBER = [227, 162, 26];

    private float $w;
    private float $h;
    private array $pages = [];
    private int $page = -1;
    private float $y = 0;
    private float $m = 36;
    private array $cols = [];

    public function __construct(private string $title, private string $subtitle, private string $generatedBy, bool $landscape = false)
    {
        $this->w = $landscape ? 841.89 : 595.28;
        $this->h = $landscape ? 595.28 : 841.89;
    }

    /* ---------------------------------------------------------------- primitives */

    private function n(float $v): string { return rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.') ?: '0'; }
    private function enc(string $s): string
    {
        $s = strtr($s, ['−' => '-', '—' => '-', '–' => '-', '·' => '-', '’' => "'", '‘' => "'", '“' => '"', '”' => '"', '…' => '...']);
        $c = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $s);
        return $c === false ? preg_replace('/[^\x20-\x7E]/', '?', $s) : $c;
    }
    private function esc(string $s): string { return str_replace(['\\', '(', ')', "\r", "\n"], ['\\\\', '\\(', '\\)', '', ' '], $s); }
    private function raw(string $s): void { $this->pages[$this->page] .= $s . "\n"; }
    private function fill(array $c): string { return $this->n($c[0] / 255) . ' ' . $this->n($c[1] / 255) . ' ' . $this->n($c[2] / 255); }

    public function width(string $s, float $size, bool $bold = false): float
    {
        $t = $bold ? self::HELVB : self::HELV;
        $w = 0;
        $s = $this->enc($s);
        for ($i = 0, $l = strlen($s); $i < $l; $i++) {
            $o = ord($s[$i]);
            $w += ($o >= 32 && $o <= 126) ? $t[$o - 32] : 556;
        }
        return $w * $size / 1000;
    }
    private function rect(float $x, float $top, float $w, float $h, array $c): void
    {
        $this->raw($this->fill($c) . ' rg ' . $this->n($x) . ' ' . $this->n($this->h - $top - $h) . ' ' . $this->n($w) . ' ' . $this->n($h) . ' re f');
    }
    private function line(float $x1, float $y, float $x2, array $c = self::RULE, float $lw = 0.5): void
    {
        $this->raw($this->fill($c) . ' RG ' . $this->n($lw) . ' w ' . $this->n($x1) . ' ' . $this->n($this->h - $y) . ' m ' . $this->n($x2) . ' ' . $this->n($this->h - $y) . ' l S');
    }
    private function text(float $x, float $baseline, string $s, float $size = 8.5, bool $bold = false, array $c = self::TEXT, string $align = 'L'): void
    {
        if ($align === 'R') { $x -= $this->width($s, $size, $bold); }
        if ($align === 'C') { $x -= $this->width($s, $size, $bold) / 2; }
        $this->raw('BT /' . ($bold ? 'F2' : 'F1') . ' ' . $this->n($size) . ' Tf ' . $this->fill($c) . ' rg ' . $this->n($x) . ' ' . $this->n($this->h - $baseline) . ' Td (' . $this->esc($this->enc($s)) . ') Tj ET');
    }
    /** Word-wrap into lines no wider than $max; long words are cut. */
    public function wrap(string $s, float $max, float $size, bool $bold = false, int $maxLines = 4): array
    {
        $s = trim((string)preg_replace('/\s+/u', ' ', $s));
        if ($s === '') { return ['']; }
        $lines = []; $cur = '';
        foreach (explode(' ', $s) as $word) {
            $try = $cur === '' ? $word : $cur . ' ' . $word;
            if ($this->width($try, $size, $bold) <= $max) { $cur = $try; continue; }
            if ($cur !== '') { $lines[] = $cur; }
            while ($this->width($word, $size, $bold) > $max && mb_strlen($word) > 1) {
                $cut = mb_strlen($word);
                while ($cut > 1 && $this->width(mb_substr($word, 0, $cut), $size, $bold) > $max) { $cut--; }
                $lines[] = mb_substr($word, 0, $cut);
                $word = mb_substr($word, $cut);
            }
            $cur = $word;
        }
        if ($cur !== '') { $lines[] = $cur; }
        if (count($lines) > $maxLines) {
            $lines = array_slice($lines, 0, $maxLines);
            $last = $lines[$maxLines - 1];
            while ($last !== '' && $this->width($last . '...', $size, $bold) > $max) { $last = mb_substr($last, 0, -1); }
            $lines[$maxLines - 1] = $last . '...';
        }
        return $lines;
    }

    /* ---------------------------------------------------------------- layout */

    public function addPage(): void
    {
        $this->pages[] = '';
        $this->page++;
        $first = $this->page === 0;
        $bandH = $first ? 74 : 40;
        $this->rect(0, 0, $this->w, $bandH, self::INK);
        $this->rect(0, $bandH, $this->w, 3, self::AMBER);
        $this->text($this->m, 22, 'CYPY MARTINS', 8, true, [196, 214, 206]);
        $this->text($this->w - $this->m, 22, 'Embakasi Village & Umoja works', 8, false, [196, 214, 206], 'R');
        if ($first) {
            $this->text($this->m, 48, $this->title, 17, true, [255, 255, 255]);
            $this->text($this->m, 64, $this->subtitle, 9.5, false, [214, 228, 221]);
            $this->y = $bandH + 22;
        } else {
            $this->text($this->w - $this->m, 34, $this->title . ' (continued)', 8, false, [214, 228, 221], 'R');
            $this->y = $bandH + 18;
        }
    }

    private function ensure(float $need, bool $repeatHeader = false): void
    {
        if ($this->y + $need <= $this->h - 46) { return; }
        $this->addPage();
        if ($repeatHeader && $this->cols) { $this->tableHeader(); }
    }

    /** Row of KPI boxes. $kpis = [[label, value], ...] */
    public function kpis(array $kpis): void
    {
        if (!$kpis) { return; }
        $gap = 8;
        $n = count($kpis);
        $bw = ($this->w - 2 * $this->m - $gap * ($n - 1)) / $n;
        foreach ($kpis as $i => [$label, $value]) {
            $x = $this->m + $i * ($bw + $gap);
            $this->rect($x, $this->y, $bw, 44, self::ZEBRA);
            $this->rect($x, $this->y, 2.5, 44, $i === $n - 1 ? self::AMBER : self::INK);
            $this->text($x + 10, $this->y + 16, $label, 7.5, false, self::MUTED);
            $size = 12.5;
            while ($size > 8 && $this->width($value, $size, true) > $bw - 16) { $size -= 0.5; }
            $this->text($x + 10, $this->y + 34, $value, $size, true, self::INK);
        }
        $this->y += 60;
    }

    /** Key/value lines (e.g. requisition header). */
    public function details(array $pairs, int $columns = 2): void
    {
        $colW = ($this->w - 2 * $this->m) / $columns;
        $rowY = $this->y;
        foreach (array_values($pairs) as $i => [$k, $v]) {
            $col = $i % $columns;
            if ($col === 0 && $i > 0) { $rowY += 30; }
            $x = $this->m + $col * $colW;
            $this->text($x, $rowY + 8, $k, 7.5, false, self::MUTED);
            $this->text($x, $rowY + 21, $this->wrap((string)$v, $colW - 12, 9.5, true, 1)[0], 9.5, true, self::TEXT);
        }
        $this->y = $rowY + 42;
    }

    public function heading(string $s): void
    {
        $this->ensure(40);
        $this->text($this->m, $this->y + 10, $s, 10.5, true, self::INK);
        $this->y += 18;
    }

    public function paragraph(string $s, float $size = 8.5, array $c = self::MUTED): void
    {
        foreach ($this->wrap($s, $this->w - 2 * $this->m, $size, false, 40) as $l) {
            $this->ensure(14);
            $this->text($this->m, $this->y + 9, $l, $size, false, $c);
            $this->y += $size + 4;
        }
        $this->y += 4;
    }

    /**
     * Columns: [[key, label, type, weight]] — types: text, date, money, in, out, qty, int, pct.
     */
    public function table(array $columns, array $rows, ?array $total = null, ?callable $fmt = null): void
    {
        $avail = $this->w - 2 * $this->m;
        $sum = array_sum(array_map(static fn($c) => (float)$c[3], $columns));
        $x = $this->m;
        $this->cols = [];
        foreach ($columns as $c) {
            $w = $avail * (float)$c[3] / $sum;
            $this->cols[] = ['key' => $c[0], 'label' => $c[1], 'type' => $c[2], 'x' => $x, 'w' => $w,
                'align' => in_array($c[2], ['money', 'in', 'out', 'int', 'pct', 'qty'], true) ? 'R' : 'L'];
            $x += $w;
        }
        $fmt ??= static fn($v, $t) => cell($v, $t);
        $this->ensure(40);
        $this->tableHeader();
        if (!$rows) {
            $this->text($this->m + 6, $this->y + 14, 'No entries for this selection.', 8.5, false, self::MUTED);
            $this->y += 24;
        }
        foreach ($rows as $i => $row) {
            $this->tableRow($row, $i, $fmt, !empty($row['_strong']));
        }
        if ($total) {
            $this->ensure(22, true);
            $this->line($this->m, $this->y, $this->w - $this->m, self::INK, 1);
            $this->tableRow($total, -1, $fmt, true);
        }
        $this->cols = [];
        $this->y += 8;
    }

    private function tableHeader(): void
    {
        $this->rect($this->m, $this->y, $this->w - 2 * $this->m, 20, self::INK);
        foreach ($this->cols as $c) {
            $tx = $c['align'] === 'R' ? $c['x'] + $c['w'] - 5 : $c['x'] + 5;
            $this->text($tx, $this->y + 13.5, $this->wrap($c['label'], $c['w'] - 8, 7.5, true, 1)[0], 7.5, true, [255, 255, 255], $c['align']);
        }
        $this->y += 20;
    }

    private function tableRow(array $row, int $i, callable $fmt, bool $bold): void
    {
        $size = 7.8;
        $cells = [];
        $lines = 1;
        foreach ($this->cols as $c) {
            $v = $fmt($row[$c['key']] ?? null, $c['type']);
            $wrapped = $c['align'] === 'R' ? [$v] : $this->wrap($v, $c['w'] - 9, $size, $bold, 3);
            $cells[] = $wrapped;
            $lines = max($lines, count($wrapped));
        }
        $h = 8 + $lines * 10;
        $this->ensure($h, true);
        if ($i >= 0 && $i % 2 === 1) { $this->rect($this->m, $this->y, $this->w - 2 * $this->m, $h, self::ZEBRA); }
        foreach ($this->cols as $k => $c) {
            $color = match ($c['type']) { 'in' => self::GREEN, 'out' => self::BRICK, default => self::TEXT };
            foreach ($cells[$k] as $li => $l) {
                $tx = $c['align'] === 'R' ? $c['x'] + $c['w'] - 5 : $c['x'] + 5;
                $this->text($tx, $this->y + 12 + $li * 10, $l, $size, $bold, $color, $c['align']);
            }
        }
        $this->y += $h;
        $this->line($this->m, $this->y, $this->w - $this->m);
    }

    /** A horizontal bar list (used for category/site/capital summaries). */
    public function bars(array $items): void
    {
        if (!$items) { return; }
        $max = max(array_map(static fn($i) => (float)$i[1], $items)) ?: 1;
        $labelW = 150;
        $barMax = $this->w - 2 * $this->m - $labelW - 90;
        foreach (array_slice($items, 0, 12) as [$label, $value]) {
            $this->ensure(18);
            $this->text($this->m, $this->y + 10, $this->wrap((string)$label, $labelW - 10, 8, false, 1)[0], 8, false, self::TEXT);
            $bw = max(1.5, $barMax * (float)$value / $max);
            $this->rect($this->m + $labelW, $this->y + 2, $bw, 10, self::INK);
            $this->text($this->m + $labelW + $bw + 6, $this->y + 10, money((float)$value), 8, true, self::TEXT);
            $this->y += 16;
        }
        $this->y += 10;
    }

    public function signatures(array $labels): void
    {
        $this->ensure(70);
        $this->y += 26;
        $n = count($labels);
        $w = ($this->w - 2 * $this->m - 24 * ($n - 1)) / $n;
        foreach ($labels as $i => $l) {
            $x = $this->m + $i * ($w + 24);
            $this->line($x, $this->y + 20, $x + $w, self::MUTED, 0.6);
            $this->text($x, $this->y + 32, $l, 7.5, false, self::MUTED);
        }
        $this->y += 44;
    }

    public function output(): string
    {
        $count = count($this->pages);
        $stamp = 'Generated by ' . $this->generatedBy . ' on ' . now_label();
        foreach ($this->pages as $i => &$content) {
            $foot = $this->fill(self::RULE) . ' RG 0.5 w ' . $this->n($this->m) . ' 30 m ' . $this->n($this->w - $this->m) . " 30 l S\n";
            $foot .= 'BT /F1 7 Tf ' . $this->fill(self::MUTED) . ' rg ' . $this->n($this->m) . ' 18 Td (' . $this->esc($this->enc($stamp)) . ") Tj ET\n";
            $pg = 'Page ' . ($i + 1) . ' of ' . $count;
            $foot .= 'BT /F1 7 Tf ' . $this->fill(self::MUTED) . ' rg ' . $this->n($this->w - $this->m - $this->width($pg, 7)) . ' 18 Td (' . $pg . ") Tj ET\n";
            $content .= $foot;
        }
        unset($content);
        $objs = [];
        $objs[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $kids = [];
        $next = 5;
        $pageObjs = [];
        foreach ($this->pages as $content) {
            $pid = $next++; $cid = $next++;
            $kids[] = $pid . ' 0 R';
            $pageObjs[$pid] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ' . $this->n($this->w) . ' ' . $this->n($this->h) . '] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents ' . $cid . ' 0 R >>';
            $z = function_exists('gzcompress') ? gzcompress($content, 6) : null;
            $pageObjs[$cid] = $z !== null
                ? "<< /Length " . strlen($z) . " /Filter /FlateDecode >>\nstream\n" . $z . "\nendstream"
                : "<< /Length " . strlen($content) . " >>\nstream\n" . $content . "\nendstream";
        }
        $objs[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . $count . ' >>';
        $objs[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $objs[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
        $objs += $pageObjs;
        $info = $next;
        $objs[$info] = '<< /Title (' . $this->esc($this->enc($this->title)) . ') /Producer (Cypy Martins Workspace ' . APP_VERSION . ') /CreationDate (D:' . date('YmdHis') . ') >>';
        ksort($objs);
        $out = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];
        foreach ($objs as $id => $body) {
            $offsets[$id] = strlen($out);
            $out .= $id . " 0 obj\n" . $body . "\nendobj\n";
        }
        $xref = strlen($out);
        $out .= "xref\n0 " . ($info + 1) . "\n0000000000 65535 f \n";
        for ($i = 1; $i <= $info; $i++) { $out .= sprintf("%010d 00000 n \n", $offsets[$i] ?? 0); }
        $out .= "trailer\n<< /Size " . ($info + 1) . " /Root 1 0 R /Info $info 0 R >>\nstartxref\n$xref\n%%EOF";
        return $out;
    }

    public function send(string $filename): never
    {
        $pdf = $this->output();
        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="' . preg_replace('/[^A-Za-z0-9._-]+/', '-', $filename) . '"');
        header('Content-Length: ' . strlen($pdf));
        header('Cache-Control: private, no-store');
        echo $pdf;
        exit;
    }
}

function report_pdf(array $r): never
{
    $pdf = new Pdf($r['title'], $r['subtitle'], (string)(user()['name'] ?? ''), (bool)$r['landscape']);
    $pdf->addPage();
    $pdf->kpis($r['kpis']);
    if (!empty($r['chart']) && empty($r['chart']['daily'])) {
        $pdf->bars(array_map(static fn($row) => [$row[$r['chart']['label']], $row[$r['chart']['value']]], $r['rows']));
    }
    $pdf->table($r['columns'], $r['rows'], $r['total']);
    foreach ($r['notes'] as $n) { $pdf->paragraph($n); }
    $pdf->send('cypy-' . strtolower(preg_replace('/[^A-Za-z0-9]+/', '-', $r['title'])) . '.pdf');
}
