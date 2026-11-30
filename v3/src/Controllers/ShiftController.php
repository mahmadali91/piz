<?php
declare(strict_types=1);
namespace PIZ\V3\Controllers;

use PIZ\V3\Auth;
use PIZ\V3\Database;
use PIZ\V3\LockService;
use PIZ\V3\PdfService;
use PIZ\V3\ShiftException;
use PIZ\V3\ShiftService;
use PIZ\V3\View;
use Throwable;

final class ShiftController
{
    public function home(): void
    {
        Auth::requireLogin();
        $initialized = ShiftService::initialized();
        $current = $initialized ? ShiftService::currentShift() : null;
        View::render('home', [
            'title' => 'Смена',
            'user' => Auth::user(),
            'initialized' => $initialized,
            'current' => $current,
            'recent' => array_slice(array_filter(ShiftService::shifts(8), static fn (array $s): bool => $s['status'] === 'closed'), 0, 5),
            'lock' => LockService::active(),
            'draftCount' => $current ? count(ShiftService::draft($current)) : 0,
        ]);
    }

    // ── старт ──

    public function startingForm(): void
    {
        Auth::requireAdmin();
        if (ShiftService::shiftCount() > 0) {
            flash('error', 'Стартовые остатки уже зафиксированы: смены созданы.');
            redirect_v3('');
        }
        View::render('starting', [
            'title' => 'Стартовые остатки',
            'user' => Auth::user(),
            'products' => ShiftService::products(),
            'starting' => ShiftService::startingMap(),
            'initialized' => ShiftService::initialized(),
            'errors' => [],
            'posted' => null,
        ]);
    }

    public function startingSave(): void
    {
        Auth::requireAdmin();
        $posted = is_array($_POST['qty'] ?? null) ? $_POST['qty'] : [];
        try {
            ShiftService::saveStarting($posted);
            flash('success', 'Стартовые остатки сохранены. Это входящий остаток Смены №1 — можно открывать смену.');
            redirect_v3('');
        } catch (ShiftException $e) {
            View::render('starting', [
                'title' => 'Стартовые остатки', 'user' => Auth::user(), 'products' => ShiftService::products(),
                'starting' => ShiftService::startingMap(), 'initialized' => ShiftService::initialized(),
                'errors' => $e->errors(), 'posted' => $posted,
            ]);
        } catch (Throwable $e) {
            flash('error', $e->getMessage());
            redirect_v3('starting');
        }
    }

    // ── открытие / закрытие ──

    public function open(): void
    {
        Auth::requireLogin();
        try {
            $id = ShiftService::openShift((int) Auth::user()['id']);
            flash('success', 'Смена открыта.');
            redirect_v3('shift/' . $id . '/close');
        } catch (Throwable $e) {
            flash('error', $e->getMessage());
            redirect_v3(!ShiftService::initialized() && Auth::isAdmin() ? 'starting' : '');
        }
    }

    private function openShiftOrRedirect(string $id): array
    {
        $shift = ShiftService::shift((int) $id);
        if (!$shift || $shift['status'] !== 'open') {
            flash('error', 'Открытая смена не найдена.');
            redirect_v3('');
        }
        return $shift;
    }

    public function closeForm(string $id): void
    {
        Auth::requireLogin();
        $shift = $this->openShiftOrRedirect($id);
        ShiftService::ensureItems((int) $shift['id']);
        $this->renderForm($shift, ShiftService::draft($shift), [], false);
    }

    public function closeSave(string $id): void
    {
        Auth::requireLogin();
        $shift = $this->openShiftOrRedirect($id);
        $input = is_array($_POST['item'] ?? null) ? $_POST['item'] : [];
        try {
            ShiftService::close((int) $shift['id'], $input, Auth::user());
            flash('success', 'Смена №' . (int) $shift['number'] . ' закрыта. Продажи рассчитаны автоматически.');
            redirect_v3('shift/' . (int) $shift['id']);
        } catch (ShiftException $e) {
            $this->renderForm($shift, $input, $e->errors() ?: [$e->getMessage()], false, $e->getMessage() === \PIZ\V3\LockService::MESSAGE ? 423 : 422);
        } catch (Throwable $e) {
            flash('error', $e->getMessage());
            redirect_v3('shift/' . (int) $id . '/close');
        }
    }

    /** Автосохранение черновика закрытия (JSON). */
    public function draft(string $id): void
    {
        Auth::requireLogin();
        $shift = ShiftService::shift((int) $id);
        if (!$shift || $shift['status'] !== 'open') {
            json_response(['ok' => false, 'error' => 'Смена не открыта.'], 404);
        }
        $data = json_decode((string) file_get_contents('php://input'), true);
        ShiftService::saveDraft((int) $shift['id'], is_array($data['item'] ?? null) ? $data['item'] : []);
        json_response(['ok' => true, 'saved_at' => date('H:i:s')]);
    }

    // ── просмотр / история ──

    public function view(string $id): void
    {
        Auth::requireLogin();
        $shift = ShiftService::shift((int) $id);
        if (!$shift) {
            flash('error', 'Смена не найдена.');
            redirect_v3('shifts');
        }
        if ($shift['status'] === 'open') {
            redirect_v3('shift/' . (int) $shift['id'] . '/close');
        }
        View::render('shift-view', [
            'title' => 'Смена №' . $shift['number'],
            'user' => Auth::user(),
            'shift' => $shift,
            'items' => ShiftService::rankClosedItems(ShiftService::itemsFull((int) $shift['id']), ShiftService::popularity()),
            'opener' => Database::fetchValue('SELECT name FROM ' . V3_DB_PREFIX . 'users WHERE id = ?', [(int) $shift['opened_by']]),
            'closer' => Database::fetchValue('SELECT name FROM ' . V3_DB_PREFIX . 'users WHERE id = ?', [(int) ($shift['closed_by'] ?? 0)]),
        ]);
    }

    public function pdf(string $id): void
    {
        Auth::requireLogin();
        $shift = ShiftService::shift((int) $id);
        if (!$shift || $shift['status'] !== 'closed') {
            flash('error', 'PDF доступен для закрытой смены.');
            redirect_v3('shifts');
        }
        $name = static fn ($uid) => (string) Database::fetchValue('SELECT name FROM ' . V3_DB_PREFIX . 'users WHERE id = ?', [(int) $uid]);
        $items = ShiftService::rankClosedItems(ShiftService::itemsFull((int) $shift['id']), ShiftService::popularity());
        $store = (string) (Database::fetchValue('SELECT svalue FROM ' . V3_DB_PREFIX . 'settings WHERE skey = "store_name"') ?: 'КИОСК ДОНЕР');
        $data = PdfService::shift($shift, $items, $name($shift['opened_by']), $name($shift['closed_by'] ?? 0), $store);
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="shift-' . (int) $shift['number'] . '-' . date('d.m.Y', strtotime((string) $shift['closed_at'])) . '.pdf"');
        header('Content-Length: ' . strlen($data));
        header('Cache-Control: no-store');
        echo $data;
        exit;
    }

    public function shifts(): void
    {
        Auth::requireLogin();
        View::render('shifts', [
            'title' => 'История смен',
            'user' => Auth::user(),
            'shifts' => ShiftService::shifts(),
            'lock' => LockService::active(),
        ]);
    }

    // ── правка закрытой смены ──

    public function editForm(string $id): void
    {
        Auth::requireAdmin();
        $shift = ShiftService::shift((int) $id);
        if (!$shift || $shift['status'] !== 'closed') {
            flash('error', 'Редактировать можно только закрытую смену.');
            redirect_v3('shifts');
        }
        try {
            LockService::acquire((int) $shift['id'], Auth::user());
        } catch (Throwable $e) {
            flash('error', $e->getMessage());
            redirect_v3('shifts');
        }
        $this->renderForm($shift, [], [], true);
    }

    public function editSave(string $id): void
    {
        Auth::requireAdmin();
        $shift = ShiftService::shift((int) $id);
        if (!$shift || $shift['status'] !== 'closed') {
            flash('error', 'Редактировать можно только закрытую смену.');
            redirect_v3('shifts');
        }
        $input = is_array($_POST['item'] ?? null) ? $_POST['item'] : [];
        try {
            $count = ShiftService::saveEdit((int) $shift['id'], $input, Auth::user(), !empty($_POST['reprice']));
            LockService::release();
            flash('success', 'Смена №' . (int) $shift['number'] . ' сохранена. Пересчитано смен: ' . $count . '. Остатки следующих смен обновлены.');
            redirect_v3('shift/' . (int) $shift['id']);
        } catch (ShiftException $e) {
            LockService::heartbeat((int) Auth::user()['id']);
            $this->renderForm($shift, $input, $e->errors() ?: [$e->getMessage()], true, 422);
        } catch (Throwable $e) {
            flash('error', $e->getMessage());
            redirect_v3('shifts');
        }
    }

    public function editCancel(string $id): void
    {
        Auth::requireAdmin();
        LockService::release();
        flash('success', 'Редактирование завершено без изменений. Блокировка снята.');
        redirect_v3('shifts');
    }

    public function unlock(): void
    {
        Auth::requireAdmin();
        LockService::release();
        flash('success', 'Блокировка снята.');
        redirect_v3('shifts');
    }

    // ── API блокировки ──

    public function apiLock(): void
    {
        Auth::requireLogin();
        $lock = LockService::active();
        $mine = $lock && (int) $lock['admin_id'] === (int) Auth::user()['id'];
        json_response(['ok' => true, 'locked' => $lock !== null && !$mine, 'message' => LockService::MESSAGE]);
    }

    public function apiHeartbeat(): void
    {
        Auth::requireAdmin();
        json_response(['ok' => LockService::heartbeat((int) Auth::user()['id'])]);
    }

    // ── общий рендер формы ──

    /**
     * @param array<int,array> $values  значения из черновика/POST: pid => income/expense/comment/closing
     * @param list<string> $errors
     */
    private function renderForm(array $shift, array $values, array $errors, bool $editing, int $status = 200): void
    {
        $pop = ShiftService::popularity();
        $items = ShiftService::rankItems(ShiftService::itemsFull((int) $shift['id']), $pop);
        $frequent = [];
        foreach ($items as $it) {
            if (count($frequent) < 12 && isset($pop[(int) $it['product_id']])) {
                $frequent[(int) $it['product_id']] = true;
            }
        }
        $lock = LockService::active();
        $user = Auth::user();
        $mine = $lock && (int) $lock['admin_id'] === (int) $user['id'];
        http_response_code($status === 423 ? 200 : $status);
        View::render('shift-form', [
            'title' => ($editing ? 'Правка смены №' : 'Закрытие смены №') . $shift['number'],
            'user' => $user,
            'shift' => $shift,
            'items' => $items,
            'frequent' => $frequent,
            'values' => $values,
            'errors' => $errors,
            'editing' => $editing,
            'locked' => $lock !== null && !$mine,
            'lock' => $lock,
        ]);
    }
}
