<?php
declare(strict_types=1);
namespace PIZ\V3\Controllers;

use PIZ\V3\Auth;
use PIZ\V3\Database;
use PIZ\V3\ShiftService;
use PIZ\V3\View;

final class AnalyticsController
{
    private function params(): array
    {
        $from = (string) ($_GET['from'] ?? date('Y-m-01'));
        $to = (string) ($_GET['to'] ?? date('Y-m-d'));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) {
            $from = date('Y-m-01');
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) {
            $to = date('Y-m-d');
        }
        $shiftId = (int) ($_GET['shift_id'] ?? 0);
        return [$from, $to, $shiftId > 0 ? $shiftId : null];
    }

    public function index(): void
    {
        Auth::requireAdmin();
        [$from, $to, $shiftId] = $this->params();
        $data = ShiftService::analytics($from, $to, $shiftId);
        View::render('analytics', [
            'title' => 'Аналитика по товарам',
            'user' => Auth::user(),
            'from' => $from,
            'to' => $to,
            'shiftId' => (int) $shiftId,
            'closed' => Database::fetchAll('SELECT id, number, closed_at FROM ' . V3_DB_PREFIX . 'shifts WHERE status = "closed" ORDER BY id DESC LIMIT 100'),
            'products' => $data['products'],
            'totals' => $data['totals'],
        ]);
    }

    public function csv(): void
    {
        Auth::requireAdmin();
        [$from, $to, $shiftId] = $this->params();
        $data = ShiftService::analytics($from, $to, $shiftId);
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="analytics-' . ($shiftId ? 'shift-' . $shiftId : $from . '_' . $to) . '.csv"');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, ['Товар', 'Начальный остаток', 'Всего пришло', 'Всего списано', 'Продано шт.', 'Выручка', 'Себестоимость', 'Чистая прибыль'], ';');
        foreach ($data['products'] as $p) {
            fputcsv($out, [v3_csv_safe($p['name']), $p['opening'], $p['income'], $p['expense'], $p['sold'],
                v3_kop_input($p['revenue']), v3_kop_input($p['cost']), v3_kop_input($p['profit'])], ';');
        }
        $t = $data['totals'];
        fputcsv($out, ['Итого', $t['opening'], $t['income'], $t['expense'], $t['sold'], v3_kop_input($t['revenue']), v3_kop_input($t['cost']), v3_kop_input($t['profit'])], ';');
        fclose($out);
        exit;
    }
}
