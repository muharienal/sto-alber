<?php

namespace App\Services;

use RuntimeException;
use Smalot\PdfParser\Parser;

class StoPdfParser
{
    public function parse(string $path): array
    {
        $pdf = (new Parser())->parseFile($path);
        $pages = $pdf->getPages();
        if (count($pages) > 200) {
            throw new RuntimeException('PDF melebihi 200 halaman.');
        }
        $text = '';
        foreach ($pages as $i => $page) {
            $text .= "\n[[PAGE:".($i + 1)."]]\n".$this->pageText($page);
        }

        return $this->parseText($text);
    }

    /**
     * Susun ulang teks halaman per baris dari posisi tiap potongan teks.
     * Sebagian PDF (mis. Foxit PDF Printer) menyimpan tiap kata terpisah tanpa karakter spasi,
     * sehingga getText() menghasilkan "AsalBarang:" dan "690TON". Dengan posisi X/Y, kata pada
     * baris yang sama digabung kembali dengan spasi, urut kiri ke kanan.
     */
    private function pageText($page): string
    {
        try {
            $chunks = $page->getDataTm();
        } catch (\Throwable) {
            $chunks = [];
        }
        $chunks = array_values(array_filter($chunks, fn ($c) => isset($c[0][4], $c[0][5], $c[1]) && trim((string) $c[1]) !== ''));
        // Bila PDF menyimpan per huruf, penyusunan ulang justru memecah kata: pakai teks bawaan.
        $single = count(array_filter($chunks, fn ($c) => mb_strlen(trim((string) $c[1])) === 1));
        if ($chunks === [] || $single > count($chunks) * 0.6) {
            return $page->getText();
        }

        $lines = [];
        foreach ($chunks as [$matrix, $content]) {
            $x = (float) $matrix[4];
            $y = (float) $matrix[5];
            $key = null;
            foreach ($lines as $k => $line) {
                if (abs($line['y'] - $y) <= 2.0) {
                    $key = $k;
                    break;
                }
            }
            if ($key === null) {
                $lines[] = ['y' => $y, 'parts' => []];
                $key = array_key_last($lines);
            }
            $lines[$key]['parts'][] = [$x, trim(preg_replace('/\s+/u', ' ', (string) $content))];
        }
        usort($lines, fn ($a, $b) => $b['y'] <=> $a['y']);

        return implode("\n", array_map(function ($line) {
            usort($line['parts'], fn ($a, $b) => $a[0] <=> $b[0]);

            return implode(' ', array_column($line['parts'], 1));
        }, $lines));
    }

    /**
     * Hasil:
     *  - rows:     STO yang terbaca lengkap (siap disimpan);
     *  - warnings: ringkasan STO yang gagal (teks, untuk pratinjau);
     *  - failed:   STO yang gagal beserta bagian yang sempat terbaca, untuk mengisi awal form "Tambah manual".
     */
    public function parseText(string $text): array
    {
        $text = str_replace(["\r\n", "\r", "\xc2\xa0"], ["\n", "\n", ' '], $text);
        preg_match_all('/No\.?\s*(?:Po|PO|STO)\s*:\s*([0-9]{6,40})/iu', $text, $matches, PREG_OFFSET_CAPTURE);
        if (! $matches[0]) {
            throw new RuntimeException('Nomor STO tidak ditemukan. Gunakan PDF teks (bukan scan) dengan format STO standar.');
        }

        $rows = [];
        $warnings = [];
        $failed = [];
        foreach ($matches[0] as $i => $hit) {
            $offset = $hit[1];
            $number = $matches[1][$i][0];
            $block = substr($text, $offset, ($matches[0][$i + 1][1] ?? strlen($text)) - $offset);
            preg_match_all('/\[\[PAGE:(\d+)\]\]/', substr($text, 0, $offset), $pm);
            $page = (int) (end($pm[1]) ?: 1);

            // Setiap bagian dibaca terpisah: bila satu bagian gagal, bagian lain tetap tersimpan
            // sebagai isian awal untuk ditambahkan manual.
            $partial = ['number' => $number, 'source_page' => $page];
            $errors = [];
            $notes = [];
            $read = function (string $key, callable $fn) use (&$partial, &$errors) {
                try {
                    $partial[$key] = $fn();
                } catch (RuntimeException $e) {
                    $errors[] = $e->getMessage();
                }
            };

            $partial += $this->info($block);
            $partial['activity_hint'] = $this->activityHint($block, $partial);
            $read('document_date', fn () => $this->date($block));
            // Asal & tujuan yang benar ada di Note PO STO ("Asal : ..." / "Tujuan : ...").
            // Bila tidak ada di note, dipakai alamat di kepala dokumen dan diberi tanda untuk dicek.
            $fromHead = [];
            foreach (['origin' => ['Asal', 'Tujuan\s+Barang'], 'destination' => ['Tujuan', 'Moda']] as $key => [$label, $next]) {
                $fromNote = $this->noteLocation($partial['po_note'] ?? null, $label);
                if ($fromNote !== null) {
                    $partial[$key] = $fromNote;
                } else {
                    $read($key, fn () => $this->location($block, $label, $next));
                    if (isset($partial[$key])) {
                        $fromHead[] = $label;
                    }
                }
            }
            if ($fromHead) {
                $notes[] = implode(' & ', $fromHead).' tidak ada di Note PO, diambil dari alamat dokumen.';
            }
            try {
                [$items, $total, $itemNotes] = $this->items($block);
                $notes = array_merge($notes, $itemNotes);
                $partial['items'] = $items;
                $partial['total'] = $total;
            } catch (RuntimeException $e) {
                $errors[] = $e->getMessage();
                $partial['items'] = $this->looseItems($block);
            }

            if ($errors === []) {
                $rows[] = [
                    'number' => $number,
                    'document_date' => $partial['document_date'],
                    'activity_hint' => $partial['activity_hint'],
                    'origin' => $partial['origin'],
                    'destination' => $partial['destination'],
                    'total' => $partial['total'],
                    'source_page' => $page,
                    'items' => $partial['items'],
                    'notes' => array_values(array_unique($notes)),
                ] + array_intersect_key($partial, array_flip(self::INFO_FIELDS));
            } else {
                $message = implode(' ', array_unique($errors));
                $warnings[] = "STO $number (halaman $page): ".$message;
                unset($partial['total']);
                $failed[] = $partial + ['message' => $message];
            }
        }

        return ['rows' => $rows, 'warnings' => $warnings, 'failed' => $failed];
    }

    private function date(string $block): string
    {
        if (! preg_match('/(?<!Cetak\s)\bTanggal\s*:\s*(\d{2})[.\/-](\d{2})[.\/-](\d{4})/i', $block, $d) || ! checkdate((int) $d[2], (int) $d[1], (int) $d[3])) {
            throw new RuntimeException('Tanggal dokumen tidak valid.');
        }

        return "{$d[3]}-{$d[2]}-{$d[1]}";
    }

    /** @return array{0: array, 1: string, 2: array} [barang, total, catatan] */
    private function items(string $block): array
    {
        if (! preg_match('/No\.?\s+Nama\s+Barang\s+Qty\s+Satuan\s+Tarif\s+Biaya(.*?)\bTotal\s*:?\s*([\d.,]+)/is', $block, $table)) {
            throw new RuntimeException('Tabel barang atau total tidak terbaca.');
        }
        preg_match_all('/(?:^|\s)(\d+)\s+(.+?)\s+([\d.,]+)\s+([A-Z]{1,20})\s+([\d.,]+)\s+([\d.,]+)(?=\s|$)/s', trim($table[1]), $items, PREG_SET_ORDER);
        if (! $items) {
            throw new RuntimeException('Baris barang tidak terbaca.');
        }
        $detail = [];
        $sum = 0;
        $notes = [];
        foreach ($items as $item) {
            $qty = $this->decimal($item[3], 3);
            $rate = $this->decimal($item[5], 2);
            $amount = $this->decimal($item[6], 2);
            if ((float) $qty <= 0) {
                throw new RuntimeException('Qty harus lebih besar dari nol.');
            }
            if (abs(round((float) $qty * (float) $rate) - (float) $amount) > 1) {
                $notes[] = 'Baris '.$item[1].': Qty × Tarif tidak sama dengan Biaya.';
            }
            $detail[] = ['line' => (int) $item[1], 'name' => preg_replace('/\s+/', ' ', trim($item[2])), 'quantity' => $qty, 'unit' => $item[4], 'rate' => $rate, 'amount' => $amount];
            $sum += (float) $amount;
        }
        if (count(array_unique(array_column($detail, 'line'))) !== count($detail)) {
            throw new RuntimeException('Nomor baris barang ganda.');
        }
        $total = $this->decimal($table[2], 2);
        if (abs($sum - (float) $total) > 1) {
            $notes[] = 'Total tidak sama dengan jumlah Biaya.';
        }

        return [$detail, $total, $notes];
    }

    /** Pembacaan barang yang longgar untuk isian awal saat tabel barang tidak terbaca utuh. */
    private function looseItems(string $block): array
    {
        if (! preg_match('/No\.?\s+Nama\s+Barang\s+Qty\s+Satuan\s+Tarif\s+Biaya(.*?)(?:\bTotal\b|$)/is', $block, $table)) {
            return [];
        }
        preg_match_all('/(?:^|\s)(\d+)\s+(.+?)\s+([\d.,]+)\s+([A-Z]{1,20})\s+([\d.,]+)\s+([\d.,]+)(?=\s|$)/s', trim($table[1]), $items, PREG_SET_ORDER);
        $out = [];
        foreach ($items as $item) {
            $num = function (string $v, int $s) {
                try {
                    return $this->decimal($v, $s);
                } catch (RuntimeException) {
                    return '';
                }
            };
            $out[] = ['name' => preg_replace('/\s+/', ' ', trim($item[2])), 'quantity' => $num($item[3], 3), 'unit' => $item[4], 'rate' => $num($item[5], 2)];
        }

        return $out;
    }

    /**
     * Teks petunjuk kegiatan untuk ditebak dengan kata kunci di Data Master (ActivityGuesser):
     * kolom Referensi di kepala dokumen; bila kosong, kalimat pembuka (format lama).
     * Note PO STO dan Kondisi Penyerahan tidak dipakai.
     */
    private function activityHint(string $block, array $info): string
    {
        if (! empty($info['reference'])) {
            return trim($info['reference']);
        }
        // Referensi kosong (format lama): kalimat pembuka "Mohon dilaksanakan pemuatan barang berikut".
        $head = preg_split('/\bNo\.?\s+Nama\s+Barang\b/i', $block, 2)[0];
        $text = trim(preg_replace('/\s+/u', ' ', preg_replace('/\[\[PAGE:\d+\]\]/', '', $head)));

        return preg_match('/\bMohon\b(.{0,120}?)\bberikut\b/iu', $text, $m) ? 'Mohon'.$m[1] : '';
    }

    /** Ambil nilai "Asal : ..." / "Tujuan : ..." dari Note PO STO. */
    public function noteLocation(?string $note, string $label): ?string
    {
        if (! $note) {
            return null;
        }
        $other = $label === 'Asal' ? 'Tujuan' : 'Asal';
        if (! preg_match('/(?<![\p{L}])'.$label.'(?:\s+Barang)?\s*[:=]\s*([^\n]*)(?:\n\s*([^\n]*))?/iu', $note, $m)) {
            return null;
        }
        $value = trim($m[1]);
        // Nilai di baris berikutnya bila setelah titik dua kosong.
        if ($value === '' && isset($m[2]) && ! preg_match('/^\s*[\p{L} ]{1,30}[:=]/u', $m[2])) {
            $value = trim($m[2]);
        }
        // "Asal : X - Tujuan : Y" dalam satu baris.
        $value = preg_split('/\s*[-–,;|\/]?\s*(?<![\p{L}])'.$other.'(?:\s+Barang)?\s*[:=]/iu', $value, 2)[0];
        $value = trim(preg_replace('/\s+/u', ' ', $value), " \t-–,;:.");

        return $value === '' ? null : mb_substr($value, 0, 250);
    }

    /** Kolom keterangan PO yang ikut disimpan bila ada. */
    public const INFO_FIELDS = ['mode', 'delivery_terms', 'reference', 'owner', 'arrive_by', 'pickup_by', 'po_note'];

    /** Keterangan PO: Moda, Kondisi Penyerahan, Referensi, Pemilik Barang, batas waktu, dan Note PO STO. */
    private function info(string $block): array
    {
        $block = preg_replace('/\[\[PAGE:\d+\]\]/', '', $block);
        // Hanya bagian kepala (sampai tabel barang), agar "Referensi" di dalam Note tidak terbaca.
        $head = preg_split('/\bNo\.?\s+Nama\s+Barang\b/i', $block, 2)[0];
        $field = function (string $label) use ($head): ?string {
            if (! preg_match('/^[ \t]*'.$label.'[ \t]*:[ \t]*(.*)$/imu', $head, $m)) {
                return null;
            }
            $value = trim(preg_replace('/\s+/u', ' ', $m[1]));

            return $value === '' ? null : mb_substr($value, 0, 250);
        };

        $out = [
            'mode' => ($v = $field('Moda')) ? mb_substr($v, 0, 30) : null,
            'delivery_terms' => $field('Kondisi\s+Penyerahan'),
            'reference' => $field('Referensi'),
            'owner' => ($v = $field('Pemilik\s+Barang')) ? mb_substr($v, 0, 150) : null,
            'arrive_by' => $this->longDate($field('Batas\s+Waktu\s+Sampai\s+di\s+Tujuan')),
            'pickup_by' => $this->longDate($field('Batas\s+Waktu\s+Pengambilan')),
            'po_note' => null,
        ];

        // Note PO STO: dari label sampai blok tanda tangan (baris nama penerima / garis bawah).
        if (preg_match('/\bNote\s+PO\s+STO\s*:?(.*)$/isu', $block, $n)) {
            $recipient = preg_match('/Kepada\s+Yth\s*:\s*\n\s*([^\n]+)/iu', $block, $r) ? trim($r[1]) : null;
            $lines = [];
            foreach (preg_split('/\n/', $n[1]) as $i => $line) {
                $line = trim(preg_replace('/\s+/u', ' ', $line));
                if ($i === 0) {
                    $line = ltrim($line, ': ');
                }
                if (str_contains($line, '___') || ($recipient && $i > 0 && str_starts_with(mb_strtoupper($line), mb_strtoupper($recipient)))) {
                    break;
                }
                if ($line !== '') {
                    $lines[] = $line;
                }
            }
            $out['po_note'] = $lines ? mb_substr(implode("\n", $lines), 0, 2000) : null;
        }

        return $out;
    }

    /** "31 October 2026" / "31 Oktober 2026" / "31.10.2026" → "2026-10-31", atau null. */
    private function longDate(?string $value): ?string
    {
        if (! $value) {
            return null;
        }
        if (preg_match('/^(\d{1,2})[.\/-](\d{1,2})[.\/-](\d{4})$/', $value, $d) && checkdate((int) $d[2], (int) $d[1], (int) $d[3])) {
            return sprintf('%04d-%02d-%02d', $d[3], $d[2], $d[1]);
        }
        $months = ['jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'may' => 5, 'mei' => 5, 'jun' => 6, 'jul' => 7, 'aug' => 8, 'agu' => 8, 'agt' => 8,
            'sep' => 9, 'oct' => 10, 'okt' => 10, 'nov' => 11, 'dec' => 12, 'des' => 12];
        if (preg_match('/^(\d{1,2})\s+([a-z]+)\s+(\d{4})$/i', $value, $d)) {
            $month = $months[strtolower(substr($d[2], 0, 3))] ?? null;
            if ($month && checkdate($month, (int) $d[1], (int) $d[3])) {
                return sprintf('%04d-%02d-%02d', $d[3], $month, $d[1]);
            }
        }

        return null;
    }

    private function location(string $block, string $label, string $next): string
    {
        if (! preg_match('/(?<!Pengelola\s)\b'.$label.'\s+Barang\s*:(.*?)\b'.$next.'\s*:/is', $block, $m)) {
            throw new RuntimeException("$label barang tidak terbaca.");
        }
        $value = preg_replace('/Pengelola\s+Barang\s+(?:Asal|Tujuan)\s*:[^\n]*/i', '', $m[1]);
        $value = preg_replace('/\[\[PAGE:\d+\]\]/', '', $value);
        $value = trim(preg_replace('/[ \t]+/', ' ', $value));
        if ($value === '') {
            throw new RuntimeException("$label barang kosong.");
        }

        return $value;
    }

    public function decimal(string $value, int $scale): string
    {
        // Format Indonesia: titik ribuan, koma desimal. Tidak mengubah 172,400 menjadi 172400.
        if (! preg_match('/^(?:\d+|\d{1,3}(?:\.\d{3})+)(?:,\d{1,'.$scale.'})?$/', $value)) {
            throw new RuntimeException('Format angka tidak valid: '.$value);
        }
        $normalized = str_replace(',', '.', str_replace('.', '', $value));
        [$whole, $fraction] = array_pad(explode('.', $normalized, 2), 2, '');
        if (strlen(ltrim($whole, '0')) > 18 - $scale) {
            throw new RuntimeException('Angka melebihi kapasitas kolom.');
        }

        return $whole.'.'.str_pad($fraction, $scale, '0');
    }
}
