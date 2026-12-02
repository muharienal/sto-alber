<?php

namespace App\Support;

use App\Models\Activity;

/**
 * Menebak kegiatan STO dari isi dokumen (kalimat pembuka, Referensi, Kondisi Penyerahan, Note PO STO)
 * memakai kata kunci tiap kegiatan di Data Master. Hasilnya hanya saran: pengimpor tetap mengecek.
 *
 * Kata kunci dipisah koma. Awalan "non " berarti kata itu TIDAK boleh ada (mis. Handling Non Muat: "handling, non muat").
 * Kata berimbuhan disamakan ke kata dasarnya: pemuatan/dimuat → muat, pemindahan → pindah, pengeluaran → keluar,
 * penjumbohan → jumbo, penyobekan → sobek, reclaming → conveyor, dst. Kegiatan hanya dipilih otomatis bila
 * semua kata kuncinya ada di dokumen dan tidak seri dengan kegiatan lain.
 */
final class ActivityGuesser
{
    private const ROOTS = [
        'bongkar' => ['bongkar', 'dibongkar', 'pembongkaran', 'membongkar', 'bongkaran'],
        'muat' => ['muat', 'dimuat', 'pemuatan', 'memuat', 'muatan'],
        'pindah' => ['pindah', 'pemindahan', 'dipindah', 'dipindahkan', 'memindahkan', 'perpindahan'],
        'keluar' => ['keluar', 'pengeluaran', 'dikeluarkan', 'mengeluarkan'],
        'terima' => ['terima', 'penerimaan', 'diterima', 'menerima'],
        'produksi' => ['produksi', 'diproduksi'],
        'handling' => ['handling', 'penanganan'],
        'jumbo' => ['jumbo', 'jumboh', 'penjumbohan', 'dijumbo', 'jumbobag', 'jumbobags'],
        'sobek' => ['sobek', 'penyobekan', 'disobek', 'sobekan'],
        'reprod' => ['reprod', 'reproduksi', 'reproses'],
        'conveyor' => ['conveyor', 'konveyor', 'reclaim', 'reclaming', 'reclaiming', 'reclaimer'],
        'bagging' => ['bagging', 'pengantongan', 'pengarungan'],
        'loading' => ['loading', 'load'],
    ];

    /** @param array<int, array{0: string, 1: ?string}> $activities [nama, kata kunci] */
    public function __construct(private array $activities) {}

    public static function fromDatabase(): self
    {
        return new self(Activity::where('is_active', true)->ordered()->get(['name', 'keywords'])
            ->map(fn ($a) => [$a->name, $a->keywords])->all());
    }

    /**
     * @return array{activity: ?string, candidates: string[]}
     *   activity: satu kegiatan paling cocok, atau null bila tidak ada / seri.
     */
    public function guess(?string $text): array
    {
        $words = $this->words((string) $text);
        if ($words === []) {
            return ['activity' => null, 'candidates' => []];
        }

        $scores = [];
        foreach ($this->activities as [$name, $keywords]) {
            $positive = [];
            $blocked = false;
            foreach (array_filter(array_map('trim', explode(',', mb_strtolower((string) $keywords)))) as $kw) {
                if (str_starts_with($kw, 'non ')) {
                    $blocked = $blocked || $this->hasAll($words, substr($kw, 4));
                } else {
                    $positive[] = $kw;
                }
            }
            if ($blocked || $positive === []) {
                continue;
            }
            $hit = count(array_filter($positive, fn ($kw) => $this->hasAll($words, $kw)));
            if ($hit > 0) {
                // Urutan: kata cocok terbanyak, lalu yang semua kata kuncinya cocok (lebih spesifik).
                $scores[$name] = [$hit, $hit / count($positive)];
            }
        }
        if ($scores === []) {
            return ['activity' => null, 'candidates' => []];
        }

        uasort($scores, fn ($a, $b) => $b <=> $a);
        $best = reset($scores);
        $top = array_keys(array_filter($scores, fn ($s) => $s === $best));
        // Hanya dipilih otomatis bila semua kata kuncinya ada dan tidak seri; selain itu jadi saran saja.
        $sure = count($top) === 1 && $best[1] >= 1;

        return ['activity' => $sure ? $top[0] : null, 'candidates' => $top];
    }

    /** Semua kata (sudah dijadikan kata dasar) dari frasa kata kunci ada di dokumen. */
    private function hasAll(array $words, string $phrase): bool
    {
        foreach (array_keys($this->words($phrase)) as $w) {
            if (! isset($words[$w])) {
                return false;
            }
        }

        return true;
    }

    /** @return array<string, true> */
    private function words(string $text): array
    {
        $out = [];
        foreach (preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($text), -1, PREG_SPLIT_NO_EMPTY) as $w) {
            $out[$this->root($w)] = true;
        }

        return $out;
    }

    private function root(string $word): string
    {
        foreach (self::ROOTS as $root => $forms) {
            if (in_array($word, $forms, true)) {
                return $root;
            }
        }

        return $word;
    }
}
