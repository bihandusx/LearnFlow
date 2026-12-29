<?php
/**
 * Parent–teacher meeting requests.
 *
 * Workflow (meeting_requests.meeting_status):
 *
 *   parent requests ──► pending ──► confirmed ──► completed
 *                          │  ▲          │
 *                          │  └─ parent accepts new time
 *                          ├──► rescheduled (staff proposes another time)
 *                          └──► declined (staff gives a reason)
 *   parent may cancel while pending / rescheduled / confirmed ──► cancelled
 *
 * Recipients are limited to staff who actually teach or coordinate the
 * child's courses (ParentRepository::staffForChild).
 */
final class MeetingRepository
{
    public const OPEN_STATUSES = ['pending', 'rescheduled', 'confirmed'];

    public static function forParent(mysqli $conn, int $parentId, int $studentId): array
    {
        return Db::all(
            $conn,
            "SELECT m.*, u.fullname AS recipient_name, u.role AS recipient_role
               FROM meeting_requests m
               JOIN user_accounts u ON u.user_id = m.recipient_user_id
              WHERE m.parent_id = ? AND m.student_id = ?
              ORDER BY FIELD(m.meeting_status, 'rescheduled', 'pending', 'confirmed', 'completed', 'declined', 'cancelled'),
                       COALESCE(m.confirmed_datetime, TIMESTAMP(m.preferred_date, m.preferred_time)) DESC",
            [$parentId, $studentId]
        );
    }

    /** Requests addressed to a teacher / coordinator. $filter: open | past | all */
    public static function inboxFor(mysqli $conn, int $staffId, string $filter = 'open'): array
    {
        $where = [
            'open' => "AND m.meeting_status IN ('pending','rescheduled','confirmed')",
            'past' => "AND m.meeting_status IN ('completed','declined','cancelled')",
        ][$filter] ?? '';

        return Db::all(
            $conn,
            "SELECT m.*, pu.fullname AS parent_name, pu.email AS parent_email, pu.phone AS parent_phone,
                    su.fullname AS student_name, s.registration_no
               FROM meeting_requests m
               JOIN user_accounts pu ON pu.user_id = m.parent_id
               JOIN user_accounts su ON su.user_id = m.student_id
               JOIN students s ON s.student_id = m.student_id
              WHERE m.recipient_user_id = ? $where
              ORDER BY FIELD(m.meeting_status, 'pending', 'rescheduled', 'confirmed', 'completed', 'declined', 'cancelled'),
                       COALESCE(m.confirmed_datetime, TIMESTAMP(m.preferred_date, m.preferred_time))",
            [$staffId]
        );
    }

    public static function counts(mysqli $conn, int $staffId): array
    {
        $rows = Db::all($conn, 'SELECT meeting_status, COUNT(*) AS n FROM meeting_requests WHERE recipient_user_id = ? GROUP BY meeting_status', [$staffId]);
        return array_column($rows, 'n', 'meeting_status');
    }

    /** Parent creates a request. Returns the new id. Throws RuntimeException on rule violations. */
    public static function create(mysqli $conn, int $parentId, int $studentId, array $d): int
    {
        $allowed = array_map('intval', array_column(ParentRepository::staffForChild($conn, $studentId), 'user_id'));
        if (!in_array((int) $d['recipient_user_id'], $allowed, true)) {
            throw new RuntimeException('Please choose one of your child\'s teachers or coordinators.');
        }
        if (strtotime($d['preferred_date'] . ' ' . $d['preferred_time']) < time() + 3600) {
            throw new RuntimeException('Please choose a time at least one hour from now.');
        }

        $id = Db::insert(
            $conn,
            'INSERT INTO meeting_requests (parent_id, student_id, recipient_user_id, subject, reason, preferred_date, preferred_time, meeting_mode)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [$parentId, $studentId, (int) $d['recipient_user_id'], $d['subject'], $d['reason'] ?: null, $d['preferred_date'], $d['preferred_time'], $d['meeting_mode']]
        );

        $studentName = (string) Db::value($conn, 'SELECT fullname FROM user_accounts WHERE user_id = ?', [$studentId]);
        $folder = Db::value($conn, 'SELECT role FROM user_accounts WHERE user_id = ?', [(int) $d['recipient_user_id']]) === 'Teacher' ? 'teacher' : 'coordinator';
        Notifier::send(
            $conn,
            (int) $d['recipient_user_id'],
            'New meeting request',
            Auth::name() . " (parent of $studentName) requested a meeting on " . format_date($d['preferred_date']) . ': ' . $d['subject'],
            "$folder/meetings.php"
        );
        AuditLog::record($conn, 'meeting_requested', 'meeting_request', $id, 'Meeting requested: ' . $d['subject']);
        return $id;
    }

    public static function cancelByParent(mysqli $conn, int $parentId, int $meetingId): void
    {
        $m = Db::one($conn, 'SELECT * FROM meeting_requests WHERE meeting_request_id = ? AND parent_id = ?', [$meetingId, $parentId]);
        if (!$m || !in_array($m['meeting_status'], self::OPEN_STATUSES, true)) {
            throw new RuntimeException('This meeting can no longer be cancelled.');
        }
        Db::exec($conn, "UPDATE meeting_requests SET meeting_status = 'cancelled' WHERE meeting_request_id = ?", [$meetingId]);
        Notifier::send($conn, (int) $m['recipient_user_id'], 'Meeting cancelled', 'The parent cancelled the meeting: ' . $m['subject']);
        AuditLog::record($conn, 'meeting_cancelled', 'meeting_request', $meetingId, 'Cancelled by parent');
    }

    /** Parent accepts the new time proposed by the teacher. */
    public static function acceptReschedule(mysqli $conn, int $parentId, int $meetingId): void
    {
        $m = Db::one($conn, "SELECT * FROM meeting_requests WHERE meeting_request_id = ? AND parent_id = ? AND meeting_status = 'rescheduled'", [$meetingId, $parentId]);
        if (!$m) {
            throw new RuntimeException('There is no proposed time to accept.');
        }
        Db::exec($conn, "UPDATE meeting_requests SET meeting_status = 'confirmed' WHERE meeting_request_id = ?", [$meetingId]);
        Notifier::send($conn, (int) $m['recipient_user_id'], 'Meeting time accepted', 'The parent accepted ' . format_datetime($m['confirmed_datetime']) . ' for: ' . $m['subject']);
        AuditLog::record($conn, 'meeting_accepted', 'meeting_request', $meetingId, 'Parent accepted proposed time');
    }

    /**
     * Teacher / coordinator response.
     * $action: confirm | reschedule | decline | complete
     * $d: confirmed_date, confirmed_time, location_or_link, response_note
     */
    public static function respond(mysqli $conn, int $staffId, int $meetingId, string $action, array $d): void
    {
        $m = Db::one($conn, 'SELECT * FROM meeting_requests WHERE meeting_request_id = ? AND recipient_user_id = ?', [$meetingId, $staffId]);
        if (!$m) {
            throw new RuntimeException('Meeting request not found.');
        }

        $note = trim((string) ($d['response_note'] ?? ''));
        $place = trim((string) ($d['location_or_link'] ?? ''));

        switch ($action) {
            case 'confirm':
                if ($m['meeting_status'] !== 'pending') {
                    throw new RuntimeException('Only pending requests can be confirmed.');
                }
                if ($place === '') {
                    throw new RuntimeException($m['meeting_mode'] === 'online' ? 'Please add the meeting link.' : 'Please add the meeting location.');
                }
                $when = $m['preferred_date'] . ' ' . $m['preferred_time'];
                $status = 'confirmed';
                $message = 'Your meeting "' . $m['subject'] . '" is confirmed for ' . format_datetime($when) . '.';
                break;

            case 'reschedule':
                if (!in_array($m['meeting_status'], ['pending', 'confirmed', 'rescheduled'], true)) {
                    throw new RuntimeException('This meeting can no longer be rescheduled.');
                }
                $when = trim(($d['confirmed_date'] ?? '') . ' ' . ($d['confirmed_time'] ?? ''));
                if (!strtotime($when) || strtotime($when) < time()) {
                    throw new RuntimeException('Please propose a future date and time.');
                }
                if ($place === '') {
                    throw new RuntimeException('Please add the meeting location or link.');
                }
                $status = 'rescheduled';
                $message = 'A new time was proposed for "' . $m['subject'] . '": ' . format_datetime($when) . '. Please accept it in Meeting Requests.';
                break;

            case 'decline':
                if (!in_array($m['meeting_status'], ['pending', 'rescheduled'], true)) {
                    throw new RuntimeException('This request can no longer be declined.');
                }
                if ($note === '') {
                    throw new RuntimeException('Please give a short reason when declining.');
                }
                $when = null;
                $status = 'declined';
                $message = 'Your meeting request "' . $m['subject'] . '" was declined: ' . $note;
                break;

            case 'complete':
                if ($m['meeting_status'] !== 'confirmed') {
                    throw new RuntimeException('Only confirmed meetings can be marked as completed.');
                }
                $when = $m['confirmed_datetime'];
                $place = $m['location_or_link'] ?? '';
                $status = 'completed';
                $message = 'The meeting "' . $m['subject'] . '" was marked as completed.' . ($note !== '' ? " Notes: $note" : '');
                break;

            default:
                throw new RuntimeException('Unknown action.');
        }

        Db::exec(
            $conn,
            'UPDATE meeting_requests
                SET meeting_status = ?, confirmed_datetime = ?, location_or_link = ?, response_note = COALESCE(?, response_note),
                    responded_by = ?, responded_at = NOW()
              WHERE meeting_request_id = ?',
            [$status, $when, $place !== '' ? $place : null, $note !== '' ? $note : null, $staffId, $meetingId]
        );

        Notifier::send($conn, (int) $m['parent_id'], 'Meeting ' . $status, $message, 'parent/meetings.php');
        AuditLog::record($conn, 'meeting_' . $status, 'meeting_request', $meetingId, ucfirst($action) . 'ed by staff');
    }
}
