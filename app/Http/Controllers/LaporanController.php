<?php

namespace App\Http\Controllers;

use App\Models\EquipmentGroup;
use App\Models\Sto;
use App\Support\Format;
use App\Support\Tonnage;
use App\Support\XlsxWriter;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Laporan Bulanan: pengganti sheet bulanan di spreadsheet POSTO (JAN 26, FEB 26, …).
 * STO satu bulan dikelompokkan per kelompok alat (blok *1, *2 …), dengan kolom
 * PO STO, Material, Dari, Ke, Tonase, Biaya, Kegiatan, SOJ (status finish), HPP, Laba.
 */
class LaporanController extends Controller
{
    public function index(Request $r)
    {
        return view('laporan.index', $this->data($r));
    }

    public function export(Request $r)
    {
        $d = $this->data($r);
        abort_unless(class_exists(\ZipArchive::class), 500, 'Ekstensi PHP zip belum aktif, Excel tidak bisa dibuat.');

        $xlsx = new XlsxWriter([
            ['Kelompok', 'text', 26], ['Unit', 'text', 18], ['No', 'int', 5], ['PO STO', 'text', 13], ['Tanggal', 'date', 11],
            ['Material', 'text', 28], ['Dari / Muat', 'text', 24], ['Ke / Bongkar', 'text', 24], ['Tonase', 'qty', 11], ['Satuan', 'text', 8],
            ['Biaya', 'money', 14], ['Kegiatan', 'text', 22], ['SOJ (finish)', 'text', 14], ['MMJ', 'text', 14],
            ['HPP', 'money', 14], ['Laba', 'money', 14],
        ]);
        foreach ($d['blocks'] as $block) {
            foreach ($block['stos'] as $n => $sto) {
                foreach ($sto->items->values() as $i => $item) {
                    $first = $i === 0;
                    $xlsx->addRow([
                        $block['label'], $block['group']?->units, $first ? $n + 1 : null, $first ? $sto->number : null,
                        $first ? $sto->document_date->format('Y-m-d') : null, $item->name,
                        $first ? Format::place($sto->origin) : null, $first ? Format::place($sto->destination) : null,
                        $item->quantity, $item->unit, $item->amount, $first ? $sto->activity : null,
                        $first ? $sto->soj : null, $first ? $sto->mmj : null,
                        $first ? $sto->hpp : null, $first && $sto->hpp !== null ? $sto->profit() : null,
                    ]);
                }
            }
        }

        return response()->download($xlsx->save('Laporan '.$d['month']->format('m-Y')), 'laporan-sto-'.$d['month']->format('Y-m').'.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend();
    }

    private function data(Request $r): array
    {
        $key = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string) $r->query('bulan')) ? $r->query('bulan') : now()->format('Y-m');
        $month = Carbon::createFromFormat('Y-m-d', $key.'-01')->startOfDay();
        $type = is_string($r->query('jenis')) ? mb_substr($r->query('jenis'), 0, 50) : '';

        $stos = Sto::with(['items', 'group'])
            ->where('document_date', '>=', $month->toDateString())
            ->where('document_date', '<', $month->copy()->addMonth()->toDateString())
            ->when($type !== '', fn ($q) => $q->whereHas('group', fn ($g) => $g->where('type', $type)))
            ->orderBy('document_date')->orderBy('number')
            ->get();

        // Urutan blok mengikuti Data Master; STO tanpa kelompok di blok terakhir.
        $groups = EquipmentGroup::ordered()->get()->keyBy('id');
        $blocks = [];
        foreach ($stos->groupBy(fn ($s) => $s->equipment_group_id ?? 0) as $gid => $list) {
            $group = $groups->get($gid);
            $blocks[] = [
                'group' => $group,
                'label' => $group ? $group->label() : 'Belum dikelompokkan',
                'stos' => $list->values(),
                'sum' => $this->sum($list),
            ];
        }
        $order = $groups->keys()->flip();
        usort($blocks, fn ($a, $b) => ($a['group'] ? $order[$a['group']->id] : PHP_INT_MAX) <=> ($b['group'] ? $order[$b['group']->id] : PHP_INT_MAX));

        // Ringkasan per jenis alat (Forklift, Payloader, …), seperti kolom ringkasan di sheet bulanan.
        $byType = $stos->groupBy(fn ($s) => $s->group?->type ?? 'Belum dikelompokkan')
            ->map(fn ($list, $t) => ['type' => $t] + $this->sum($list))->sortKeys()->values();

        return [
            'month' => $month,
            'monthKey' => $key,
            'type' => $type,
            'types' => EquipmentGroup::query()->distinct()->orderBy('type')->pluck('type'),
            'blocks' => $blocks,
            'byType' => $byType,
            'total' => $this->sum($stos),
        ];
    }

    /** Jumlah STO, tonase (faktor ton di menu Satuan), biaya, HPP, laba, dan yang sudah finish (SOJ terisi). */
    private function sum(Collection $stos): array
    {
        $ton = 0.0;
        foreach ($stos as $s) {
            foreach ($s->items as $i) {
                $ton += Tonnage::of($i->quantity, $i->unit) ?? 0;
            }
        }
        $withHpp = $stos->whereNotNull('hpp');

        return [
            'count' => $stos->count(),
            'finished' => $stos->filter(fn ($s) => filled($s->soj))->count(),
            'ton' => $ton,
            'amount' => (float) $stos->sum('total'),
            'hpp' => (float) $withHpp->sum('hpp'),
            'profit' => (float) $withHpp->sum('total') - (float) $withHpp->sum('hpp'),
            'hppMissing' => $stos->count() - $withHpp->count(),
        ];
    }
}
