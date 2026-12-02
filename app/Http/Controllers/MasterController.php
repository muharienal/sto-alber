<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\EquipmentGroup;
use App\Models\EquipmentType;
use App\Models\EquipmentUnit;
use App\Models\MeasureUnit;
use App\Models\Sto;
use App\Models\StoItem;
use App\Support\Format;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\Rule;

/**
 * Menu data master, masing-masing berdiri sendiri dan diatur pengguna (admin maupun petugas):
 * Kegiatan, Jenis Alat, Unit Alat, Kelompok Alat, Satuan.
 *
 * Setiap jenis didefinisikan di defs(): model, kolom tabel, isian form, aturan validasi,
 * hitungan "dipakai", dan efek ganti nama. Data yang sudah dipakai tidak dihapus, cukup dinonaktifkan.
 */
class MasterController extends Controller
{
    public const TYPES = ['kegiatan', 'jenis-alat', 'unit', 'kelompok', 'satuan'];

    public function show(string $type)
    {
        $def = $this->def($type);
        $items = $def['query']()->get();

        return view('master.show', [
            'type' => $type,
            'def' => $def,
            'items' => $items,
            'usage' => $def['usage']($items),
        ]);
    }

    public function store(Request $r, string $type)
    {
        $def = $this->def($type);
        $data = $this->validated($r, $def);
        $extra = $data['_extra'] ?? [];
        unset($data['_extra']);
        $model = DB::transaction(function () use ($def, $data, $extra) {
            $m = $def['model']::create($data + (isset($def['sorted']) ? ['sort' => (int) $def['model']::max('sort') + 1] : []));
            ($def['afterSave'] ?? fn () => null)($m, $extra);

            return $m;
        });

        return $this->done($type, ucfirst($def['singular']).' '.$def['label']($model).' ditambahkan.');
    }

    public function update(Request $r, string $type, int $id)
    {
        $def = $this->def($type);
        $model = $def['model']::findOrFail($id);
        $data = $this->validated($r, $def, $model);
        $extra = $data['_extra'] ?? [];
        unset($data['_extra']);
        DB::transaction(function () use ($def, $model, $data, $extra) {
            $before = $model->replicate();
            $model->update($data);
            ($def['renamed'] ?? fn () => null)($before, $model);
            ($def['afterSave'] ?? fn () => null)($model, $extra);
        });

        return $this->done($type, ucfirst($def['singular']).' '.$def['label']($model).' disimpan.');
    }

    public function destroy(string $type, int $id)
    {
        $def = $this->def($type);
        $model = $def['model']::findOrFail($id);
        if (($def['usage'](collect([$model]))[$model->id] ?? 0) > 0) {
            return $this->done($type, ucfirst($def['singular']).' ini sudah dipakai, jadi tidak bisa dihapus. Nonaktifkan saja.', 'error');
        }
        $model->delete();

        return $this->done($type, ucfirst($def['singular']).' '.$def['label']($model).' dihapus.');
    }

    /* ------------------------------------------------------------------ */

    private function validated(Request $r, array $def, ?Model $current = null): array
    {
        $input = [];
        foreach ($def['fields'] as $f) {
            $v = $r->input($f['name']);
            if (is_string($v)) {
                $v = preg_replace('/\s+/u', ' ', trim($v));
                $v = $v === '' ? null : $v;
                if (! empty($f['upper']) && $v !== null) {
                    $v = mb_strtoupper($v);
                }
                if (($f['type'] ?? 'text') === 'number') {
                    $v = Format::parseNumber($v);
                }
            }
            $input[$f['name']] = $v;
        }
        $r->merge($input);

        $rules = ['is_active' => ['nullable', 'boolean']];
        $attrs = [];
        foreach ($def['fields'] as $f) {
            $rules[$f['name']] = is_callable($f['rules']) ? $f['rules']($current, $r) : $f['rules'];
            $attrs[$f['name']] = $f['label'];
        }
        $data = $r->validateWithBag('master', $rules, [], $attrs);
        $data['is_active'] = (bool) ($data['is_active'] ?? true);

        foreach ($def['fields'] as $f) {
            if (! empty($f['virtual'])) {
                $data['_extra'][$f['name']] = $data[$f['name']] ?? null;
                unset($data[$f['name']]);
            } elseif (isset($f['clean'])) {
                $data[$f['name']] = $f['clean']($data[$f['name']] ?? null);
            }
        }

        return $data;
    }

    private function done(string $type, string $message, string $flash = 'success')
    {
        return redirect()->route('master.show', $type)->with($flash, $message);
    }

    private function def(string $type): array
    {
        abort_unless(in_array($type, self::TYPES, true), 404);

        return match ($type) {
            'kegiatan' => $this->activityDef(),
            'jenis-alat' => $this->typeDef(),
            'unit' => $this->unitDef(),
            'kelompok' => $this->groupDef(),
            'satuan' => $this->measureDef(),
        };
    }

    /* ---------------- Kegiatan ---------------- */

    private function activityDef(): array
    {
        return [
            'title' => 'Kegiatan',
            'singular' => 'kegiatan',
            'icon' => 'tag',
            'intro' => 'Pilihan kegiatan di setiap STO. Saat impor PDF, kegiatan dipilih otomatis bila semua kata kuncinya ada di dokumen (kalimat pembuka, Referensi, Kondisi Penyerahan, Note PO STO). Pengimpor tetap mengecek.',
            'hint' => new HtmlString('Kata kunci dipisah koma. Kata berimbuhan dianggap sama: <i>pemuatan</i> = muat, <i>pemindahan</i> = pindah, <i>pengeluaran</i> = keluar, <i>penjumbohan</i> = jumbo, <i>penyobekan</i> = sobek, <i>reclaming</i> = conveyor. Awali dengan <b>non</b> untuk kata yang tidak boleh ada, mis. <code>handling, non muat</code>.'),
            'model' => Activity::class,
            'sorted' => true,
            'query' => fn () => Activity::orderByDesc('is_active')->orderBy('sort')->orderBy('name'),
            'label' => fn ($m) => $m->name,
            'usage' => fn ($items) => Sto::withTrashed()->whereIn('activity', $items->pluck('name'))
                ->select('activity', DB::raw('COUNT(*) AS n'))->groupBy('activity')->pluck('n', 'activity')
                ->mapWithKeys(fn ($n, $name) => [$items->firstWhere('name', $name)?->id => $n])->all(),
            'usageText' => fn ($n) => $n.' STO',
            'renamed' => function ($before, $after) {
                if ($before->name !== $after->name) {
                    Sto::withTrashed()->where('activity', $before->name)->update(['activity' => $after->name]);
                }
            },
            'columns' => [
                'Kegiatan' => fn ($m) => new HtmlString('<span class="badge badge-'.Format::activityTone($m->name).'">'.e($m->name).'</span>'),
                'Kata kunci di dokumen' => fn ($m) => new HtmlString(collect($m->keywordList())->map(fn ($k) => str_starts_with($k, 'non ')
                    ? '<span class="kw is-not">tanpa “'.e(substr($k, 4)).'”</span>' : '<span class="kw">'.e($k).'</span>')->implode(' ') ?: '<span class="muted">— tidak ditebak otomatis</span>'),
            ],
            'fields' => [
                ['name' => 'name', 'label' => 'Nama kegiatan', 'placeholder' => 'mis. Penjumbohan',
                    'rules' => fn ($cur) => ['required', 'string', 'max:100', Rule::unique('activities', 'name')->ignore($cur?->id)]],
                ['name' => 'keywords', 'label' => 'Kata kunci di dokumen', 'optional' => true, 'placeholder' => 'mis. jumbo',
                    'help' => 'Dipisah koma. Kosongkan bila tidak ingin ditebak otomatis.',
                    'rules' => ['nullable', 'string', 'max:255'],
                    'clean' => fn ($v) => ($l = array_unique(array_filter(array_map(fn ($k) => mb_strtolower(trim($k)), explode(',', (string) $v))))) ? implode(', ', $l) : null],
            ],
        ];
    }

    /* ---------------- Jenis Alat ---------------- */

    private function typeDef(): array
    {
        return [
            'title' => 'Jenis Alat',
            'singular' => 'jenis alat',
            'icon' => 'package',
            'intro' => 'Jenis alat berat, mis. Forklift, Payloader, Wheel Loader. Dipakai di Unit Alat dan Kelompok Alat.',
            'model' => EquipmentType::class,
            'sorted' => true,
            'query' => fn () => EquipmentType::orderByDesc('is_active')->orderBy('sort')->orderBy('name'),
            'label' => fn ($m) => $m->name,
            'usage' => function ($items) {
                $g = EquipmentGroup::whereIn('type', $items->pluck('name'))->select('type', DB::raw('COUNT(*) AS n'))->groupBy('type')->pluck('n', 'type');
                $u = EquipmentUnit::whereIn('type', $items->pluck('name'))->select('type', DB::raw('COUNT(*) AS n'))->groupBy('type')->pluck('n', 'type');

                return $items->mapWithKeys(fn ($m) => [$m->id => (int) ($g[$m->name] ?? 0) + (int) ($u[$m->name] ?? 0)])->all();
            },
            'usageText' => fn ($n) => $n.' unit/kelompok',
            'renamed' => function ($before, $after) {
                if ($before->name !== $after->name) {
                    EquipmentGroup::where('type', $before->name)->update(['type' => $after->name]);
                    EquipmentUnit::where('type', $before->name)->update(['type' => $after->name]);
                }
            },
            'columns' => [
                'Jenis alat' => fn ($m) => new HtmlString('<strong>'.e($m->name).'</strong>'),
                'Keterangan' => fn ($m) => $m->note ?? '—',
            ],
            'fields' => [
                ['name' => 'name', 'label' => 'Nama jenis alat', 'placeholder' => 'mis. Forklift',
                    'rules' => fn ($cur) => ['required', 'string', 'max:50', Rule::unique('equipment_types', 'name')->ignore($cur?->id)]],
                ['name' => 'note', 'label' => 'Keterangan', 'optional' => true, 'rules' => ['nullable', 'string', 'max:255']],
            ],
        ];
    }

    /* ---------------- Unit Alat ---------------- */

    private function unitDef(): array
    {
        $types = fn ($cur = null) => array_values(array_unique(array_filter([...EquipmentType::activeNames(), $cur?->type])));

        return [
            'title' => 'Unit Alat',
            'singular' => 'unit alat',
            'icon' => 'truck',
            'intro' => 'Daftar unit alat/kendaraan bernomor, mis. Forklift 48. Unit dipilih di Kelompok Alat (seperti deretan nomor unit di kepala blok spreadsheet).',
            'model' => EquipmentUnit::class,
            'query' => fn () => EquipmentUnit::with('groups')->orderByDesc('is_active')->orderBy('type')->orderByRaw('LENGTH(code)')->orderBy('code'),
            'label' => fn ($m) => $m->label(),
            'usage' => fn ($items) => DB::table('equipment_group_unit')->whereIn('equipment_unit_id', $items->pluck('id'))
                ->select('equipment_unit_id', DB::raw('COUNT(*) AS n'))->groupBy('equipment_unit_id')->pluck('n', 'equipment_unit_id')->all(),
            'usageText' => fn ($n) => $n.' kelompok',
            'columns' => [
                'Jenis alat' => fn ($m) => $m->type,
                'Nomor unit' => fn ($m) => new HtmlString('<strong class="num">'.e($m->code).'</strong>'),
                'Keterangan' => fn ($m) => $m->note ?? '—',
                'Kelompok' => fn ($m) => $m->groups->map->area->implode(', ') ?: '—',
            ],
            'fields' => [
                ['name' => 'type', 'label' => 'Jenis alat', 'type' => 'select', 'options' => fn ($cur) => array_combine($types($cur), $types($cur)),
                    'empty' => 'Pilih jenis alat', 'rules' => fn ($cur) => ['required', Rule::in($types($cur))]],
                ['name' => 'code', 'label' => 'Nomor unit', 'placeholder' => 'mis. 48', 'upper' => true,
                    'rules' => fn ($cur, $r) => ['required', 'string', 'max:30', Rule::unique('equipment_units', 'code')->where('type', $r->input('type'))->ignore($cur?->id)]],
                ['name' => 'note', 'label' => 'Keterangan', 'optional' => true, 'placeholder' => 'mis. merk / kapasitas / nomor polisi', 'rules' => ['nullable', 'string', 'max:255']],
            ],
            'afterSave' => function ($unit) {
                // Teks nomor unit di kelompok ikut diperbarui bila nomornya diganti.
                foreach ($unit->groups as $g) {
                    $g->syncUnits($g->equipmentUnits()->pluck('equipment_units.id')->all());
                }
            },
        ];
    }

    /* ---------------- Kelompok Alat ---------------- */

    private function groupDef(): array
    {
        $types = fn ($cur = null) => array_values(array_unique(array_filter([...EquipmentType::activeNames(), $cur?->type])));

        return [
            'title' => 'Kelompok Alat',
            'singular' => 'kelompok alat',
            'icon' => 'layers',
            'intro' => 'Sama seperti blok *1, *2 … di sheet bulanan: jenis alat, area/gudang, dan unit yang bertugas. Dipilih di setiap STO dan dipakai di Laporan Bulanan.',
            'model' => EquipmentGroup::class,
            'sorted' => true,
            'query' => fn () => EquipmentGroup::with('equipmentUnits')->orderByDesc('is_active')->orderBy('type')->orderBy('sort')->orderBy('area'),
            'label' => fn ($m) => $m->label(),
            'usage' => fn ($items) => Sto::withTrashed()->whereIn('equipment_group_id', $items->pluck('id'))
                ->select('equipment_group_id', DB::raw('COUNT(*) AS n'))->groupBy('equipment_group_id')->pluck('n', 'equipment_group_id')->all(),
            'usageText' => fn ($n) => $n.' STO',
            'columns' => [
                'Jenis alat' => fn ($m) => new HtmlString('<strong>'.e($m->type).'</strong>'),
                'Area / gudang' => fn ($m) => $m->area,
                'Unit' => fn ($m) => $m->units ?? '—',
                'Catatan' => fn ($m) => $m->note ?? '—',
            ],
            'fields' => [
                ['name' => 'type', 'label' => 'Jenis alat', 'type' => 'select', 'options' => fn ($cur) => array_combine($types($cur), $types($cur)),
                    'empty' => 'Pilih jenis alat', 'rules' => fn ($cur) => ['required', Rule::in($types($cur))]],
                ['name' => 'area', 'label' => 'Area / gudang', 'placeholder' => 'mis. GMG, GBB', 'rules' => ['required', 'string', 'max:150']],
                ['name' => 'unit_ids', 'label' => 'Unit yang bertugas', 'type' => 'units', 'optional' => true, 'virtual' => true,
                    'help' => 'Centang unit dari menu Unit Alat.',
                    'rules' => ['nullable', 'array'], 'value' => fn ($m) => $m?->equipmentUnits->pluck('id')->all() ?? []],
                ['name' => 'note', 'label' => 'Catatan', 'optional' => true, 'placeholder' => 'mis. material Urea', 'rules' => ['nullable', 'string', 'max:255']],
            ],
            'afterSave' => function ($group, $extra) {
                $ids = EquipmentUnit::whereKey(array_map('intval', (array) ($extra['unit_ids'] ?? [])))->pluck('id')->all();
                $group->syncUnits($ids);
            },
        ];
    }

    /* ---------------- Satuan ---------------- */

    private function measureDef(): array
    {
        return [
            'title' => 'Satuan',
            'singular' => 'satuan',
            'icon' => 'ruler',
            'intro' => 'Satuan barang (TON, KG, ZAK, …). Isi faktor ke ton agar satuan itu ikut dihitung ke tonase di dashboard, rekap, dan laporan.',
            'model' => MeasureUnit::class,
            'sorted' => true,
            'query' => fn () => MeasureUnit::orderByDesc('is_active')->orderBy('sort')->orderBy('code'),
            'label' => fn ($m) => $m->code,
            'usage' => fn ($items) => StoItem::whereIn(DB::raw('UPPER(unit)'), $items->pluck('code'))
                ->select(DB::raw('UPPER(unit) AS u'), DB::raw('COUNT(*) AS n'))->groupBy(DB::raw('UPPER(unit)'))->pluck('n', 'u')
                ->mapWithKeys(fn ($n, $code) => [$items->firstWhere('code', $code)?->id => $n])->all(),
            'usageText' => fn ($n) => $n.' baris barang',
            'renamed' => function ($before, $after) {
                if ($before->code !== $after->code) {
                    StoItem::where(DB::raw('UPPER(unit)'), $before->code)->update(['unit' => $after->code]);
                }
            },
            'columns' => [
                'Kode' => fn ($m) => new HtmlString('<strong>'.e($m->code).'</strong>'),
                'Nama' => fn ($m) => $m->name ?? '—',
                'Faktor ke ton' => fn ($m) => $m->ton_factor === null ? new HtmlString('<span class="muted">tidak dihitung</span>')
                    : '1 '.$m->code.' = '.rtrim(rtrim(number_format((float) $m->ton_factor, 6, ',', '.'), '0'), ',').' ton',
            ],
            'fields' => [
                ['name' => 'code', 'label' => 'Kode satuan', 'placeholder' => 'mis. TON', 'upper' => true,
                    'rules' => fn ($cur) => ['required', 'string', 'max:20', Rule::unique('measure_units', 'code')->ignore($cur?->id)]],
                ['name' => 'name', 'label' => 'Nama', 'optional' => true, 'placeholder' => 'mis. Ton', 'rules' => ['nullable', 'string', 'max:100']],
                ['name' => 'ton_factor', 'label' => 'Faktor ke ton', 'type' => 'number', 'optional' => true, 'placeholder' => 'mis. 1 atau 0,001',
                    'help' => '1 untuk TON, 0,001 untuk KG, 0,05 untuk ZAK 50 kg. Kosongkan bila tidak dihitung ke tonase.',
                    'rules' => ['nullable', 'numeric', 'min:0', 'max:100000']],
            ],
        ];
    }
}
