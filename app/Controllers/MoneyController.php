<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\DB;
use App\Core\Request;
use App\Core\Tenant;
use App\Core\Validator;
use App\Models\Expense;
use App\Models\Product;
use App\Models\Sale;
use App\Services\Backup;
use App\Services\Money;
use App\Services\Sheet;
use App\Services\Watch;

/** Expenses, the cash count at the end of the day, small shop sales, and the month on one page. */
final class MoneyController
{
    // ───────────── Expenses ─────────────

    public function expenses(): void
    {
        $ym = self::month();
        $from = $ym . '-01';
        $to = date('Y-m-t', strtotime($from));
        view('money/expenses', [
            'title'  => 'Expenses',
            'ym'     => $ym,
            'rows'   => DB::fetchAll('SELECT e.*, u.name AS by_name FROM expenses e LEFT JOIN users u ON u.id = e.created_by WHERE e.gym_id = ? AND e.spent_on BETWEEN ? AND ? ORDER BY e.spent_on DESC, e.id DESC', [Tenant::id(), $from, $to]),
            'totals' => Money::totals($from, $to),
            'cats'   => DB::fetchAll('SELECT category, SUM(amount) AS total FROM expenses WHERE gym_id = ? AND voided_at IS NULL AND spent_on BETWEEN ? AND ? GROUP BY category ORDER BY total DESC', [Tenant::id(), $from, $to]),
            'fill'   => ['amount' => (int) Request::query('amount', 0) ?: '', 'category' => (string) Request::query('category', ''), 'method' => (string) Request::query('method', '')],
        ]);
    }

    public function addExpense(): void
    {
        $v = Validator::make($_POST, [
            'spent_on' => 'required|date|before_or_today', 'category' => 'required|max:40', 'amount' => 'required|numeric|min:1|max:10000000',
            'method'   => 'required|in:cash,upi,card,bank', 'note' => 'nullable|max:160',
        ], ['spent_on' => 'Date', 'category' => 'What for']);
        if ($v->fails()) {
            back_with_errors($v->errors());
        }
        $in = $v->validated();
        $id = Expense::create($in + ['repeats' => !empty($_POST['repeats']) ? 1 : 0, 'created_by' => Auth::id(), 'created_at' => now()]);
        audit('expense.added', 'expense', $id, ['category' => $in['category'], 'amount' => (float) $in['amount']]);
        flash('success', money($in['amount']) . ' expense saved.' . (!empty($_POST['repeats']) ? ' It will be added again by itself every month.' : ''));
        redirect('/expenses?month=' . substr($in['spent_on'], 0, 7));
    }

    public function voidExpense(string $id): void
    {
        $e = Expense::findOrFail($id);
        if ($e['voided_at'] === null) {
            $reason = self::why();
            Expense::updateById($e['id'], ['void_reason' => $reason, 'voided_by' => Auth::id(), 'voided_at' => now(), 'repeats' => 0]);
            audit('expense.voided', 'expense', (int) $e['id'], ['amount' => (float) $e['amount'], 'reason' => $reason]);
        }
        flash('success', 'Expense cancelled.');
        redirect('/expenses?month=' . substr($e['spent_on'], 0, 7));
    }

    // ───────────── Counting the cash ─────────────

    public function closing(): void
    {
        $day = (string) Request::query('day', today());
        $day = AdjustController::date($day) && $day <= today() ? $day : today();
        $all = Auth::can('reports.view');
        view('money/closing', [
            'title'  => 'Cash count',
            'day'    => $day,
            'boxes'  => array_values(array_filter(Money::cashBoxes($day), static fn($b) => $all || (int) $b['id'] === Auth::id())),
            'past'   => $all ? Money::closings() : [],
        ]);
    }

    public function saveClosing(): void
    {
        $day = (string) Request::input('day', '');
        $uid = (int) Request::input('user_id', 0);
        $counted = Request::input('counted', '');
        $back = '/closing?day=' . $day;
        if (!AdjustController::date($day) || $day > today() || (!Auth::can('reports.view') && $uid !== Auth::id())) {
            redirect('/closing');
        }
        $box = array_column(Money::cashBoxes($day), null, 'id')[$uid] ?? null;
        if (!$box || !is_numeric($counted) || $counted < 0) {
            flash('error', 'Type how much cash is in the box.');
            redirect($back);
        }
        if ($box['closed_at']) {
            flash('info', 'This day was already counted.');
            redirect($back);
        }
        $expected = round((float) $box['expected'], 2);
        $counted = round((float) $counted, 2);
        $note = mb_substr(trim((string) Request::input('note', '')), 0, 160);
        $diff = round($counted - $expected, 2);
        if (abs($diff) >= 1 && mb_strlen($note) < 3) {
            flash('error', 'The cash is ' . money(abs($diff)) . ($diff < 0 ? ' less' : ' more') . ' than it should be. Write a short note about why.');
            redirect($back);
        }
        DB::query('INSERT IGNORE INTO cash_closings (gym_id, user_id, day, expected, counted, note, closed_by, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [Tenant::id(), $uid, $day, $expected, $counted, $note ?: null, Auth::id(), now()]);
        $short = $diff <= -1;
        audit($short ? 'cash.short' : 'cash.closed', 'user', $uid, ['name' => first_name($box['name']), 'expected' => $expected, 'counted' => $counted, 'note' => $note]);
        if ($short) {
            Watch::tell('Cash is short by ' . money(-$diff), first_name($box['name']) . '’s box, ' . fmt_date($day, 'j M') . '. ' . $note, 'closing?day=' . $day);
        }
        flash($short ? 'error' : 'success', abs($diff) < 1 ? 'Cash is correct: ' . money($counted) . '.' : 'Saved. ' . money(abs($diff)) . ($diff < 0 ? ' less' : ' more') . ' than expected.');
        redirect($back);
    }

    // ───────────── Shop ─────────────

    public function shop(): void
    {
        view('money/shop', [
            'title'    => 'Shop',
            'products' => Product::where('is_active = 1', [], 'name'),
            'sales'    => DB::fetchAll('SELECT s.*, u.name AS by_name FROM sales s LEFT JOIN users u ON u.id = s.sold_by WHERE s.gym_id = ? ORDER BY s.sold_at DESC, s.id DESC LIMIT ' . (($all = Request::query('show') === 'all') ? 200 : 7), [Tenant::id()]),
            'all'      => $all,
            'month'    => (float) DB::value('SELECT COALESCE(SUM(amount), 0) FROM sales WHERE gym_id = ? AND voided_at IS NULL AND sold_at >= ?', [Tenant::id(), date('Y-m-01 00:00:00')]),
        ]);
    }

    public function saveProduct(): void
    {
        $v = Validator::make($_POST, ['name' => 'required|max:80', 'price' => 'required|numeric|min:0|max:1000000', 'stock' => 'nullable|integer|min:0|max:100000']);
        if ($v->fails()) {
            flash('error', (string) (array_values($v->errors())[0]));
            redirect('/shop');
        }
        $in = $v->validated();
        $id = (int) Request::input('id', 0);
        if ($id) {
            Product::findOrFail($id);
            Product::updateById($id, $in + ['is_active' => empty($_POST['remove']) ? 1 : 0]);
        } else {
            Product::create($in + ['created_at' => now()]);
        }
        flash('success', !empty($_POST['remove']) ? named($in['name']) . ' removed from the shop.' : named($in['name']) . ' saved.');
        redirect('/shop');
    }

    public function sell(): void
    {
        $p = Product::findOrFail((int) Request::input('product_id', 0));
        $qty = max(1, min(100, (int) Request::input('qty', 1)));
        $method = in_array(Request::input('method'), ['cash', 'upi', 'card', 'bank'], true) ? (string) Request::input('method') : 'cash';
        $amount = round((float) $p['price'] * $qty, 2);
        if ($amount <= 0) {
            flash('error', 'Set a price for ' . named($p['name']) . ' first.');
            redirect('/shop');
        }
        DB::transaction(static function () use ($p, $qty, $method, $amount) {
            $id = Sale::create(['product_id' => $p['id'], 'item' => $p['name'], 'qty' => $qty, 'amount' => $amount, 'method' => $method, 'sold_by' => Auth::id(), 'sold_at' => now()]);
            DB::query('UPDATE products SET stock = GREATEST(0, CAST(stock AS SIGNED) - ?) WHERE id = ? AND gym_id = ? AND stock IS NOT NULL', [$qty, $p['id'], Tenant::id()]);
            audit('sale.added', 'sale', $id, ['item' => $qty > 1 ? "{$qty} × {$p['name']}" : $p['name'], 'amount' => $amount]);
        });
        $short = $p['stock'] !== null && $qty > (int) $p['stock'];
        flash($short ? 'info' : 'success', named($p['name']) . ' sold for ' . money($amount) . '.' . ($short ? ' The stock here said only ' . (int) $p['stock'] . ' left, so please count it and correct it.' : ''));
        redirect('/shop');
    }

    public function voidSale(string $id): void
    {
        $s = Sale::findOrFail($id);
        if ($s['voided_at'] === null) {
            $reason = self::why();
            $done = DB::transaction(static function () use ($s, $reason) {
                // only the first of two taps puts the stock back
                if (!DB::query('UPDATE sales SET void_reason = ?, voided_by = ?, voided_at = ? WHERE id = ? AND gym_id = ? AND voided_at IS NULL', [$reason, Auth::id(), now(), $s['id'], Tenant::id()])->rowCount()) {
                    return false;
                }
                DB::query('UPDATE products SET stock = stock + ? WHERE id = ? AND gym_id = ? AND stock IS NOT NULL', [$s['qty'], $s['product_id'], Tenant::id()]);
                return true;
            });
            if (!$done) {
                redirect('/shop');
            }
            audit('sale.voided', 'sale', (int) $s['id'], ['amount' => (float) $s['amount'], 'reason' => $reason]);
            Watch::tell('Sale cancelled', money($s['amount']) . ', ' . $s['item'] . '. ' . $reason, 'shop');
        }
        flash('success', 'Sale cancelled.');
        redirect('/shop');
    }

    // ───────────── Reports ─────────────

    public function report(): void
    {
        $ym = self::month();
        view('money/report', ['title' => 'Monthly report', 'ym' => $ym, 'r' => Money::month($ym), 'next' => $ym === date('Y-m') ? Money::forecast() : null, 'gym' => Tenant::gym()]);
    }

    public function reportExcel(): void
    {
        $ym = self::month();
        $r = Money::month($ym);
        $t = $r['totals'];
        $g = Tenant::id();
        $rows = [['What', 'Amount'], ['Fees collected', $t['fees']], ['Shop sales', $t['sales']], ['Total received', $t['in']], ['Expenses', $t['out']], ['Profit', $t['profit']]];
        if ($r['tax']) {
            array_push($rows, ['Taxable value', $r['tax']['taxable']], ['CGST 9%', $r['tax']['cgst']], ['SGST 9%', $r['tax']['sgst']]);
        }
        foreach ($r['methods'] as $m => $a) {
            $rows[] = ['Received by ' . payment_method_label($m), $a];
        }
        array_push($rows, ['New members', $r['joined']], ['Renewals', $r['renewed']], ['Plans not renewed', $r['left']], ['Visits', $r['visits']]);
        $span = [$g, $r['from'] . ' 00:00:00', add_days($r['to'], 1) . ' 00:00:00'];
        $pay = [['Receipt', 'Date', 'Member', 'Phone', 'Amount', 'Paid by', 'Collected by', 'Status']];
        foreach (DB::fetchAll("SELECT p.receipt_no, DATE(p.paid_at) AS d, m.name, m.phone, p.amount + 0e0 AS a, p.method, u.name AS who, p.status FROM payments p JOIN members m ON m.id = p.member_id
                LEFT JOIN users u ON u.id = p.received_by WHERE p.gym_id = ? AND p.paid_at >= ? AND p.paid_at < ? ORDER BY p.paid_at", $span) as $p) {
            $pay[] = [(int) $p['receipt_no'], $p['d'], $p['name'], $p['phone'], $p['a'], payment_method_label($p['method']), $p['who'], $p['status'] === 'void' ? 'Cancelled' : 'OK'];
        }
        $exp = [['Date', 'What for', 'Amount', 'Paid by', 'Note']];
        foreach (DB::fetchAll('SELECT spent_on, category, amount + 0e0 AS a, method, note FROM expenses WHERE gym_id = ? AND voided_at IS NULL AND spent_on BETWEEN ? AND ? ORDER BY spent_on', [$g, $r['from'], $r['to']]) as $e) {
            $exp[] = [$e['spent_on'], $e['category'], $e['a'], payment_method_label($e['method']), $e['note']];
        }
        Sheet::download(Tenant::gym()['slug'] . '-' . $ym . '.xlsx', ['Summary' => $rows, 'Payments' => $pay, 'Expenses' => $exp]);
    }

    // ───────────── Excel and backup ─────────────

    public function backup(): void
    {
        Backup::daily(Tenant::id());
        view('money/backup', ['title' => 'Backup & Excel', 'files' => Backup::files(Tenant::id())]);
    }

    public function backupFile(string $day): void
    {
        if ($day === 'now') {
            audit('backup.downloaded', 'gym', Tenant::id());
            Sheet::download(Tenant::gym()['slug'] . '-' . today() . '.xlsx', Backup::sheets(Tenant::id()));
        }
        $file = Backup::path(Tenant::id(), $day) ?? throw new \App\Core\HttpException(404);
        audit('backup.downloaded', 'gym', Tenant::id(), ['day' => $day]);
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . Tenant::gym()['slug'] . '-' . $day . '.xlsx"');
        header('Content-Length: ' . filesize($file));
        readfile($file);
        exit;
    }

    private static function month(): string
    {
        $m = (string) Request::query('month', '');
        return preg_match('/^20\d\d-(0[1-9]|1[0-2])$/', $m) && $m <= date('Y-m') ? $m : date('Y-m');
    }

    private static function why(): string
    {
        $r = mb_substr(trim((string) Request::input('reason', '')), 0, 160);
        if (mb_strlen($r) < 3) {
            flash('error', 'Write why it is being cancelled.');
            back();
        }
        return $r;
    }
}
