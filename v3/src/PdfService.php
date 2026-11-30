<?php
declare(strict_types=1);
namespace PIZ\V3;

/**
 * PDF-отчёт о закрытии смены в стиле v1 (оранжевая шапка, карточки, таблицы).
 * Использует библиотеку tFPDF из корня проекта (src/Lib/tfpdf), общую с v1.
 */
final class PdfService
{
    private const LEFT = 12;
    private const WIDTH = 186;

    private static function pdf(string $store): \tFPDF\PdfDocument
    {
        $lib = dirname(V3_ROOT) . '/src/Lib/tfpdf';
        $cache = V3_ROOT . '/storage/fontcache/';
        if (!is_dir($cache . 'unifont')) {
            @mkdir($cache . 'unifont', 0775, true);
        }
        if (!defined('FPDF_FONTPATH')) {
            define('FPDF_FONTPATH', $lib . '/font/');
        }
        if (!defined('FPDF_FONT_WRITE_PATH')) {
            define('FPDF_FONT_WRITE_PATH', $cache);
        }
        require_once $lib . '/PDF.php';
        require_once $lib . '/TTFontFile.php';
        require_once $lib . '/PdfDocument.php';
        $pdf = new \tFPDF\PdfDocument('P', 'mm', 'A4');
        $pdf->AddFont('DejaVu', '', 'DejaVuSans.ttf', true);
        $pdf->AddFont('DejaVu', 'B', 'DejaVuSans-Bold.ttf', true);
        $pdf->SetMargins(self::LEFT, 12, 12);
        $pdf->SetAutoPageBreak(true, 18);
        $pdf->footerLeft = $store;
        $pdf->footerNote = 'сформирован ' . date('d.m.Y H:i') . ' · v3 ' . V3_VERSION;
        return $pdf;
    }

    private static function fit(string $text, float $width, float $fontSize): string
    {
        $max = max(8, (int) floor($width / ($fontSize * 0.19)));
        return mb_strlen($text) > $max ? mb_substr($text, 0, max(1, $max - 1)) . '…' : $text;
    }

    public static function amount(int $kop): string
    {
        $sign = $kop < 0 ? '-' : '';
        $abs = abs($kop);
        return $sign . number_format($abs / 100, $abs % 100 === 0 ? 0 : 2, ',', ' ') . ' руб.';
    }

    /** @return string бинарное содержимое PDF */
    public static function shift(array $shift, array $items, string $opener, string $closer, string $store): string
    {
        $pdf = self::pdf($store);
        self::header($pdf, $store, $shift);

        $opened = strtotime((string) $shift['opened_at']);
        $closed = $shift['closed_at'] ? strtotime((string) $shift['closed_at']) : null;
        $minutes = $closed !== null ? max(0, (int) round(($closed - $opened) / 60)) : 0;
        $duration = $closed !== null ? intdiv($minutes, 60) . ' ч ' . ($minutes % 60) . ' мин' : 'идёт';
        self::meta($pdf, $opened, $closed, $opener, $closer, $duration);

        $income = $expense = $closing = 0;
        foreach ($items as $it) {
            $income += (int) $it['income_qty'];
            $expense += (int) $it['expense_qty'];
            $closing += (int) $it['closing_qty'];
        }
        $w = 44.25;
        $gap = 3;
        $y = 33;
        self::card($pdf, 12, $y, $w, 'ВЫРУЧКА', self::amount((int) $shift['total_revenue_kop']), 'за смену', [242, 107, 33]);
        self::card($pdf, 12 + $w + $gap, $y, $w, 'ПРИБЫЛЬ', self::amount((int) $shift['total_profit_kop']), 'после списаний', [35, 157, 103]);
        self::card($pdf, 12 + 2 * ($w + $gap), $y, $w, 'ПРОДАНО', (int) $shift['total_sold'] . ' шт', 'по формуле смены', [59, 130, 246]);
        self::card($pdf, 12 + 3 * ($w + $gap), $y, $w, 'СПИСАНО', self::amount((int) $shift['total_expense_kop']), $expense . ' ед.', [220, 80, 80]);

        $pdf->SetFillColor(247, 248, 251);
        $pdf->Rect(12, 56, self::WIDTH, 8, 'F');
        $pdf->SetFont('DejaVu', '', 7.5);
        $pdf->SetTextColor(96, 106, 122);
        $pdf->SetXY(16, 57.5);
        $pdf->Cell(52, 4.5, 'Себестоимость: ' . self::amount((int) $shift['total_cost_kop']), 0, 0);
        $pdf->Cell(40, 4.5, 'Приход: ' . $income . ' ед.', 0, 0);
        $pdf->Cell(40, 4.5, 'Расход: ' . $expense . ' ед.', 0, 0);
        $pdf->Cell(0, 4.5, 'Остаток: ' . $closing . ' ед.', 0, 1);
        $pdf->SetY(67);

        // 1. Продажи и движение (в смене двигалось)
        $moved = array_values(array_filter($items, static fn (array $i): bool => (int) $i['sold_qty'] > 0 || (int) $i['income_qty'] > 0 || (int) $i['expense_qty'] > 0));
        self::section($pdf, 'Продажи и движение товаров', 'Сначала самые продаваемые · ' . count($moved) . ' позиций');
        $rows = [];
        $tot = ['sold' => 0, 'rev' => 0, 'inc' => 0, 'exp' => 0];
        foreach ($moved as $it) {
            $rows[] = [(string) $it['name'], (int) $it['opening_qty'], (int) $it['income_qty'] ?: '', (int) $it['expense_qty'] ?: '', (int) $it['closing_qty'], (int) $it['sold_qty'], (int) $it['sold_qty'] > 0 ? self::amount((int) $it['revenue_kop']) : ''];
            $tot['sold'] += (int) $it['sold_qty'];
            $tot['rev'] += (int) $it['revenue_kop'];
            $tot['inc'] += (int) $it['income_qty'];
            $tot['exp'] += (int) $it['expense_qty'];
        }
        self::table($pdf, [['Товар', 66, 'L'], ['Было', 16, 'R'], ['Приход', 17, 'R'], ['Расход', 17, 'R'], ['Остаток', 18, 'R'], ['Продано', 18, 'R'], ['Выручка', 34, 'R']], $rows, ['Итого', '', $tot['inc'], $tot['exp'], '', $tot['sold'], self::amount($tot['rev'])]);

        // 2. Списания
        $writeoffs = array_values(array_filter($items, static fn (array $i): bool => (int) $i['expense_qty'] > 0));
        if ($writeoffs !== []) {
            self::section($pdf, 'Списания смены', 'Брак, порча, расход на сотрудников');
            $rows = [];
            $sum = 0;
            foreach ($writeoffs as $it) {
                $rows[] = [(string) $it['name'], (int) $it['expense_qty'], (string) ($it['expense_comment'] !== '' ? $it['expense_comment'] : '—'), self::amount((int) $it['expense_cost_kop'])];
                $sum += (int) $it['expense_cost_kop'];
            }
            self::table($pdf, [['Товар', 66, 'L'], ['Кол-во', 20, 'R'], ['Причина', 66, 'L'], ['Себестоимость', 34, 'R']], $rows, ['Итого списано', '', '', self::amount($sum)], [253, 242, 242]);
        }

        // 3. Остаток на конец смены
        $stock = array_values(array_filter($items, static fn (array $i): bool => (int) $i['closing_qty'] > 0));
        if ($stock !== []) {
            self::section($pdf, 'Остаток на конец смены', 'Зафиксирован при закрытии · ' . count($stock) . ' позиций');
            $rows = [];
            $qty = $val = 0;
            foreach ($stock as $it) {
                $v = (int) $it['closing_qty'] * (int) $it['cost_price_kop'];
                $rows[] = [(string) $it['name'], (int) $it['closing_qty'], self::amount((int) $it['cost_price_kop']), self::amount($v)];
                $qty += (int) $it['closing_qty'];
                $val += $v;
            }
            self::table($pdf, [['Товар', 84, 'L'], ['Остаток', 24, 'R'], ['Себестоимость', 38, 'R'], ['Стоимость', 40, 'R']], $rows, ['Итого', $qty, '', self::amount($val)]);
        }

        return $pdf->output();
    }

    private static function header(\tFPDF\PdfDocument $pdf, string $store, array $shift): void
    {
        $pdf->AddPage();
        $pdf->SetFillColor(242, 107, 33);
        $pdf->Rect(0, 0, 210, 20, 'F');
        $pdf->SetFillColor(255, 255, 255);
        $pdf->Rect(11, 4.5, 10, 10, 'F');
        $pdf->SetTextColor(242, 107, 33);
        $pdf->SetFont('DejaVu', 'B', 8);
        $pdf->SetXY(11, 6.2);
        $pdf->Cell(10, 5, 'Д', 0, 0, 'C');
        $pdf->SetTextColor(255, 255, 255);
        $pdf->SetFont('DejaVu', 'B', 11);
        $pdf->SetXY(25, 3.2);
        $pdf->Cell(115, 5, self::fit($store, 115, 11), 0, 1);
        $pdf->SetFont('DejaVu', '', 6.8);
        $pdf->SetTextColor(255, 238, 226);
        $pdf->SetXY(25, 9.2);
        $pdf->Cell(115, 4, 'Отчёт о закрытии смены № ' . (int) $shift['number'], 0, 1);
        $pdf->SetTextColor(255, 255, 255);
        $pdf->SetFont('DejaVu', 'B', 8.5);
        $pdf->SetXY(145, 3.2);
        $pdf->Cell(49, 5, date('d.m.Y', strtotime((string) $shift['opened_at'])), 0, 0, 'R');
        $pdf->SetFont('DejaVu', '', 6.2);
        $pdf->SetTextColor(255, 238, 226);
        $pdf->SetXY(145, 9);
        $pdf->Cell(49, 4, $shift['status'] === 'closed' ? 'СМЕНА ЗАКРЫТА' : 'СМЕНА ОТКРЫТА', 0, 0, 'R');
        $pdf->SetY(22);
    }

    private static function meta(\tFPDF\PdfDocument $pdf, int $opened, ?int $closed, string $opener, string $closer, string $duration): void
    {
        $pdf->SetFillColor(247, 248, 251);
        $pdf->Rect(12, 22, self::WIDTH, 8, 'F');
        $label = static function (string $t, float $w) use ($pdf): void {
            $pdf->SetTextColor(105, 114, 129);
            $pdf->SetFont('DejaVu', '', 7.5);
            $pdf->Cell($w, 4, $t, 0, 0);
        };
        $value = static function (string $t, float $w) use ($pdf): void {
            $pdf->SetTextColor(35, 43, 57);
            $pdf->SetFont('DejaVu', 'B', 7.5);
            $pdf->Cell($w, 4, $t, 0, 0);
        };
        $pdf->SetXY(16, 24.2);
        $label('Открыта', 17);
        $value(date('H:i', $opened) . ' · ' . self::fit($opener ?: '—', 30, 7.5), 46);
        $label('Закрыта', 17);
        $value($closed !== null ? date('H:i', $closed) . ' · ' . self::fit($closer ?: '—', 30, 7.5) : '—', 46);
        $label('Длительность', 23);
        $value($duration, 30);
        $pdf->SetY(32);
    }

    private static function card(\tFPDF\PdfDocument $pdf, float $x, float $y, float $w, string $label, string $value, string $sub, array $color): void
    {
        $pdf->SetFillColor(247, 248, 251);
        $pdf->Rect($x, $y, $w, 21, 'F');
        $pdf->SetFillColor($color[0], $color[1], $color[2]);
        $pdf->Rect($x, $y, $w, 2.5, 'F');
        $pdf->SetTextColor(112, 121, 135);
        $pdf->SetFont('DejaVu', 'B', 6.5);
        $pdf->SetXY($x + 4, $y + 4);
        $pdf->Cell($w - 8, 4, $label, 0, 1);
        $pdf->SetTextColor(28, 35, 48);
        $pdf->SetFont('DejaVu', 'B', 10.5);
        $pdf->SetXY($x + 4, $y + 9);
        $pdf->Cell($w - 8, 7, self::fit($value, $w - 8, 10.5), 0, 1);
        $pdf->SetTextColor(112, 121, 135);
        $pdf->SetFont('DejaVu', '', 6.8);
        $pdf->SetXY($x + 4, $y + 15.5);
        $pdf->Cell($w - 8, 4, $sub, 0, 1);
    }

    private static function section(\tFPDF\PdfDocument $pdf, string $title, string $sub = ''): void
    {
        if ($pdf->GetY() > 250) {
            $pdf->AddPage();
        }
        $y = $pdf->GetY() + 1;
        $pdf->SetFillColor(242, 107, 33);
        $pdf->Rect(12, $y + 1, 2.5, 6, 'F');
        $pdf->SetTextColor(28, 35, 48);
        $pdf->SetFont('DejaVu', 'B', 10);
        $pdf->SetXY(17, $y);
        $pdf->Cell(0, 6, $title, 0, 1);
        if ($sub !== '') {
            $pdf->SetTextColor(125, 134, 148);
            $pdf->SetFont('DejaVu', '', 7.5);
            $pdf->SetXY(17, $y + 5.5);
            $pdf->Cell(0, 4, $sub, 0, 1);
        }
        $pdf->SetY($y + ($sub !== '' ? 10 : 8));
    }

    /**
     * @param list<array{0:string,1:float|int,2:string}> $cols  заголовок, ширина, выравнивание
     * @param list<list<mixed>> $rows
     * @param list<mixed>|null $total
     * @param list<int>|null $totalFill цвет строки итога
     */
    private static function table(\tFPDF\PdfDocument $pdf, array $cols, array $rows, ?array $total = null, ?array $totalFill = null): void
    {
        $head = static function () use ($pdf, $cols): void {
            $pdf->SetFillColor(28, 35, 48);
            $pdf->SetTextColor(255, 255, 255);
            $pdf->SetFont('DejaVu', 'B', 7.5);
            foreach ($cols as [$label, $w, $align]) {
                $pdf->Cell((float) $w, 7, $label, 0, 0, $align, true);
            }
            $pdf->Ln();
        };
        if ($pdf->GetY() > 255) {
            $pdf->AddPage();
        }
        $head();
        $i = 0;
        foreach ($rows as $row) {
            if ($pdf->GetY() > 275) {
                $pdf->AddPage();
                $head();
            }
            $pdf->SetFillColor($i % 2 === 0 ? 248 : 255, $i % 2 === 0 ? 249 : 255, $i % 2 === 0 ? 252 : 255);
            $pdf->SetTextColor(35, 43, 57);
            $pdf->SetFont('DejaVu', '', 7.8);
            foreach ($cols as $c => [$label, $w, $align]) {
                $pdf->Cell((float) $w, 6.2, self::fit((string) ($row[$c] ?? ''), (float) $w, 7.8), 0, 0, $align, true);
            }
            $pdf->Ln();
            $i++;
        }
        if ($total !== null) {
            $fill = $totalFill ?? [240, 243, 248];
            $pdf->SetFillColor($fill[0], $fill[1], $fill[2]);
            $pdf->SetTextColor(28, 35, 48);
            $pdf->SetFont('DejaVu', 'B', 8);
            foreach ($cols as $c => [$label, $w, $align]) {
                $pdf->Cell((float) $w, 7, self::fit((string) ($total[$c] ?? ''), (float) $w, 8), 0, 0, $align, true);
            }
            $pdf->Ln();
        }
        $pdf->Ln(4);
    }
}
