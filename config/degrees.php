<?php

/*
| Aturan tampilan gelar pegawai.
| Angka merujuk ke kolom `level` di tabel staff_education_levels
| (SD=2, SMA/SMK=4, D1=5, D2=6, D3=7, D4/S1=8, S2=9, S3=10).
*/
return [
    // Jenjang minimal yang gelarnya boleh tampil (7 = D3). D2 ke bawah disembunyikan.
    'min_level' => 7,

    // Gelar pada jenjang ini disembunyikan bila pegawai punya jenjang verified yang lebih tinggi
    // (D3 disembunyikan jika sudah ada S1/S2/S3).
    'superseded_level' => 7,

    // Hanya SARAN posisi pada form input. Nilai akhir tetap dipilih operator.
    'front' => ['Dr.', 'Prof.', 'Ir.', 'Drs.', 'Dra.', 'H.', 'Hj.'],
    'default_position' => 'belakang',
];
