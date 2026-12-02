{{--
    Form tambah / ubah STO (hanya isi form; tombol simpan ada pada footer modal lewat atribut form="").
    Parameter: $formId, $action, $method (POST|PUT), $sto (Sto|null), $modalId, $formName, $submitted (bool)
--}}
@php
    $bag = $submitted ? $errors->getBag('sto') : new \Illuminate\Support\MessageBag();
    $val = fn (string $key, $default = '') => $submitted ? old($key, '') : $default;
    $trim = fn ($n, int $d) => rtrim(rtrim(number_format((float) $n, $d, '.', ''), '0'), '.');
    if ($submitted) {
        $items = array_values(array_filter((array) old('items', []), 'is_array'));
    } elseif ($sto) {
        $items = $sto->items->map(fn ($it) => [
            'name' => $it->name,
            'quantity' => $trim($it->quantity, 3),
            'unit' => $it->unit,
            'rate' => $trim($it->rate, 2),
        ])->all();
    } else {
        $items = [];
    }
    if (count($items) === 0) {
        $items = [['name' => '', 'quantity' => '', 'unit' => 'TON', 'rate' => '']];
    }
@endphp
<form id="{{ $formId }}" method="post" action="{{ $action }}" data-sto-form data-loading @if($submitted && $sto) data-reload-on-cancel @endif>
    @csrf
    @if($method !== 'POST') @method($method) @endif
    <input type="hidden" name="_modal" value="{{ $modalId }}">
    <input type="hidden" name="_form" value="{{ $formName }}">
    @if($formName === 'create')
        {{-- Diisi saat "Tambah manual" dari STO gagal dibaca: menautkan STO ke halaman PDF sumbernya. --}}
        <input type="hidden" name="import_batch_id" value="{{ $submitted ? old('import_batch_id') : '' }}" data-prefill-field="import_batch_id">
        <input type="hidden" name="source_page" value="{{ $submitted ? old('source_page') : '' }}" data-prefill-field="source_page">
        <input type="hidden" name="_prefill_source" value="{{ $submitted ? old('_prefill_source') : '' }}" data-prefill-field="source">
        <input type="hidden" name="_prefill_pdf" value="{{ $submitted ? old('_prefill_pdf') : '' }}" data-prefill-field="pdf">
    @endif

    @if($bag->any())
        <div class="alert alert-error" role="alert">
            <x-icon name="alert" :size="18" />
            <div>
                <strong>Periksa isian berikut:</strong>
                <ul>@foreach($bag->all() as $message)<li>{{ $message }}</li>@endforeach</ul>
            </div>
        </div>
    @endif

    <h3 class="form-section">Data dokumen</h3>
    <div class="form-grid">
        <div class="field">
            <label class="field-label" for="{{ $formId }}-number">Nomor STO</label>
            <input class="input {{ $bag->has('number') ? 'is-invalid' : '' }}" id="{{ $formId }}-number" name="number" value="{{ $val('number', $sto?->number ?? '') }}" maxlength="40" required autocomplete="off" placeholder="mis. 5120391918">
        </div>
        <div class="field">
            <label class="field-label" for="{{ $formId }}-date">Tanggal STO</label>
            <input class="input {{ $bag->has('document_date') ? 'is-invalid' : '' }}" id="{{ $formId }}-date" type="date" name="document_date" value="{{ $val('document_date', $sto?->document_date?->format('Y-m-d') ?? '') }}" required>
        </div>
        <div class="field">
            <label class="field-label" for="{{ $formId }}-activity">Kegiatan</label>
            @php
                $activity = $val('activity', $sto?->activity ?? '');
                $activityList = $activityOptions ?? [];
                if ($activity !== '' && ! in_array($activity, $activityList, true)) {
                    $activityList[] = $activity;
                }
            @endphp
            <select class="select {{ $bag->has('activity') ? 'is-invalid' : '' }}" id="{{ $formId }}-activity" name="activity" required>
                <option value="" @selected($activity === '')>Pilih kegiatan</option>
                @foreach($activityList as $name)
                    <option value="{{ $name }}" @selected($activity === $name)>{{ $name }}</option>
                @endforeach
            </select>
        </div>
        <div class="field">
            <label class="field-label" for="{{ $formId }}-group">Kelompok alat <span class="optional">(boleh nanti)</span></label>
            @php
                $groupId = (string) $val('equipment_group_id', $sto?->equipment_group_id ?? '');
                $groupList = collect($groupOptions ?? []);
                if ($sto?->group && ! $groupList->contains('id', $sto->group->id)) {
                    $groupList->push($sto->group);
                }
            @endphp
            <select class="select {{ $bag->has('equipment_group_id') ? 'is-invalid' : '' }}" id="{{ $formId }}-group" name="equipment_group_id">
                <option value="" @selected($groupId === '')>Belum dipilih</option>
                @foreach($groupList as $g)
                    <option value="{{ $g->id }}" @selected($groupId === (string) $g->id)>{{ $g->label() }}@if($g->units) · unit {{ $g->units }}@endif</option>
                @endforeach
            </select>
            @if($groupList->isEmpty())<span class="hint">Belum ada kelompok. Buat di menu <a href="{{ route('master.show', 'kelompok') }}">Kelompok Alat</a>.</span>@endif
        </div>
    </div>

    <h3 class="form-section">Rute</h3>
    <div class="form-grid">
        <div class="field">
            <label class="field-label" for="{{ $formId }}-origin">Asal (dari / muat)</label>
            <textarea class="textarea {{ $bag->has('origin') ? 'is-invalid' : '' }}" id="{{ $formId }}-origin" name="origin" rows="3" maxlength="1000" required placeholder="Nama gudang/pelabuhan di baris pertama, alamat di baris berikutnya">{{ $val('origin', $sto?->origin ?? '') }}</textarea>
        </div>
        <div class="field">
            <label class="field-label" for="{{ $formId }}-destination">Tujuan (ke / bongkar)</label>
            <textarea class="textarea {{ $bag->has('destination') ? 'is-invalid' : '' }}" id="{{ $formId }}-destination" name="destination" rows="3" maxlength="1000" required placeholder="Nama gudang/pelabuhan di baris pertama, alamat di baris berikutnya">{{ $val('destination', $sto?->destination ?? '') }}</textarea>
        </div>
    </div>

    <div class="items-block">
        <div class="items-head">
            <h3>Barang</h3>
            <button type="button" class="btn btn-secondary btn-sm" data-item-add><x-icon name="plus" :size="16" />Tambah baris</button>
        </div>
        <datalist id="{{ $formId }}-units">@foreach($unitOptions ?? ['TON', 'KG'] as $u)<option value="{{ $u }}"></option>@endforeach</datalist>
        <div class="item-list" data-item-list>
            @foreach($items as $i => $item)
                @include('sto._item_row', ['i' => $i, 'item' => $item, 'bag' => $bag, 'rid' => $formId])
            @endforeach
        </div>
        <template data-item-template>
            @include('sto._item_row', ['i' => '__INDEX__', 'item' => ['name' => '', 'quantity' => '', 'unit' => 'TON', 'rate' => ''], 'bag' => new \Illuminate\Support\MessageBag(), 'rid' => $formId])
        </template>
        <div class="items-total"><span>Total biaya</span><strong>Rp <span data-total>0</span></strong></div>
    </div>

    <h3 class="form-section">Boleh diisi nanti <small>bisa juga lewat Lengkapi cepat</small></h3>
    <div class="form-grid form-grid-3">
        <div class="field">
            <label class="field-label" for="{{ $formId }}-soj">SOJ <span class="optional">(status finish)</span></label>
            <input class="input {{ $bag->has('soj') ? 'is-invalid' : '' }}" id="{{ $formId }}-soj" name="soj" value="{{ $val('soj', $sto?->soj ?? '') }}" maxlength="100" autocomplete="off" placeholder="mis. so 1551">
        </div>
        <div class="field">
            <label class="field-label" for="{{ $formId }}-mmj">MMJ</label>
            <input class="input {{ $bag->has('mmj') ? 'is-invalid' : '' }}" id="{{ $formId }}-mmj" name="mmj" value="{{ $val('mmj', $sto?->mmj ?? '') }}" maxlength="100" autocomplete="off">
        </div>
        <div class="field">
            <label class="field-label" for="{{ $formId }}-hpp">HPP (Rp)</label>
            <input class="input num {{ $bag->has('hpp') ? 'is-invalid' : '' }}" id="{{ $formId }}-hpp" name="hpp" value="{{ $val('hpp', $sto ? \App\Support\Format::numberInput($sto->hpp) : '') }}" inputmode="decimal" autocomplete="off" placeholder="mis. 3.500.000" data-money>
            <span class="hint">Laba = Total biaya − HPP.</span>
        </div>
    </div>
</form>
