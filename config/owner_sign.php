<?php

// TTD Owner otomatis. Ubah ke false untuk jenis yang tetap ingin ditandatangani manual.
return [
    'report'      => true,   // Progress Report: setelah ACC Kurikulum
    'certificate' => true,   // Sertifikat: setelah ACC Kurikulum
    'submission'  => true,   // Reimburse & bahan: setelah diverifikasi Admin
    'expense'     => true,   // Kas operasional: setelah dicatat Admin
];