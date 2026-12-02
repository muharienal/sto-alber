<?php

namespace App\Support;

use App\Models\MeasureUnit;

/**
 * Tonase dari baris barang memakai faktor ke ton di menu Satuan (TON = 1, KG = 0,001, …).
 * Satuan tanpa faktor (mis. ZAK, PCS) tidak dihitung ke tonase; jumlah barisnya dilaporkan terpisah.
 */
final class Tonnage
{
    /** Faktor per satuan, dibaca sekali per permintaan. */
    public static function factors(): array
    {
        $req = app()->bound('request') ? request()->attributes : null;
        if ($req?->has('ton_factors')) {
            return $req->get('ton_factors');
        }
        try {
            $factors = MeasureUnit::whereNotNull('ton_factor')->pluck('ton_factor', 'code')
                ->mapWithKeys(fn ($f, $c) => [mb_strtoupper(trim($c)) => (float) $f])->filter(fn ($f) => $f > 0)->all();
        } catch (\Throwable) {
            $factors = ['TON' => 1.0, 'KG' => 0.001];
        }
        $req?->set('ton_factors', $factors);

        return $factors;
    }

    /** Ton dari satu jumlah barang, atau null bila satuannya tidak bisa diubah ke ton. */
    public static function of(float|string $quantity, ?string $unit): ?float
    {
        $f = self::factors()[mb_strtoupper(trim((string) $unit))] ?? null;

        return $f === null ? null : (float) $quantity * $f;
    }

    public static function expr(string $table = 'sto_items'): string
    {
        $unit = "UPPER(TRIM($table.unit))";
        $cases = '';
        foreach (self::factors() as $code => $factor) {
            $cases .= ' WHEN '.$unit.' = '.self::quote($code).' THEN '.$table.'.quantity * '.self::number($factor);
        }

        return $cases === '' ? '(0)' : '(CASE'.$cases.' ELSE 0 END)';
    }

    /** 1 untuk baris yang satuannya tidak punya faktor ke ton, selain itu 0. */
    public static function otherExpr(string $table = 'sto_items'): string
    {
        $codes = array_map([self::class, 'quote'], array_keys(self::factors()));

        return $codes === [] ? '(1)' : '(CASE WHEN UPPER(TRIM('.$table.'.unit)) IN ('.implode(',', $codes).') THEN 0 ELSE 1 END)';
    }

    /** Daftar satuan yang dihitung, untuk teks keterangan (mis. "TON, KG"). */
    public static function countedText(): string
    {
        return implode(', ', array_keys(self::factors())) ?: '—';
    }

    private static function quote(string $s): string
    {
        return "'".str_replace("'", "''", $s)."'";
    }

    private static function number(float $f): string
    {
        return rtrim(rtrim(number_format($f, 6, '.', ''), '0'), '.') ?: '0';
    }
}
