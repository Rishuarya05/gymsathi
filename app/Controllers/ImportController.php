<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Session;
use App\Core\Tenant;
use App\Services\MemberImport;

/** Bring existing members in from Excel, CSV or a pasted list: check first, then save. */
final class ImportController
{
    public function form(): void
    {
        view('members/import', ['title' => 'Import members', 'plan' => null]);
    }

    /** Step 1: read the list and show what would be added. */
    public function check(): void
    {
        try {
            $plan = MemberImport::plan(MemberImport::read(Request::file('file'), (string) ($_POST['pasted'] ?? '')));
        } catch (\RuntimeException $e) {
            back_with_errors(['file' => $e->getMessage()], $e->getMessage());
        }
        Session::put('import', ['gym' => Tenant::id(), 'ready' => $plan['ready']]);
        view('members/import', ['title' => 'Import members', 'plan' => $plan]);
    }

    /** Step 2: save what was shown. */
    public function save(): void
    {
        $import = Session::get('import');
        Session::forget('import'); // pressing the button twice never adds people twice
        if (!is_array($import) || ($import['gym'] ?? 0) !== Tenant::id() || empty($import['ready'])) {
            flash('info', 'That list was already imported, or it expired. Your members are here.');
            redirect('/members');
        }
        $room = Tenant::memberRoom();
        if ($room !== null && count($import['ready']) > $room) {
            flash('error', 'Your plan has room for ' . $room . ' more members and this list has ' . count($import['ready']) . '. Move to a bigger plan in Subscription, or import a shorter list.');
            redirect('/members/import');
        }
        $n = MemberImport::save($import['ready']);
        flash('success', $n . ' ' . plural($n, 'member') . ' added. Their reminders start by themselves.');
        redirect('/members');
    }
}
