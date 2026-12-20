<?php
/**
 * Data dashboard (BACA SAHAJA).
 * Semua fungsi di sini hanya menjalankan SELECT melalui PDO prepared statements.
 * Tiada bil, bayaran, resit atau rekod lain dicipta, diubah atau dipadam.
 */

const DASH_BULAN = [1 => 'Januari', 'Februari', 'Mac', 'April', 'Mei', 'Jun', 'Julai', 'Ogos', 'September', 'Oktober', 'November', 'Disember'];
const DASH_BULAN_PENDEK = [1 => 'Jan', 'Feb', 'Mac', 'Apr', 'Mei', 'Jun', 'Jul', 'Ogo', 'Sep', 'Okt', 'Nov', 'Dis'];
const DASH_HAMPIR_HARI = 60;   // sama seperti tab "Hampir Tamat" dalam Pengurusan Sewaan

/** Label status bayaran (BM) untuk status_badge(). */
const DASH_PAY_STATUS = [
    'successful' => 'Berjaya', 'under_review' => 'Dalam Semakan', 'pending' => 'Menunggu',
    'rejected' => 'Ditolak', 'failed' => 'Gagal',
];
const DASH_PAY_METHOD = ['online' => 'Dalam Talian', 'bank_transfer' => 'Pindahan Bank', 'counter' => 'Kaunter', 'cheque' => 'Cek'];

/** Baki bil = (sewa + caj lewat) - bayaran berjaya yang diperuntukkan kepada bil itu. */
const DASH_SQL_BALANCE = "(b.amount + b.late_charge - IFNULL((SELECT SUM(a.amount) FROM payment_allocations a
        JOIN payments py ON py.id = a.payment_id WHERE a.bill_id = b.id AND py.status = 'successful'), 0))";

function dash_bulan($date, $short = false)
{
    $t = is_int($date) ? $date : strtotime($date);
    return ($short ? DASH_BULAN_PENDEK : DASH_BULAN)[(int)date('n', $t)] . ' ' . date('Y', $t);
}
function dash_num($n) { return number_format((float)$n); }
function dash_pct($part, $whole) { return $whole > 0 ? round($part / $whole * 100, 1) : 0.0; }

/** Kiraan premis mengikut status. */
function dash_premis()
{
    $r = db_row("SELECT COUNT(*) AS total, SUM(status = 'rented') AS rented, SUM(status = 'vacant') AS vacant,
                        SUM(status = 'maintenance') AS maintenance, SUM(status = 'inactive') AS inactive,
                        SUM(YEAR(created_at) = YEAR(CURDATE())) AS new_year
                   FROM premises");
    return array_map('intval', $r ?: []);
}

/** Kiraan sewaan untuk senarai tindakan. */
function dash_sewaan()
{
    $r = db_row("SELECT SUM(status = 'active' AND start_date <= CURDATE() AND end_date >= CURDATE()) AS active,
                        SUM(status = 'active' AND end_date BETWEEN CURDATE() AND CURDATE() + INTERVAL " . DASH_HAMPIR_HARI . " DAY) AS expiring,
                        SUM(status = 'pending') AS pending
                   FROM rentals");
    return array_map('intval', $r ?: []);
}

/**
 * Tunggakan: bil belum/separa bayar yang telah melepasi tarikh akhir.
 * $olderThanMonths: hanya bil yang lewat lebih daripada N bulan.
 */
function dash_tunggakan($olderThanMonths = 0)
{
    $extra = $olderThanMonths > 0 ? ' AND b.due_date < CURDATE() - INTERVAL ' . (int)$olderThanMonths . ' MONTH' : '';
    $r = db_row("SELECT COUNT(DISTINCT b.rental_id) AS accounts, COUNT(*) AS bills, IFNULL(SUM(" . DASH_SQL_BALANCE . "), 0) AS amount
                   FROM rental_bills b
                  WHERE b.status IN ('unpaid', 'partial') AND b.due_date < CURDATE()" . $extra);
    return ['accounts' => (int)$r['accounts'], 'bills' => (int)$r['bills'], 'amount' => (float)$r['amount']];
}

/** Kutipan (bayaran berjaya) dalam julat tarikh [dari, hingga). */
function dash_kutipan($from, $to)
{
    $r = db_row("SELECT COUNT(*) AS n, IFNULL(SUM(amount), 0) AS amount FROM payments
                  WHERE status = 'successful' AND paid_at >= ? AND paid_at < ?", [$from, $to]);
    return ['n' => (int)$r['n'], 'amount' => (float)$r['amount']];
}

/**
 * Prestasi kutipan bagi bil setiap bulan: jumlah bil dikeluarkan berbanding
 * jumlah yang telah dijelaskan (bayaran berjaya) bagi bil bulan tersebut.
 */
function dash_prestasi($months = 6)
{
    $first = date('Y-m-01', strtotime('-' . ($months - 1) . ' months', strtotime(date('Y-m-01'))));
    $rows = db_run("SELECT b.bill_month, SUM(b.amount + b.late_charge) AS billed,
                           SUM(IFNULL((SELECT SUM(a.amount) FROM payment_allocations a JOIN payments py ON py.id = a.payment_id
                                        WHERE a.bill_id = b.id AND py.status = 'successful'), 0)) AS paid
                      FROM rental_bills b
                     WHERE b.status <> 'cancelled' AND b.bill_month >= ? AND b.bill_month <= ?
                     GROUP BY b.bill_month", [$first, date('Y-m-01')])->fetchAll();
    $by = [];
    foreach ($rows as $r) $by[$r['bill_month']] = $r;
    $out = [];
    for ($i = 0; $i < $months; $i++) {
        $m = date('Y-m-01', strtotime("+$i months", strtotime($first)));
        $billed = (float)($by[$m]['billed'] ?? 0);
        $paid = min((float)($by[$m]['paid'] ?? 0), $billed);
        $out[] = ['month' => $m, 'billed' => $billed, 'paid' => $paid];
    }
    return $out;
}

/** Bayaran terkini (semua status) bersama premis & bil. $ownerId: hadkan kepada sewaan pemilik ini. */
function dash_bayaran_terkini($limit, $ownerId = null, array $statuses = [], $methodCounterTodayOnly = false)
{
    $w = []; $p = [];
    if ($ownerId !== null) { $w[] = 'r.owner_id = ?'; $p[] = (int)$ownerId; }
    if ($statuses) { $w[] = 'py.status IN (' . implode(',', array_fill(0, count($statuses), '?')) . ')'; array_push($p, ...$statuses); }
    if ($methodCounterTodayOnly) $w[] = "py.method = 'counter' AND py.status = 'successful' AND DATE(py.paid_at) = CURDATE()";
    $sql = "SELECT py.id, py.payment_ref, py.method, py.channel, py.amount, py.status, py.paid_at, py.created_at, py.rejection_reason,
                   rc.receipt_no, r.account_no, r.business_name, p.lot_no, l.name AS location,
                   (SELECT GROUP_CONCAT(b.bill_month ORDER BY b.bill_month SEPARATOR ',') FROM payment_allocations a
                      JOIN rental_bills b ON b.id = a.bill_id WHERE a.payment_id = py.id) AS bill_months
              FROM payments py
              JOIN rentals r   ON r.id = py.rental_id
              JOIN premises p  ON p.id = r.premise_id
              JOIN locations l ON l.id = p.location_id
              LEFT JOIN receipts rc ON rc.payment_id = py.id AND rc.cancelled_at IS NULL"
         . ($w ? ' WHERE ' . implode(' AND ', $w) : '')
         . ' ORDER BY COALESCE(py.paid_at, py.created_at) DESC, py.id DESC LIMIT ' . (int)$limit;
    return db_run($sql, $p)->fetchAll();
}

/** "Disember 2026" / "Nov – Dis 2026" daripada senarai bulan bil. */
function dash_bil_label($csv, $short = true)
{
    $ms = array_filter(explode(',', (string)$csv));
    if (!$ms) return '—';
    if (count($ms) === 1) return dash_bulan($ms[0], $short);
    $a = strtotime(reset($ms)); $b = strtotime(end($ms));
    return DASH_BULAN_PENDEK[(int)date('n', $a)] . (date('Y', $a) !== date('Y', $b) ? ' ' . date('Y', $a) : '')
         . ' – ' . DASH_BULAN_PENDEK[(int)date('n', $b)] . ' ' . date('Y', $b);
}
function dash_pay_label($py) { return $py['receipt_no'] ?: $py['payment_ref']; }
function dash_pay_method($py) { return $py['channel'] ?: (DASH_PAY_METHOD[$py['method']] ?? $py['method']); }
function dash_pay_date($py, $fmt = 'd/m/Y') { return date($fmt, strtotime($py['paid_at'] ?: $py['created_at'])); }

/** Bilangan notifikasi belum dibaca bagi pengguna. */
function dash_unread($uid)
{
    return (int)db_value('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND read_at IS NULL', [(int)$uid]);
}
