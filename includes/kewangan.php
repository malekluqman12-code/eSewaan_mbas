<?php
/**
 * Kewangan: bil sewa, bayaran, pengesahan, resit dan tunggakan (pangkalan data).
 *
 * ANDAIAN PROTOTAIP — tertakluk kepada pengesahan pihak MBAS:
 *  - Bil dijana sekali sebulan bagi setiap sewaan Aktif yang meliputi bulan tersebut (kadar penuh).
 *  - Tarikh akhir bayaran: tetapan `bill_due_day` (0 = hari terakhir bulan).
 *  - Caj lewat: tetapan `late_charge_percent` daripada amaun bil, dikenakan SEKALI selepas tarikh akhir.
 *  - Bayaran separa dibenarkan di kaunter; bil menjadi "Separa" sehingga dijelaskan sepenuhnya.
 *  - No. resit: RS-TAHUN-NNNNN (berturutan setiap tahun).
 *  - Notifikasi kepada pemilik hanya dihantar jika tetapan `notif_auto` aktif.
 */
require_once __DIR__ . '/notif.php';

const KEW_BULAN = [1 => 'Januari', 'Februari', 'Mac', 'April', 'Mei', 'Jun', 'Julai', 'Ogos', 'September', 'Oktober', 'November', 'Disember'];
const KEW_METHOD = ['counter' => 'Kaunter MBAS', 'bank_transfer' => 'Pindahan Bank', 'cheque' => 'Cek', 'online' => 'Dalam Talian'];
const KEW_COUNTER_METHODS = ['counter', 'cheque', 'bank_transfer'];   // kaedah yang boleh direkod oleh staf
const KEW_PAY_STATUS = ['pending' => 'Menunggu', 'under_review' => 'Dalam Semakan', 'successful' => 'Berjaya', 'failed' => 'Gagal', 'rejected' => 'Ditolak'];
const KEW_BILL_STATUS = ['unpaid' => 'Belum Bayar', 'partial' => 'Separa', 'paid' => 'Dibayar', 'cancelled' => 'Dibatalkan'];
const KEW_NOTICE_LEVEL = ['1' => 'Notis 1', '2' => 'Notis 2', 'final' => 'Notis Akhir'];
const KEW_NOTICE_CHANNEL = ['letter' => 'Surat', 'email' => 'E-mel', 'sms' => 'SMS'];

/** Jumlah bayaran BERJAYA bagi bil b (alias b). */
const KEW_SQL_PAID = "IFNULL((SELECT SUM(a.amount) FROM payment_allocations a JOIN payments py ON py.id = a.payment_id
                              WHERE a.bill_id = b.id AND py.status = 'successful'), 0)";
/** Ada bayaran yang sedang disemak bagi bil b. */
const KEW_SQL_REVIEW = "EXISTS (SELECT 1 FROM payment_allocations a JOIN payments py ON py.id = a.payment_id
                                WHERE a.bill_id = b.id AND py.status IN ('pending', 'under_review'))";

/* ------------------------------------------------------------------ Asas */

function kew_setting($key, $default = null)
{
    static $cache = [];
    if (!array_key_exists($key, $cache)) {
        $v = db_value('SELECT setting_value FROM settings WHERE setting_key = ?', [$key]);
        $cache[$key] = ($v === null || $v === '') ? $default : $v;
    }
    return $cache[$key];
}

/** Maklumat organisasi untuk resit/laporan (tetapan, jika tiada guna nilai asal). */
function kew_org()
{
    return [
        'name' => kew_setting('org_name', ORG_NAME),
        'address' => kew_setting('org_address', strip_tags(str_replace('<br>', ', ', ORG_ADDRESS))),
        'phone' => kew_setting('org_phone', ''), 'email' => kew_setting('org_email', ''),
    ];
}

function kew_month_label($date) { $t = strtotime($date); $s = KEW_BULAN[(int)date('n', $t)] . ' ' . date('Y', $t); return (function_exists('current_lang') && current_lang() === 'en') ? i18n_dates($s) : $s; }
function kew_date($d) { return $d ? date('d/m/Y', strtotime($d)) : '—'; }
function kew_datetime($d) { return $d ? date('d/m/Y H:i', strtotime($d)) : '—'; }
function kew_late_percent() { return (float)kew_setting('late_charge_percent', 5); }

/** "2026-12" yang sah → '2026-12-01'; jika tidak sah → null */
function kew_month_param($ym)
{
    return preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', (string)$ym, $m) ? "$m[1]-$m[2]-01" : null;
}

/** Tarikh akhir bayaran bagi bulan bil (bill_due_day: 0 = hari terakhir bulan). */
function kew_due_date($firstOfMonth)
{
    $day = (int)kew_setting('bill_due_day', 0);
    $last = (int)date('t', strtotime($firstOfMonth));
    $d = ($day <= 0 || $day > $last) ? $last : $day;
    return date('Y-m-', strtotime($firstOfMonth)) . str_pad((string)$d, 2, '0', STR_PAD_LEFT);
}

/** Paparan status bil (termasuk Tunggakan & Dalam Semakan) */
function kew_bill_state(array $b)
{
    if ($b['status'] === 'paid') return 'Dibayar';
    if ($b['status'] === 'cancelled') return 'Dibatalkan';
    if (!empty($b['in_review'])) return 'Dalam Semakan';
    if ($b['due_date'] < date('Y-m-d')) return 'Tunggakan';
    return $b['status'] === 'partial' ? 'Separa' : 'Belum Bayar';
}

/** Ringgit dalam perkataan (Bahasa Melayu) untuk resit. */
function kew_words($amount)
{
    if (function_exists('current_lang') && current_lang() === 'en') return kew_words_en($amount);
    $u =['', 'Satu', 'Dua', 'Tiga', 'Empat', 'Lima', 'Enam', 'Tujuh', 'Lapan', 'Sembilan'];
    $chunk = function ($n) use ($u) {
        $s = [];
        $r = intdiv($n, 100); $n %= 100;
        if ($r) $s[] = $r === 1 ? 'Seratus' : $u[$r] . ' Ratus';
        if ($n >= 20) { $s[] = $u[intdiv($n, 10)] . ' Puluh'; if ($n % 10) $s[] = $u[$n % 10]; }
        elseif ($n >= 11) $s[] = $n === 11 ? 'Sebelas' : $u[$n - 10] . ' Belas';
        elseif ($n === 10) $s[] = 'Sepuluh';
        elseif ($n > 0) $s[] = $u[$n];
        return implode(' ', $s);
    };
    $amount = round((float)$amount, 2);
    $rm = (int)floor($amount); $sen = (int)round(($amount - $rm) * 100);
    $parts = [];
    foreach ([[1000000, 'Juta'], [1000, 'Ribu']] as [$div, $name]) {
        if ($rm >= $div) {
            $q = intdiv($rm, $div); $rm %= $div;
            $parts[] = ($div === 1000 && $q === 1) ? 'Seribu' : $chunk($q) . ' ' . $name;
        }
    }
    if ($rm) $parts[] = $chunk($rm);
    $txt = $parts ? implode(' ', $parts) : 'Kosong';
    if ($sen) $txt .= ' dan Sen ' . $chunk($sen);
    return 'Ringgit Malaysia ' . $txt . ' Sahaja';
}

/** Amount in words (English) for receipts. */
function kew_words_en($amount)
{
    $u = ['', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten', 'Eleven', 'Twelve', 'Thirteen',
          'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen'];
    $tens = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];
    $chunk = function ($n) use ($u, $tens) {
        $s = [];
        $h = intdiv($n, 100); $n %= 100;
        if ($h) $s[] = $u[$h] . ' Hundred';
        if ($n >= 20) $s[] = $tens[intdiv($n, 10)] . ($n % 10 ? '-' . $u[$n % 10] : '');
        elseif ($n > 0) $s[] = $u[$n];
        return implode(' ', $s);
    };
    $amount = round((float)$amount, 2);
    $rm = (int)floor($amount); $sen = (int)round(($amount - $rm) * 100);
    $parts = [];
    foreach ([[1000000, 'Million'], [1000, 'Thousand']] as [$div, $name]) {
        if ($rm >= $div) { $q = intdiv($rm, $div); $rm %= $div; $parts[] = $chunk($q) . ' ' . $name; }
    }
    if ($rm) $parts[] = $chunk($rm);
    $txt = $parts ? implode(' ', $parts) : 'Zero';
    if ($sen) $txt .= ' and Cents ' . $chunk($sen);
    return 'Ringgit Malaysia ' . $txt . ' Only';
}

/** Rekod pemilik bagi pengguna portal yang sedang log masuk (null jika tiada). */
function kew_my_owner()
{
    $u = current_user();
    return $u ? db_row('SELECT * FROM owners WHERE user_id = ?', [(int)$u['uid']]) : null;
}

/* ------------------------------------------------------------------ Bil */

/** Bil-bil satu sewaan / pemilik dengan baki & status semasa. $where menggunakan alias b, r, p, o. */
function kew_bills($where, array $params, $order = 'b.bill_month DESC', $limit = '')
{
    return db_run("SELECT b.*, r.account_no, r.agreement_no, r.business_name, r.owner_id, o.full_name AS owner_name,
                          p.code AS premise_code, p.lot_no, l.name AS location_name,
                          b.amount + b.late_charge AS total, " . KEW_SQL_PAID . " AS paid,
                          b.amount + b.late_charge - " . KEW_SQL_PAID . " AS balance, " . KEW_SQL_REVIEW . " AS in_review
                     FROM rental_bills b
                     JOIN rentals r ON r.id = b.rental_id
                     JOIN premises p ON p.id = r.premise_id
                     JOIN locations l ON l.id = p.location_id
                     JOIN owners o ON o.id = r.owner_id
                    WHERE $where ORDER BY $order $limit", $params)->fetchAll();
}

/** No. bil: BL-YYMM-NNNN (4 digit terakhir no. akaun); jika bertembung, guna semua digit no. akaun. */
function kew_bill_no($accountNo, $firstOfMonth)
{
    $digits = preg_replace('/\D/', '', (string)$accountNo) ?: '0';
    $base = 'BL-' . date('ym', strtotime($firstOfMonth)) . '-';
    $no = $base . str_pad(substr($digits, -4), 4, '0', STR_PAD_LEFT);
    if (db_value('SELECT 1 FROM rental_bills WHERE bill_no = ?', [$no])) $no = $base . $digits;
    return $no;
}

/**
 * Jana bil bagi bulan $firstOfMonth untuk setiap sewaan Aktif yang meliputi bulan itu dan belum mempunyai bil.
 * Pulangkan senarai no. bil yang dijana.
 */
function kew_generate_bills($firstOfMonth)
{
    $last = date('Y-m-t', strtotime($firstOfMonth));
    $due = kew_due_date($firstOfMonth);
    $uid = current_user()['uid'];
    $rentals = db_run("SELECT r.id, r.account_no, r.monthly_rent FROM rentals r
                        WHERE r.status = 'active' AND r.start_date <= ? AND r.end_date >= ?
                          AND NOT EXISTS (SELECT 1 FROM rental_bills b WHERE b.rental_id = r.id AND b.bill_month = ?)
                        ORDER BY r.account_no", [$last, $firstOfMonth, $firstOfMonth])->fetchAll();
    $made = [];
    if (!$rentals) return $made;
    db()->beginTransaction();
    try {
        foreach ($rentals as $r) {
            $no = kew_bill_no($r['account_no'], $firstOfMonth);
            db_run("INSERT INTO rental_bills (bill_no, rental_id, bill_month, amount, late_charge, due_date, status, generated_by)
                    VALUES (?, ?, ?, ?, 0, ?, 'unpaid', ?)", [$no, $r['id'], $firstOfMonth, $r['monthly_rent'], $due, $uid]);
            $made[] = ['id' => (int)db()->lastInsertId(), 'no' => $no, 'rental_id' => (int)$r['id'], 'amount' => $r['monthly_rent']];
        }
        audit_log('bills.generate', 'rental_bills', null, null, ['bulan' => substr($firstOfMonth, 0, 7), 'bil' => array_column($made, 'no')]);
        db()->commit();
    } catch (Throwable $e) {
        if (db()->inTransaction()) db()->rollBack();
        throw $e;
    }
    if (notif_auto_enabled()) {
        foreach ($made as $m) {
            $o = kew_rental_owner($m['rental_id']);
            if ($o && $o['owner_uid']) notif_send([$o['owner_uid']], 'bill_new', 'Bil baharu dikeluarkan',
                'Bil ' . $m['no'] . ' (' . kew_month_label($firstOfMonth) . ') sebanyak ' . rm($m['amount']) . ' perlu dijelaskan sebelum ' . kew_date($due) . '.', 'bil.php');
        }
    }
    return $made;
}

/** Kenakan caj lewat sekali bagi bil yang melepasi tarikh akhir dan belum dijelaskan. Pulangkan bilangan bil. */
function kew_apply_late_charges()
{
    $pct = kew_late_percent();
    if ($pct <= 0) return 0;
    $bills = db_run("SELECT b.id, b.bill_no, b.amount FROM rental_bills b
                      WHERE b.status IN ('unpaid', 'partial') AND b.due_date < CURDATE() AND b.late_charge = 0
                        AND b.amount - " . KEW_SQL_PAID . " > 0")->fetchAll();
    if (!$bills) return 0;
    db()->beginTransaction();
    try {
        foreach ($bills as $b) {
            db_run('UPDATE rental_bills SET late_charge = ROUND(amount * ? / 100, 2) WHERE id = ? AND late_charge = 0', [$pct, $b['id']]);
            kew_refresh_bill($b['id']);
        }
        audit_log('bills.late_charge', 'rental_bills', null, null, ['kadar' => $pct . '%', 'bil' => array_column($bills, 'bill_no')]);
        db()->commit();
    } catch (Throwable $e) {
        if (db()->inTransaction()) db()->rollBack();
        throw $e;
    }
    return count($bills);
}

/** Kemas kini status bil (unpaid / partial / paid) berdasarkan bayaran berjaya. */
function kew_refresh_bill($billId)
{
    $b = db_row('SELECT b.id, b.status, b.amount + b.late_charge AS total, ' . KEW_SQL_PAID . ' AS paid FROM rental_bills b WHERE b.id = ?', [$billId]);
    if (!$b || $b['status'] === 'cancelled') return;
    $new = ($b['paid'] + 0.005 >= $b['total']) ? 'paid' : ($b['paid'] > 0 ? 'partial' : 'unpaid');
    if ($new !== $b['status']) db_run('UPDATE rental_bills SET status = ? WHERE id = ?', [$new, $billId]);
}

/** Pemilik & akaun portal bagi sewaan */
function kew_rental_owner($rentalId)
{
    return db_row("SELECT r.id, r.account_no, r.business_name, o.id AS owner_id, o.full_name,
                          (SELECT u.id FROM users u WHERE u.id = o.user_id AND u.status = 'active') AS owner_uid
                     FROM rentals r JOIN owners o ON o.id = r.owner_id WHERE r.id = ?", [$rentalId]);
}

/* ------------------------------------------------------------------ Resit & bayaran */

/** No. resit seterusnya: RS-TAHUN-NNNNN. Mesti dipanggil semasa kunci 'esewaan_resit' dipegang. */
function kew_next_receipt_no()
{
    $y = date('Y');
    $max = (int)db_value("SELECT MAX(CAST(SUBSTRING(receipt_no, 9) AS UNSIGNED)) FROM receipts WHERE receipt_no LIKE ?", ["RS-$y-%"]);
    return sprintf('RS-%s-%05d', $y, $max + 1);
}

function kew_lock($name) { return (int)db_value('SELECT GET_LOCK(?, 10)', [$name]) === 1; }
function kew_unlock($name) { db_value('SELECT RELEASE_LOCK(?)', [$name]); }

/**
 * Jalankan $fn dalam transaksi dengan kunci resit (elak no. resit / kelulusan berganda).
 * Kesilapan pengguna dilontar sebagai DomainException (mesej boleh dipaparkan).
 */
function kew_tx(callable $fn)
{
    if (!kew_lock('esewaan_resit')) throw new DomainException('Sistem sedang memproses transaksi lain. Sila cuba sebentar lagi.');
    try {
        db()->beginTransaction();
        $out = $fn();
        db()->commit();
        return $out;
    } catch (Throwable $e) {
        if (db()->inTransaction()) db()->rollBack();
        throw $e;
    } finally {
        kew_unlock('esewaan_resit');
    }
}

function kew_issue_receipt($paymentId, $amount)
{
    $no = kew_next_receipt_no();
    db_run('INSERT INTO receipts (receipt_no, payment_id, amount, issued_at, issued_by) VALUES (?, ?, ?, NOW(), ?)',
           [$no, $paymentId, $amount, current_user()['uid']]);
    $id = (int)db()->lastInsertId();
    audit_log('receipts.create', 'receipts', $id, null, ['receipt_no' => $no, 'payment_id' => (int)$paymentId, 'amount' => $amount]);
    return [$id, $no];
}

/** Luluskan bukti bayaran: status Berjaya, kemas kini bil, jana resit, maklumkan pemilik. Pulangkan [receiptId, receiptNo]. */
function kew_approve($paymentId)
{
    $r = kew_tx(function () use ($paymentId) {
        $p = db_row('SELECT * FROM payments WHERE id = ? FOR UPDATE', [$paymentId]);
        if (!$p) throw new DomainException('Rekod bayaran tidak dijumpai.');
        if (!in_array($p['status'], ['pending', 'under_review'], true)) throw new DomainException('Bayaran ' . $p['payment_ref'] . ' telah diproses sebelum ini.');
        $allocs = db_run('SELECT a.bill_id, a.amount, b.bill_no, b.amount + b.late_charge - ' . KEW_SQL_PAID . ' AS balance
                            FROM payment_allocations a JOIN rental_bills b ON b.id = a.bill_id WHERE a.payment_id = ?', [$paymentId])->fetchAll();
        if (!$allocs) throw new DomainException('Bayaran ini tiada bil berkaitan.');
        foreach ($allocs as $a) {
            if ($a['amount'] > $a['balance'] + 0.005) {
                throw new DomainException('Bil ' . $a['bill_no'] . ' telah dijelaskan melalui bayaran lain (baki ' . rm(max(0, $a['balance'])) . '). Sila tolak bukti ini.');
            }
        }
        $uid = current_user()['uid'];
        db_run("UPDATE payments SET status = 'successful', verified_by = ?, verified_at = NOW(), rejection_reason = NULL WHERE id = ?", [$uid, $paymentId]);
        foreach ($allocs as $a) kew_refresh_bill($a['bill_id']);
        audit_log('payments.approve', 'payments', (int)$paymentId, ['status' => $p['status']], ['status' => 'successful', 'payment_ref' => $p['payment_ref']]);
        [$rid, $rno] = kew_issue_receipt($paymentId, $p['amount']);
        return [$rid, $rno, $p];
    });
    [$rid, $rno, $p] = $r;
    $o = kew_rental_owner($p['rental_id']);
    if (notif_auto_enabled() && $o && $o['owner_uid']) {
        notif_send([$o['owner_uid']], 'payment_verified', 'Bayaran disahkan',
            'Bayaran ' . $p['payment_ref'] . ' sebanyak ' . rm($p['amount']) . ' telah disahkan. No. resit: ' . $rno . '.', 'resit.php?id=' . $rid);
    }
    return [$rid, $rno];
}

/** Tolak bukti bayaran dengan sebab. */
function kew_reject($paymentId, $reason)
{
    $p = kew_tx(function () use ($paymentId, $reason) {
        $p = db_row('SELECT * FROM payments WHERE id = ? FOR UPDATE', [$paymentId]);
        if (!$p) throw new DomainException('Rekod bayaran tidak dijumpai.');
        if (!in_array($p['status'], ['pending', 'under_review'], true)) throw new DomainException('Bayaran ' . $p['payment_ref'] . ' telah diproses sebelum ini.');
        db_run("UPDATE payments SET status = 'rejected', verified_by = ?, verified_at = NOW(), rejection_reason = ? WHERE id = ?",
               [current_user()['uid'], $reason, $paymentId]);
        audit_log('payments.reject', 'payments', (int)$paymentId, ['status' => $p['status']], ['status' => 'rejected', 'sebab' => $reason]);
        return $p;
    });
    $o = kew_rental_owner($p['rental_id']);
    if (notif_auto_enabled() && $o && $o['owner_uid']) {
        notif_send([$o['owner_uid']], 'payment_rejected', 'Bukti bayaran ditolak',
            'Bukti bayaran ' . $p['payment_ref'] . ' telah ditolak. Sebab: ' . $reason . ' Sila hantar semula bukti yang sah.', 'sejarah-saya.php');
    }
    return $p;
}

/**
 * Rekod bayaran oleh staf (kaunter / cek / pindahan bank). $alloc = [billId => amaun].
 * Bayaran separa dibenarkan. Pulangkan [paymentId, receiptId, receiptNo].
 */
function kew_record_payment($rentalId, array $alloc, $method, $ref, $paidAt)
{
    $res = kew_tx(function () use ($rentalId, $alloc, $method, $ref, $paidAt) {
        $total = 0.0;
        foreach ($alloc as $billId => $amt) {
            $b = db_row('SELECT b.id, b.bill_no, b.rental_id, b.status, b.amount + b.late_charge - ' . KEW_SQL_PAID . ' AS balance
                           FROM rental_bills b WHERE b.id = ? FOR UPDATE', [$billId]);
            if (!$b || (int)$b['rental_id'] !== (int)$rentalId || $b['status'] === 'cancelled') throw new DomainException('Bil yang dipilih tidak sah.');
            if ($amt > $b['balance'] + 0.005) throw new DomainException('Amaun bagi bil ' . $b['bill_no'] . ' melebihi baki (' . rm($b['balance']) . ').');
            $total += $amt;
        }
        $total = round($total, 2);
        $uid = current_user()['uid'];
        $o = kew_rental_owner($rentalId);
        db_run("INSERT INTO payments (payment_ref, rental_id, paid_by_user_id, recorded_by, method, channel, amount, bank_ref, status, verified_by, verified_at, paid_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'successful', ?, NOW(), ?)",
               ['TMP-' . bin2hex(random_bytes(8)), $rentalId, $o['owner_uid'] ?? null, $uid, $method, KEW_METHOD[$method], $total, $ref ?: null, $uid, $paidAt]);
        $pid = (int)db()->lastInsertId();
        $pref = 'PY-' . date('Y') . '-' . str_pad((string)$pid, 4, '0', STR_PAD_LEFT);
        db_run('UPDATE payments SET payment_ref = ? WHERE id = ?', [$pref, $pid]);
        foreach ($alloc as $billId => $amt) {
            db_run('INSERT INTO payment_allocations (payment_id, bill_id, amount) VALUES (?, ?, ?)', [$pid, $billId, $amt]);
            kew_refresh_bill($billId);
        }
        audit_log('payments.record', 'payments', $pid, null, ['payment_ref' => $pref, 'kaedah' => $method, 'amount' => $total, 'bil' => array_keys($alloc)]);
        [$rid, $rno] = kew_issue_receipt($pid, $total);
        return [$pid, $rid, $rno, $pref, $total, $o];
    });
    [$pid, $rid, $rno, $pref, $total, $o] = $res;
    if (notif_auto_enabled() && $o && $o['owner_uid']) {
        notif_send([$o['owner_uid']], 'payment_verified', 'Bayaran diterima',
            'Bayaran ' . $pref . ' sebanyak ' . rm($total) . ' telah diterima. No. resit: ' . $rno . '.', 'resit.php?id=' . $rid);
    }
    return [$pid, $rid, $rno];
}

/* ------------------------------------------------------------------ Tunggakan */

/**
 * Akaun sewaan bertunggak: bil yang melepasi tarikh akhir dengan baki > 0.
 * $where tambahan menggunakan alias r, p, o, l.
 */
function kew_arrears($where = '1=1', array $params = [])
{
    return db_run("SELECT r.id AS rental_id, r.account_no, r.agreement_no, r.business_name, r.status AS rental_status,
                          o.full_name AS owner_name, p.code AS premise_code, p.lot_no, l.name AS location_name, l.id AS location_id,
                          COUNT(*) AS months, SUM(x.balance) AS balance, MIN(x.due_date) AS oldest_due,
                          (SELECT n.notice_level FROM arrears_notices n WHERE n.rental_id = r.id ORDER BY n.sent_at DESC, n.id DESC LIMIT 1) AS last_notice,
                          (SELECT n.sent_at FROM arrears_notices n WHERE n.rental_id = r.id ORDER BY n.sent_at DESC, n.id DESC LIMIT 1) AS last_notice_at
                     FROM (SELECT b.rental_id, b.due_date, b.amount + b.late_charge - " . KEW_SQL_PAID . " AS balance
                             FROM rental_bills b WHERE b.status IN ('unpaid', 'partial') AND b.due_date < CURDATE()) x
                     JOIN rentals r ON r.id = x.rental_id
                     JOIN premises p ON p.id = r.premise_id
                     JOIN locations l ON l.id = p.location_id
                     JOIN owners o ON o.id = r.owner_id
                    WHERE x.balance > 0 AND $where
                    GROUP BY r.id
                    ORDER BY balance DESC", $params)->fetchAll();
}

/** Status paparan tunggakan berdasarkan bilangan bulan */
function kew_arrears_state($months) { return $months > 3 ? 'Kritikal' : 'Tunggakan'; }

/** Rekod notis tunggakan dan maklumkan pemilik. */
function kew_send_notice($rentalId, $level, $channel)
{
    $a = kew_arrears('r.id = ?', [$rentalId]);
    if (!$a) throw new DomainException('Akaun ini tiada tunggakan.');
    $a = $a[0];
    db_run('INSERT INTO arrears_notices (rental_id, notice_level, amount_due, channel, sent_by, sent_at) VALUES (?, ?, ?, ?, ?, NOW())',
           [$rentalId, $level, round($a['balance'], 2), $channel, current_user()['uid']]);
    $nid = (int)db()->lastInsertId();
    audit_log('arrears.notice', 'arrears_notices', $nid, null,
              ['akaun' => $a['account_no'], 'notis' => KEW_NOTICE_LEVEL[$level], 'saluran' => KEW_NOTICE_CHANNEL[$channel], 'amaun' => round($a['balance'], 2)]);
    $o = kew_rental_owner($rentalId);
    if (notif_auto_enabled() && $o && $o['owner_uid']) {
        notif_send([$o['owner_uid']], 'arrears_notice', KEW_NOTICE_LEVEL[$level] . ' tunggakan sewa',
            'Akaun ' . $a['account_no'] . ' mempunyai tunggakan sebanyak ' . rm($a['balance']) . ' (' . $a['months'] . ' bil). Sila jelaskan dengan segera.', 'tunggakan-saya.php');
    }
    return [$nid, $a];
}

/** Eksport CSV ringkas (UTF-8 dengan BOM supaya dibuka betul dalam Excel) */
function kew_csv($filename, array $headers, array $rows)
{
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, $headers);
    foreach ($rows as $r) fputcsv($out, $r);
    fclose($out);
    exit;
}
