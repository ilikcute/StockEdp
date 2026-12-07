<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Path Binary pdftotext
    |--------------------------------------------------------------------------
    |
    | Path ke executable pdftotext untuk mengekstrak teks mentah (-raw) dari
    | file PDF Laporan Posisi Persediaan (BR Cabang). Dapat diisi melalui
    | environment variable PDFTOTEXT_BINARY bila tidak tersedia di PATH global.
    |
    */
    'pdftotext_binary' => env('PDFTOTEXT_BINARY', 'pdftotext'),

    /*
    |--------------------------------------------------------------------------
    | Batas Waktu Proses Ekstraksi PDF (Detik)
    |--------------------------------------------------------------------------
    */
    'pdf_parser_timeout_seconds' => (int) env('PDF_PARSER_TIMEOUT_SECONDS', 60),
];
