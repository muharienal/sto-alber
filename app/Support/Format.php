<?php

namespace App\Support;

/** Format angka gaya Indonesia, dipakai di semua tampilan agar konsisten. */
class Format
{
    /** Rupiah tanpa desimal: 2672450 -> "2.672.450". */
    public static function rupiah(mixed $value): string
    {
        return number_format((float) $value, 0, ',', '.');
    }

    /**
     * Qty tanpa nol yang tidak perlu: 19.000 -> "19", 19.500 -> "19,5", 1250.125 -> "1.250,125".
     * Menghindari "19,000" yang bisa terbaca sembilan belas ribu.
     */
    public static function qty(mixed $value, int $maxDecimals = 3): string
    {
        $s = number_format((float) $value, $maxDecimals, ',', '.');
        if (str_contains($s, ',')) {
            $s = rtrim(rtrim($s, '0'), ',');
        }

        return $s;
    }

    /** Tonase ringkas untuk kartu angka: 1250.5 -> "1.250,5". */
    public static function ton(mixed $value): string
    {
        return self::qty($value, (float) $value >= 100 ? 1 : 3);
    }

    /**
     * Angka ketikan pengguna → string angka standar, atau null bila kosong.
     * Menerima "3500000", "3.500.000", "3.500.000,50", "3500000.5", "Rp 3.500.000".
     * Selain pola itu dikembalikan apa adanya agar validasi menolaknya.
     */
    public static function parseNumber(mixed $value): mixed
    {
        if ($value === null || (is_string($value) && trim($value) === '')) {
            return null;
        }
        if (! is_string($value)) {
            return $value;
        }
        $v = preg_replace('/^rp\.?\s*/i', '', str_replace(' ', '', trim($value)));
        if (preg_match('/^\d{1,3}(\.\d{3})+(,\d+)?$/', $v)) {
            return str_replace(',', '.', str_replace('.', '', $v));
        }
        if (preg_match('/^\d+,\d+$/', $v)) {
            return str_replace(',', '.', $v);
        }

        return $v;
    }

    /** Warna lencana kegiatan: arah bongkar → gelap, muat → kuning, lainnya → abu. */
    public static function activityTone(?string $activity): string
    {
        $a = mb_strtolower((string) $activity);

        return match (true) {
            str_contains($a, 'bongkar') => 'blue',
            str_contains($a, 'muat') && ! str_contains($a, 'non muat') => 'teal',
            default => 'gray',
        };
    }

    /**
     * Nama tempat singkat dari alamat: baris pertama (disambung bila terpotong), tanpa ", PT …".
     * Contoh: "PLANT GUDANG LINI 1 PELAYANAN, PT PETROKIMIA\nGRESIK\n…" → "PLANT GUDANG LINI 1 PELAYANAN".
     */
    public static function place(?string $address): string
    {
        $lines = array_values(array_filter(array_map('trim', preg_split('/\n/', str_replace("\r", '', (string) $address)))));
        $name = $lines[0] ?? '';
        $name = preg_replace('/\s*,\s*(PT|CV)\b.*$/i', '', $name);

        return trim(preg_replace('/\s+/', ' ', $name)) ?: '—';
    }

    /** Angka untuk diisi ulang di input: "2137960.50" → "2.137.960,5"; null → "". */
    public static function numberInput(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }
        $v = (float) $value;
        if (abs($v - round($v)) < 0.000001) {
            return number_format($v, 0, ',', '.');
        }

        return rtrim(number_format($v, 2, ',', '.'), '0');
    }
}
