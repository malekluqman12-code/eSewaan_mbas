<?php
/**
 * Data contoh untuk Portal Pemilik Premis (demo).
 * Gantikan dengan pertanyaan pangkalan data berdasarkan $_SESSION['user'].
 */
$OWNER_PREMIS = [
    'kod' => 'PR-0012', 'lot' => 'Lot G-12', 'lokasi' => 'Pekan Rabu',
    'alamat' => 'Lot G-12, Tingkat Bawah, Pekan Rabu, Alor Setar',
    'kategori' => 'Kedai', 'keluasan' => '12 x 15 kaki', 'sewa' => 450,
    'perniagaan' => 'Kedai Runcit Pak Mat', 'akaun' => 'AK-100312',
    'perjanjian' => 'SW-2024-0311', 'mula' => '01/01/2024', 'tamat' => '31/12/2026', 'status' => 'Hampir Tamat',
    'deposit' => 1350,
];

// [bulan, no. bil, amaun, caj lewat, tarikh akhir, status, no. resit]
$OWNER_BILLS = [
    ['Januari 2027',  'BL-2701-0312', 450, 0,     '31/01/2027', 'Baharu',      null],
    ['Disember 2026', 'BL-2612-0312', 450, 0,     '31/12/2026', 'Dibayar',     'RS-2026-01284'],
    ['November 2026', 'BL-2611-0312', 450, 0,     '30/11/2026', 'Dibayar',     'RS-2026-01102'],
    ['Oktober 2026',  'BL-2610-0312', 450, 0,     '31/10/2026', 'Dibayar',     'RS-2026-00915'],
    ['September 2026','BL-2609-0312', 450, 22.50, '30/09/2026', 'Tunggakan',   null],
    ['Ogos 2026',     'BL-2608-0312', 450, 0,     '31/08/2026', 'Dibayar',     'RS-2026-00631'],
];

// [no. resit/rujukan, tarikh, bil, kaedah, amaun, status]
$OWNER_PAYMENTS = [
    ['BK-0101',       '10/12/2026', 'September 2026', 'Pindahan Bank (bukti)', 472.50, 'Dalam Semakan'],
    ['RS-2026-01284', '10/12/2026', 'Disember 2026',  'FPX',                   450,    'Berjaya'],
    ['RS-2026-01102', '08/11/2026', 'November 2026',  'Kaunter MBAS',          450,    'Berjaya'],
    ['RS-2026-00915', '12/10/2026', 'Oktober 2026',   'DuitNow QR',            450,    'Berjaya'],
    ['BK-0071',       '03/10/2026', 'September 2026', 'Pindahan Bank (bukti)', 450,    'Ditolak'],
    ['RS-2026-00631', '06/08/2026', 'Ogos 2026',      'FPX',                   450,    'Berjaya'],
];

$OWNER_ARREARS = 472.50;
