<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;
use App\Core\Tenant;
use App\Models\JoinRequest;
use App\Models\Member;

/** Turns a filled join form into a member, whether staff tapped Approve or it happened by itself. */
final class Joining
{
    /** Runs inside the gym (see Tenant::run). $by is the staff member, or null when automatic. */
    public static function approve(array $req, ?int $by): array
    {
        if ($req['kind'] === 'details' && $req['member_id']) {
            return self::applyDetails($req, $by);
        }
        if (Tenant::memberRoom() === 0) {
            throw new \RuntimeException(Tenant::FULL);
        }
        $memberId = DB::transaction(function () use ($req, $by) {
            if (DB::value('SELECT status FROM join_requests WHERE id = ? AND gym_id = ? FOR UPDATE', [$req['id'], Tenant::id()]) !== 'pending') {
                throw new \RuntimeException('This request was already handled.');
            }
            $memberId = Member::create([
                'member_code'     => Counter::memberCode(Tenant::id()),
                'name'            => $req['name'],
                'phone'           => $req['phone'],
                'email'           => $req['email'],
                'gender'          => $req['gender'],
                'dob'             => $req['dob'],
                'address'         => $req['address'],
                'photo_path'      => $req['photo_path'],
                'blood_group'     => $req['blood_group'],
                'emergency_name'  => $req['emergency_name'],
                'emergency_phone' => $req['emergency_phone'],
                'health_notes'    => $req['health_notes'],
                'goal'            => $req['goal'],
                'joined_on'       => today(),
                'source'          => 'join_link',
                'referred_by'     => $req['referred_by'],
                'created_by'      => $by,
                'created_at'      => now(),
            ]);
            JoinRequest::updateById($req['id'], [
                'status' => 'approved', 'reviewed_by' => $by, 'reviewed_at' => now(), 'member_id' => $memberId,
            ]);
            audit('join_request.approved', 'member', $memberId, ['name' => $req['name'], 'automatic' => $by === null]);
            // If they turned on notifications while waiting, those now belong to the member
            DB::query(
                "UPDATE IGNORE push_subscriptions SET owner = CONCAT('m:', ?), member_id = ?, join_request_id = NULL
                  WHERE gym_id = ? AND join_request_id = ?",
                [$memberId, $memberId, Tenant::id(), $req['id']]
            );
            DB::query('DELETE FROM push_subscriptions WHERE gym_id = ? AND join_request_id = ?', [Tenant::id(), $req['id']]);
            return $memberId;
        });
        return Member::find($memberId);
    }

    public const DETAILS = ['name', 'phone', 'email', 'gender', 'dob', 'address', 'blood_group', 'emergency_name', 'emergency_phone', 'health_notes', 'goal'];

    /** An existing member filled in their own details: update them. Boxes they left empty change nothing. */
    private static function applyDetails(array $req, ?int $by): array
    {
        $member = Member::findOrFail($req['member_id']);
        $new = array_filter(array_intersect_key($req, array_flip(self::DETAILS)), static fn($v) => $v !== null && $v !== '');
        if ($req['photo_path']) {
            $new['photo_path'] = $req['photo_path'];
        }
        DB::transaction(static function () use ($req, $member, $new, $by) {
            if (DB::value('SELECT status FROM join_requests WHERE id = ? AND gym_id = ? FOR UPDATE', [$req['id'], Tenant::id()]) !== 'pending') {
                throw new \RuntimeException('This request was already handled.');
            }
            Member::updateById($member['id'], $new);
            JoinRequest::updateById($req['id'], ['status' => 'approved', 'reviewed_by' => $by, 'reviewed_at' => now()]);
            audit('member.updated', 'member', (int) $member['id'], ['name' => $member['name'], 'by_member' => true]);
        });
        if ($req['photo_path'] && $member['photo_path']) {
            \App\Core\Upload::delete($member['photo_path']);
        }
        return Member::find($member['id']);
    }

    /** The one member this form clearly belongs to: same number, and a first name that fits. */
    public static function sameMember(int $gymId, string $phone, string $name): ?array
    {
        $first = static fn(string $n): string => metaphone(first_name(mb_strtolower($n)));
        $same = array_values(array_filter(
            DB::fetchAll('SELECT * FROM members WHERE gym_id = ? AND phone = ? AND is_archived = 0', [$gymId, $phone]),
            static fn($m) => $first($m['name']) !== '' && $first($m['name']) === $first($name)
        ));
        return count($same) === 1 ? $same[0] : null;
    }

    /** Someone with this number is (or was) a member: a person should look, so no duplicates are made. */
    public static function needsALook(int $gymId, string $phone): bool
    {
        return (bool) DB::value('SELECT 1 FROM members WHERE gym_id = ? AND phone = ? LIMIT 1', [$gymId, $phone]);
    }
}
