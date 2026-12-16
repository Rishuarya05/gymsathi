<?php
declare(strict_types=1);

use App\Core\DB;
use App\Services\GymRegistration;

/**
 * A realistic demo gym for showing the product to gym owners.
 * Member phone numbers are made up (90000 1xxxx) — don't send them real WhatsApp messages.
 */
final class DemoSeeder
{
    private const NAMES = [
        ['Rahul Kumar', 'male'], ['Amit Jha', 'male'], ['Priya Kumari', 'female'], ['Sneha Singh', 'female'], ['Rohit Raj', 'male'],
        ['Ankit Mishra', 'male'], ['Pooja Sinha', 'female'], ['Vikash Yadav', 'male'], ['Neha Bharti', 'female'], ['Abhishek Anand', 'male'],
        ['Saurabh Choudhary', 'male'], ['Nikhil Thakur', 'male'], ['Ritika Jha', 'female'], ['Aditya Ranjan', 'male'], ['Shivam Pandey', 'male'],
        ['Kajal Kumari', 'female'], ['Manish Mandal', 'male'], ['Sonu Paswan', 'male'], ['Deepak Sah', 'male'], ['Anjali Verma', 'female'],
        ['Gaurav Mehta', 'male'], ['Ravi Prakash', 'male'], ['Sakshi Mishra', 'female'], ['Aman Gupta', 'male'], ['Ayush Raj', 'male'],
        ['Kunal Singh', 'male'], ['Tanya Sharma', 'female'], ['Harsh Raj', 'male'], ['Rupesh Yadav', 'male'], ['Prince Kumar', 'male'],
        ['Shruti Jha', 'female'], ['Mohit Sinha', 'male'], ['Sumit Chaudhary', 'male'], ['Vivek Anand', 'male'], ['Riya Kumari', 'female'],
        ['Arjun Thakur', 'male'], ['Nitin Kumar', 'male'], ['Sanjay Mandal', 'male'], ['Komal Singh', 'female'], ['Raj Aryan', 'male'],
        ['Satyam Pandey', 'male'], ['Ankita Bharti', 'female'], ['Prashant Jha', 'male'], ['Rakesh Sah', 'male'], ['Divya Raj', 'female'],
        ['Karan Malhotra', 'male'], ['Pankaj Tiwari', 'male'], ['Simran Kaur', 'female'],
    ];
    private const GOALS = ['Weight loss', 'Muscle gain', 'General fitness', 'Strength', 'Sports training'];

    /** @return array{phone:string,password:string} */
    public static function run(): array
    {
        mt_srand(2026);
        $phone = '9999900001';
        $password = 'demo1234';

        $ownerId = GymRegistration::register([
            'gym_name' => 'Iron Paradise Fitness', 'owner_name' => 'Demo Owner', 'phone' => $phone,
            'email' => null, 'city' => 'Bhagalpur', 'password' => $password,
        ]);
        $gymId = (int) DB::value('SELECT gym_id FROM users WHERE id = ?', [$ownerId]);
        $today = today();
        DB::update('gyms', [
            'address'       => 'Near Tilka Manjhi Chowk',
            'pincode'       => '812001',
            'created_at'    => date('Y-m-d H:i:s', strtotime('-5 days')),
            'trial_ends_at' => add_days($today, 9),
        ], 'id = ?', [$gymId]);
        DB::insert('membership_plans', [
            'gym_id' => $gymId, 'name' => 'Personal Training', 'duration_value' => 1, 'duration_unit' => 'month',
            'price' => 3000, 'admission_fee' => 0, 'description' => '12 sessions with a trainer', 'sort_order' => 9, 'created_at' => now(),
        ]);
        $plans = DB::fetchAll('SELECT * FROM membership_plans WHERE gym_id = ? ORDER BY sort_order', [$gymId]);
        $byName = array_column($plans, null, 'name');
        $pick = static function () use ($byName): array {
            $r = mt_rand(1, 100);
            return match (true) {
                $r <= 50 => $byName['Monthly'],
                $r <= 75 => $byName['Quarterly'],
                $r <= 88 => $byName['Half-yearly'],
                $r <= 95 => $byName['Yearly'],
                default  => $byName['Personal Training'],
            };
        };

        $payments = [];
        $memberIds = [];
        foreach (self::NAMES as $i => [$name, $gender]) {
            // Spread joining dates over the last ~10 months, a few joined this month
            $joined = add_days($today, -($i < 4 ? mt_rand(1, 9) : mt_rand(12, 300)));
            $memberId = DB::insert('members', [
                'gym_id' => $gymId, 'member_code' => sprintf('M-%04d', $i + 1), 'name' => $name,
                'phone' => '900001' . str_pad((string) (1000 + $i * 37), 4, '0', STR_PAD_LEFT), 'gender' => $gender,
                'dob' => sprintf('%d-%02d-%02d', mt_rand(1985, 2006), mt_rand(1, 12), mt_rand(1, 28)),
                'goal' => self::GOALS[array_rand(self::GOALS)], 'joined_on' => $joined, 'source' => 'counter',
                'blood_group' => ['B+', 'O+', 'A+', 'AB+', 'O-'][mt_rand(0, 4)],
                'health_notes' => mt_rand(1, 10) === 1 ? 'Mild knee pain — avoid heavy squats' : null,
                'created_by' => $ownerId, 'created_at' => $joined . ' 10:00:00',
            ]);
            $memberIds[] = $memberId;

            $start = $joined;
            $first = true;
            while ($start <= $today) {
                $plan = $pick();
                $end = plan_end_date($start, (int) $plan['duration_value'], $plan['duration_unit']);
                $admission = $first ? (float) $plan['admission_fee'] : 0.0;
                $discount = mt_rand(1, 8) === 1 ? 100.0 : 0.0;
                $total = (float) $plan['price'] + $admission - $discount;
                $paid = mt_rand(1, 7) === 1 ? round($total * mt_rand(5, 8) / 10, -1) : $total;
                // Older partial payments usually got cleared later
                $settledLater = $paid < $total && $end < add_days($today, -20) && mt_rand(1, 3) > 1;

                $msId = DB::insert('memberships', [
                    'gym_id' => $gymId, 'member_id' => $memberId, 'plan_id' => $plan['id'], 'plan_name' => $plan['name'],
                    'start_date' => $start, 'end_date' => $end, 'price' => $plan['price'], 'admission_fee' => $admission,
                    'discount' => $discount, 'total_amount' => $total, 'amount_paid' => $settledLater ? $total : $paid,
                    'created_by' => $ownerId, 'created_at' => $start . ' 09:00:00',
                ]);
                $payments[] = self::payment($gymId, $memberId, $msId, $paid, $start, $ownerId);
                if ($settledLater) {
                    $payments[] = self::payment($gymId, $memberId, $msId, $total - $paid, add_days($start, mt_rand(7, 20)), $ownerId);
                }

                $first = false;
                $start = add_days($end, 1);
                if (mt_rand(1, 100) > 82) {
                    break; // member stopped coming
                }
            }
        }

        // Receipts numbered in date order, like real life
        usort($payments, static fn($a, $b) => strcmp($a['paid_at'], $b['paid_at']));
        $receipt = 0;
        foreach ($payments as $p) {
            if ($p['paid_at'] > now()) {
                $p['paid_at'] = date('Y-m-d H:i:s', max(strtotime(today()), time() - mt_rand(5, 120) * 60)); // paid earlier today
            }
            $ms = $p['_ms'];
            unset($p['_ms']);
            $p['receipt_no'] = ++$receipt;
            $pid = DB::insert('payments', $p);
            DB::insert('payment_allocations', ['gym_id' => $gymId, 'payment_id' => $pid, 'membership_id' => $ms, 'amount' => $p['amount']]);
        }
        // Paid amount on every bill = what its payments actually cover
        DB::query(
            'UPDATE memberships ms SET amount_paid = (SELECT COALESCE(SUM(a.amount),0) FROM payment_allocations a
               JOIN payments p ON p.id = a.payment_id WHERE a.membership_id = ms.id AND p.status = \'completed\')
             WHERE ms.gym_id = ?',
            [$gymId]
        );
        DB::query('INSERT INTO gym_counters (gym_id, name, value) VALUES (?, \'receipt\', ?), (?, \'member\', ?)
                   ON DUPLICATE KEY UPDATE value = VALUES(value)', [$gymId, $receipt, $gymId, count(self::NAMES)]);

        // Keep each member's expiry, start and dues in sync
        DB::query(
            "UPDATE members m SET
                due_amount = (SELECT COALESCE(SUM(ms.total_amount - ms.amount_paid), 0) FROM memberships ms WHERE ms.member_id = m.id AND ms.status = 'active'),
                expires_on = (SELECT MAX(ms.valid_till) FROM memberships ms WHERE ms.member_id = m.id AND ms.status = 'active'),
                starts_on = (SELECT MIN(ms.start_date) FROM memberships ms WHERE ms.member_id = m.id AND ms.status = 'active' AND ms.valid_till >= ?),
                current_plan_id = (SELECT ms.plan_id FROM memberships ms WHERE ms.member_id = m.id AND ms.status = 'active' ORDER BY ms.valid_till DESC, ms.id DESC LIMIT 1)
             WHERE m.gym_id = ?",
            [$today, $gymId]
        );

        // Four weeks of visits: most members come 3 to 5 days a week, mornings and evenings. Two regulars stopped
        // coming 10 days ago (they show up under "Stopped coming"). Today's visits are earlier than now.
        $hours = [5, 6, 6, 7, 7, 7, 8, 8, 9, 17, 18, 18, 19, 19, 19, 20, 20, 21];
        $active = DB::fetchAll('SELECT id FROM members WHERE gym_id = ? AND expires_on >= ? ORDER BY id', [$gymId, $today]);
        foreach ($active as $k => $m) {
            $often = mt_rand(45, 80);
            $usual = $hours[array_rand($hours)];
            $stopped = $k < 2 ? 10 : 0;
            for ($day = 27; $day >= $stopped; $day--) {
                if (mt_rand(1, 100) > $often) {
                    continue;
                }
                $h = max(5, min(21, $usual + mt_rand(-1, 1)));
                $at = add_days($today, -$day) . sprintf(' %02d:%02d:00', $h, mt_rand(0, 59));
                if ($at > now()) {
                    continue;
                }
                DB::insert('attendance', ['gym_id' => $gymId, 'member_id' => $m['id'], 'checked_in_at' => $at, 'method' => $k % 3 ? 'wifi' : 'manual', 'was_expired' => 0, 'created_by' => $k % 3 ? null : $ownerId]);
            }
        }

        // The month's running costs, and the same last month
        foreach ([0, 1] as $back) {
            $ym = date('Y-m', strtotime("first day of -{$back} month"));
            foreach ([['Rent', 6000, 1, 'bank'], ['Salary', 5000, 1, 'cash'], ['Electricity', 1800, 5, 'upi'], ['Cleaning', 600, 3, 'cash'], ['Repairs', 400, 12, 'cash']] as [$cat, $amt, $day, $how]) {
                $on = $ym . sprintf('-%02d', $day);
                if ($on <= $today) {
                    DB::insert('expenses', ['gym_id' => $gymId, 'spent_on' => $on, 'category' => $cat, 'amount' => $amt, 'method' => $how, 'repeats' => 0, 'created_by' => $ownerId, 'created_at' => $on . ' 11:00:00']);
                }
            }
        }

        // A running offer, a class, a few shop items and sales, and people who asked about joining
        DB::insert('offers', ['gym_id' => $gymId, 'name' => 'New year offer', 'kind' => 'percent', 'value' => 10, 'plan_id' => $byName['Quarterly']['id'], 'ends_on' => add_days($today, 20), 'created_by' => $ownerId, 'created_at' => now()]);
        DB::insert('gym_classes', ['gym_id' => $gymId, 'name' => 'Zumba', 'trainer' => 'Riya', 'days' => '1,3,5', 'starts_at' => '18:30:00', 'minutes' => 45, 'seats' => 15, 'created_at' => now()]);
        foreach ([['Water bottle 1 L', 20, 40], ['Whey protein scoop', 80, null], ['Gym gloves', 350, 6]] as $i => [$item, $price, $stock]) {
            $pid = DB::insert('products', ['gym_id' => $gymId, 'name' => $item, 'price' => $price, 'stock' => $stock, 'created_at' => now()]);
            for ($s = 0; $s < 6 - $i * 2; $s++) {
                DB::insert('sales', ['gym_id' => $gymId, 'product_id' => $pid, 'item' => $item, 'qty' => 1, 'amount' => $price, 'method' => $s % 2 ? 'upi' : 'cash', 'sold_by' => $ownerId, 'sold_at' => add_days($today, -mt_rand(0, 12)) . ' 19:10:00']);
            }
        }
        foreach ([['Vivek Kumar', '9000030101', 'walkin', 0], ['Nisha Singh', '9000030102', 'website', 1], ['Arun Yadav', '9000030103', 'phone', 3]] as [$n, $p, $src, $later]) {
            DB::insert('enquiries', ['gym_id' => $gymId, 'name' => $n, 'phone' => $p, 'source' => $src, 'follow_on' => add_days($today, $later), 'note' => $src === 'website' ? 'Asked about the ladies batch' : null, 'created_at' => date('Y-m-d H:i:s', strtotime('-' . ($later + 1) . ' days'))]);
        }

        // What happened lately, for the activity list
        foreach (DB::fetchAll("SELECT p.id, p.amount, p.method, p.paid_at, m.name FROM payments p JOIN members m ON m.id = p.member_id WHERE p.gym_id = ? ORDER BY p.paid_at DESC LIMIT 8", [$gymId]) as $p) {
            DB::insert('activity_log', ['gym_id' => $gymId, 'user_id' => $ownerId, 'action' => 'payment.collected', 'entity_type' => 'payment', 'entity_id' => $p['id'],
                'details' => json_encode(['amount' => (float) $p['amount'], 'method' => $p['method']]), 'created_at' => $p['paid_at']]);
        }
        $expired = DB::fetchAll('SELECT id FROM members WHERE gym_id = ? AND expires_on < ? AND expires_on >= ? LIMIT 3', [$gymId, $today, add_days($today, -40)]);
        foreach ($expired as $k => $m) {
            DB::insert('attendance', ['gym_id' => $gymId, 'member_id' => $m['id'], 'checked_in_at' => add_days($today, -$k - 1) . ' 07:15:00', 'method' => 'manual', 'was_expired' => 1, 'created_by' => $ownerId]);
        }

        // Two people waiting in "Join requests"
        foreach ([['Aditi Kumari', 'female', 'Weight loss', 'Quarterly'], ['Rajat Singh', 'male', 'Muscle gain', 'Monthly']] as $k => [$n, $g, $goal, $planName]) {
            DB::insert('join_requests', [
                'gym_id' => $gymId, 'name' => $n, 'phone' => '9000020' . (101 + $k), 'gender' => $g, 'goal' => $goal,
                'dob' => '2001-0' . (3 + $k) . '-14', 'emergency_name' => 'Parent', 'preferred_plan_id' => $byName[$planName]['id'],
                'consent_at' => now(), 'status' => 'pending', 'created_at' => date('Y-m-d H:i:s', strtotime('-' . (2 + $k * 5) . ' hours')),
            ]);
        }

        // A week of reminders already sent on WhatsApp, so the Reminders history isn't empty
        $kinds = ['renew_soon', 'renew_soon', 'dues', 'renew_after', 'birthday', 'renew_today'];
        $some = DB::fetchAll('SELECT id, name, expires_on FROM members WHERE gym_id = ? ORDER BY RAND(11) LIMIT 9', [$gymId]);
        foreach ($some as $k => $m) {
            $when = date('Y-m-d H:i:s', strtotime('-' . (1 + intdiv($k, 2)) . ' days 10:' . sprintf('%02d', 5 + $k * 4)));
            $kind = $kinds[$k % count($kinds)];
            // Same keys the reminder engine uses, so these count as "already reminded"
            $ref = match ($kind) {
                'renew_soon', 'renew_today', 'renew_after' => (string) ($m['expires_on'] ?? 'demo-' . $k),
                'birthday' => substr($when, 0, 4),
                default    => substr($when, 0, 10),
            };
            DB::insert('reminders', [
                'gym_id' => $gymId, 'member_id' => $m['id'], 'kind' => $kind, 'ref' => $ref,
                'due_on' => substr($when, 0, 10), 'status' => 'sent', 'channel' => 'whatsapp',
                'message' => 'Hi ' . first_name($m['name']) . ', a reminder from Iron Paradise Fitness.',
                'sent_at' => $when, 'sent_by' => $ownerId, 'created_at' => $when,
            ]);
        }

        // A member who paid by UPI from their link and is waiting for the gym to confirm
        $claimer = DB::fetch(
            "SELECT m.id FROM members m WHERE m.gym_id = ? AND m.due_amount = 0 AND m.expires_on BETWEEN ? AND ? ORDER BY m.id LIMIT 1",
            [$gymId, $today, add_days($today, 5)]
        );
        if ($claimer) {
            DB::insert('payment_claims', [
                'gym_id' => $gymId, 'member_id' => $claimer['id'], 'kind' => 'renew', 'plan_id' => $byName['Monthly']['id'],
                'admission' => 0, 'dues_included' => 0, 'amount' => $byName['Monthly']['price'], 'status' => 'pending',
                'created_at' => date('Y-m-d H:i:s', time() - 14 * 60),
            ]);
        }

        return ['phone' => $phone, 'password' => $password];
    }

    private static function payment(int $gymId, int $memberId, int $msId, float $amount, string $date, int $by): array
    {
        $r = mt_rand(1, 100);
        return [
            'gym_id' => $gymId, 'member_id' => $memberId, 'amount' => $amount,
            'method' => $r <= 55 ? 'upi' : ($r <= 95 ? 'cash' : 'card'),
            'status' => 'completed', 'source' => 'counter',
            'paid_at' => $date . sprintf(' %02d:%02d:00', mt_rand(6, 20), mt_rand(0, 59)),
            'received_by' => $by, 'created_at' => $date . ' 12:00:00', '_ms' => $msId,
        ];
    }
}
