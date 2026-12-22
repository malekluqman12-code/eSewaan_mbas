<?php
/**
 * Baca & simpan tetapan sistem (jadual `settings`: setting_key, setting_value, updated_by, updated_at).
 * Simpanan menggunakan INSERT ... ON DUPLICATE KEY UPDATE (tiada perubahan struktur jadual).
 * Hanya kunci yang berubah disimpan dan direkod dalam audit log (settings.update).
 */
function settings_all()
{
    return db_run('SELECT setting_key, setting_value FROM settings')->fetchAll(PDO::FETCH_KEY_PAIR);
}

/** Simpan pasangan kunci => nilai. Pulangkan senarai kunci yang berubah. */
function settings_save(array $pairs)
{
    $cur = settings_all();
    $old = []; $new = [];
    foreach ($pairs as $k => $v) {
        $v = (string)$v;
        if (array_key_exists($k, $cur) && (string)$cur[$k] === $v) continue;
        $old[$k] = $cur[$k] ?? null; $new[$k] = $v;
    }
    if (!$new) return [];
    $uid = current_user()['uid'] ?? null;
    db()->beginTransaction();
    try {
        foreach ($new as $k => $v) {
            db_run('INSERT INTO settings (setting_key, setting_value, updated_by, updated_at) VALUES (?, ?, ?, NOW())
                    ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_by = VALUES(updated_by), updated_at = NOW()', [$k, $v, $uid]);
        }
        audit_log('settings.update', 'settings', null, $old, $new);
        db()->commit();
    } catch (Throwable $e) {
        db()->rollBack();
        throw $e;
    }
    return array_keys($new);
}
