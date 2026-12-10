<?php
defined('DD') or exit;
/* Tiny PDF writer (A4, built-in Helvetica, text / lines / boxes / one JPEG logo). No libraries needed. */
final class MiniPdf
{
    const W = 595.28; const H = 841.89;
    private array $pages = []; private string $cur = ''; private array $imgs = [];
    private static array $reg = [278,278,355,556,556,889,667,191,333,333,389,584,278,333,278,278,556,556,556,556,556,556,556,556,556,556,278,278,584,584,584,556,1015,667,667,722,722,667,611,778,722,278,500,667,556,833,722,778,667,778,722,667,611,722,667,944,667,667,611,278,278,278,469,556,333,556,556,500,556,556,278,556,556,222,222,500,222,833,556,556,556,556,333,500,278,556,500,722,500,500,500,334,260,334,584];
    private static array $bold = [278,333,474,556,556,889,722,238,333,333,389,584,278,333,278,278,556,556,556,556,556,556,556,556,556,556,333,333,584,584,584,611,975,722,722,722,722,667,611,778,722,278,556,722,611,833,722,778,667,778,722,667,611,722,667,944,667,667,611,333,278,333,584,556,333,556,611,556,611,556,333,611,611,278,278,556,278,889,611,611,611,611,389,556,333,611,556,778,556,556,500,389,280,389,584];
    public function __construct() { $this->addPage(); }
    public function addPage(): void { if ($this->cur !== '' || $this->pages) { $this->pages[] = $this->cur; } $this->cur = ''; }
    private function enc(string $s): string { $s = function_exists('mb_convert_encoding') ? mb_convert_encoding($s, 'Windows-1252', 'UTF-8') : $s; return str_replace(['\\', '(', ')', "\r"], ['\\\\', '\\(', '\\)', ''], $s); }
    public function width(string $s, float $size, bool $b = false): float
    {
        $t = $b ? self::$bold : self::$reg; $w = 0;
        foreach (str_split(function_exists('mb_convert_encoding') ? mb_convert_encoding($s, 'Windows-1252', 'UTF-8') : $s) as $ch) { $o = ord($ch) - 32; $w += $t[$o] ?? 556; }
        return $w * $size / 1000;
    }
    private function col(array $c): string { return sprintf('%.3f %.3f %.3f', $c[0] / 255, $c[1] / 255, $c[2] / 255); }
    /** Text with its baseline at $y (measured from the top). $align: l, r, c within [x, x+w]. */
    public function text(float $x, float $y, string $s, float $size = 9, bool $b = false, string $align = 'l', float $w = 0, array $color = [0, 0, 0]): void
    {
        if ($s === '') { return; }
        $tw = $this->width($s, $size, $b);
        if ($align === 'r') { $x = $x + $w - $tw; } elseif ($align === 'c') { $x = $x + ($w - $tw) / 2; }
        $this->cur .= sprintf("BT /%s %.2f Tf %s rg %.2f %.2f Td (%s) Tj ET\n", $b ? 'F2' : 'F1', $size, $this->col($color), $x, self::H - $y, $this->enc($s));
    }
    public function wrap(string $s, float $w, float $size, bool $b = false): array
    {
        $lines = [];
        foreach (preg_split('/\r?\n/', $s) as $para) {
            $cur = '';
            foreach (preg_split('/\s+/', trim($para)) as $word) {
                if ($word === '') { continue; }
                $try = $cur === '' ? $word : $cur . ' ' . $word;
                if ($this->width($try, $size, $b) <= $w || $cur === '') { $cur = $try; } else { $lines[] = $cur; $cur = $word; }
            }
            $lines[] = $cur;
        }
        return $lines;
    }
    public function rect(float $x, float $y, float $w, float $h, ?array $fill = null, ?array $stroke = null, float $lw = 0.6): void
    {
        $op = ($fill ? 'f' : '') . ($stroke ? 'S' : ''); if ($op === '') { return; }
        $this->cur .= ($fill ? $this->col($fill) . " rg\n" : '') . ($stroke ? $this->col($stroke) . sprintf(" RG %.2f w\n", $lw) : '')
            . sprintf("%.2f %.2f %.2f %.2f re %s\n", $x, self::H - $y - $h, $w, $h, $fill && $stroke ? 'B' : $op);
    }
    public function line(float $x1, float $y1, float $x2, float $y2, array $c = [200, 200, 200], float $lw = 0.6): void
    {
        $this->cur .= sprintf("%s RG %.2f w %.2f %.2f m %.2f %.2f l S\n", $this->col($c), $lw, $x1, self::H - $y1, $x2, self::H - $y2);
    }
    /** JPEG bytes at x,y (top-left) with the given size. */
    public function jpeg(string $data, int $px, int $py, float $x, float $y, float $w, float $h): void
    {
        $id = count($this->imgs) + 1; $this->imgs[$id] = [$data, $px, $py];
        $this->cur .= sprintf("q %.2f 0 0 %.2f %.2f %.2f cm /Im%d Do Q\n", $w, $h, $x, self::H - $y - $h, $id);
    }
    public function output(): string
    {
        $pages = array_merge($this->pages, [$this->cur]);
        $objs = []; $n = 0;
        $add = function (string $s) use (&$objs, &$n): int { $objs[++$n] = $s; return $n; };
        $add('<< /Type /Catalog /Pages 2 0 R >>'); $add(''); // 2 = pages, filled below
        $f1 = $add('<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>');
        $f2 = $add('<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>');
        $imgIds = [];
        foreach ($this->imgs as $i => [$d, $px, $py]) { $imgIds[$i] = $add("<< /Type /XObject /Subtype /Image /Width $px /Height $py /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length " . strlen($d) . " >>\nstream\n" . $d . "\nendstream"); }
        $xo = ''; foreach ($imgIds as $i => $oid) { $xo .= "/Im$i $oid 0 R "; }
        $kids = [];
        foreach ($pages as $c) {
            $cid = $add('<< /Length ' . strlen($c) . " >>\nstream\n" . $c . "endstream");
            $kids[] = $add('<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ' . self::W . ' ' . self::H . "] /Contents $cid 0 R /Resources << /Font << /F1 $f1 0 R /F2 $f2 0 R >>" . ($xo !== '' ? " /XObject << $xo >>" : '') . ' >> >>');
        }
        $objs[2] = '<< /Type /Pages /Count ' . count($kids) . ' /Kids [' . implode(' ', array_map(fn($k) => "$k 0 R", $kids)) . '] >>';
        $out = "%PDF-1.4\n"; $off = [];
        foreach ($objs as $i => $s) { $off[$i] = strlen($out); $out .= "$i 0 obj\n$s\nendobj\n"; }
        $x = strlen($out);
        $out .= "xref\n0 " . ($n + 1) . "\n0000000000 65535 f \n";
        for ($i = 1; $i <= $n; $i++) { $out .= sprintf("%010d 00000 n \n", $off[$i]); }
        return $out . "trailer\n<< /Size " . ($n + 1) . " /Root 1 0 R >>\nstartxref\n$x\n%%EOF";
    }
}
