@extends('layouts.app')
@section('title', $def['title'])

@section('content')
@php
    $bag = $errors->getBag('master');
    $openModal = $bag->any() ? old('_modal') : null;
    $val = fn (string $modal, string $key, $default = null) => $openModal === $modal ? old($key, $default) : $default;
    $allUnits = collect($def['fields'])->contains('type', 'units')
        ? \App\Models\EquipmentUnit::orderBy('type')->orderByRaw('LENGTH(code)')->orderBy('code')->get()->groupBy('type')
        : collect();
@endphp

<div class="page-head">
    <div>
        <span class="eyebrow">Data master</span>
        <h1>{{ $def['title'] }}</h1>
        <p class="lead">{{ $def['intro'] }}</p>
    </div>
    <div class="head-actions">
        <button type="button" class="btn btn-cta" data-dialog-open="m-create"><x-icon name="plus" :size="16" />Tambah {{ $def['singular'] }}</button>
    </div>
</div>

@if(session('error'))
    <div class="alert alert-error" role="alert"><x-icon name="alert" :size="18" /><p>{{ session('error') }}</p></div>
@endif

<section class="card list-card master-card" aria-labelledby="m-title">
    <div class="card-head">
        <h2 id="m-title">Daftar {{ $def['singular'] }} <span class="count-pill">{{ $items->where('is_active', true)->count() }} aktif</span></h2>
    </div>
    @if($items->isEmpty())
        <div class="empty">
            <span class="chip-icon"><x-icon :name="$def['icon']" :size="26" /></span>
            <h3>Belum ada {{ $def['singular'] }}</h3>
            <p>Klik "Tambah {{ $def['singular'] }}" untuk mulai mengisi.</p>
        </div>
    @else
        <div class="table-scroll" tabindex="0" role="region" aria-label="Daftar {{ $def['singular'] }}">
            <table class="data-table stack-table">
                <thead>
                    <tr>
                        @foreach($def['columns'] as $label => $fn)<th scope="col">{{ $label }}</th>@endforeach
                        <th scope="col" class="ta-r">Dipakai</th>
                        <th scope="col">Status</th>
                        <th scope="col"><span class="sr-only">Aksi</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($items as $m)
                        <tr class="{{ $m->is_active ? '' : 'is-muted' }}">
                            @foreach($def['columns'] as $label => $fn)<td data-label="{{ $label }}">{{ $fn($m) }}</td>@endforeach
                            <td data-label="Dipakai" class="ta-r num">{{ $def['usageText']($usage[$m->id] ?? 0) }}</td>
                            <td data-label="Status">@if($m->is_active)<span class="status-dot is-on">Aktif</span>@else<span class="status-dot">Nonaktif</span>@endif</td>
                            <td data-label="Aksi" class="ta-r"><button type="button" class="btn btn-secondary btn-sm" data-dialog-open="m-{{ $m->id }}"><x-icon name="edit" :size="15" />Ubah</button></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
    @isset($def['hint'])<p class="hint master-hint">{{ $def['hint'] }}</p>@endisset
</section>

{{-- ================= Dialog tambah / ubah ================= --}}
@foreach(array_merge([null], $items->all()) as $m)
    @php $modal = $m ? 'm-'.$m->id : 'm-create'; $used = $m ? ($usage[$m->id] ?? 0) : 0; @endphp
    <dialog class="modal modal-md" id="{{ $modal }}" aria-labelledby="{{ $modal }}-title" @if($openModal === $modal) data-autoopen @endif>
        <div class="modal-head">
            <span class="chip-icon tone-yellow"><x-icon :name="$def['icon']" :size="20" /></span>
            <div class="titles"><h2 id="{{ $modal }}-title">{{ $m ? 'Ubah' : 'Tambah' }} {{ $def['singular'] }}</h2><p>{{ $m ? $def['label']($m) : $def['title'] }}</p></div>
            <button type="button" class="icon-btn" data-dialog-close aria-label="Tutup"><x-icon name="x" :size="20" /></button>
        </div>
        <form class="modal-body" id="form-{{ $modal }}" method="post" action="{{ $m ? route('master.update', [$type, $m->id]) : route('master.store', $type) }}" data-loading>
            @csrf @if($m) @method('PUT') @endif
            <input type="hidden" name="_modal" value="{{ $modal }}">
            @if($openModal === $modal)@include('master._errors')@endif

            @foreach($def['fields'] as $f)
                @php
                    $fid = $modal.'-'.$f['name'];
                    $ftype = $f['type'] ?? 'text';
                    $current = isset($f['value']) ? $f['value']($m) : $m?->{$f['name']};
                    if ($ftype === 'number' && $current !== null) { $current = rtrim(rtrim(number_format((float) $current, 6, ',', ''), '0'), ','); }
                    $value = $val($modal, $f['name'], $current);
                @endphp
                <div class="field">
                    <label class="field-label" for="{{ $fid }}">{{ $f['label'] }} @if(! empty($f['optional']))<span class="optional">(opsional)</span>@endif</label>
                    @if($ftype === 'select')
                        <select class="select {{ $bag->has($f['name']) ? 'is-invalid' : '' }}" id="{{ $fid }}" name="{{ $f['name'] }}" @if(empty($f['optional'])) required @endif>
                            <option value="">{{ $f['empty'] ?? 'Pilih' }}</option>
                            @foreach($f['options']($m) as $k => $label)
                                <option value="{{ $k }}" @selected((string) $value === (string) $k)>{{ $label }}</option>
                            @endforeach
                        </select>
                    @elseif($ftype === 'units')
                        @php $checked = array_map('intval', (array) $value); @endphp
                        @if($allUnits->isEmpty())
                            <p class="hint">Belum ada unit. Tambahkan dulu di menu <a href="{{ route('master.show', 'unit') }}">Unit Alat</a>.</p>
                        @else
                            <div class="unit-picks" id="{{ $fid }}" role="group" aria-label="{{ $f['label'] }}">
                                @foreach($allUnits as $typeName => $units)
                                    <fieldset>
                                        <legend>{{ $typeName }}</legend>
                                        @foreach($units as $u)
                                            <label class="unit-pick {{ $u->is_active ? '' : 'is-off' }}">
                                                <input type="checkbox" name="unit_ids[]" value="{{ $u->id }}" @checked(in_array($u->id, $checked, true)) @disabled(! $u->is_active && ! in_array($u->id, $checked, true))>
                                                <span>{{ $u->code }}</span>
                                            </label>
                                        @endforeach
                                    </fieldset>
                                @endforeach
                            </div>
                        @endif
                    @else
                        <input class="input {{ $ftype === 'number' ? 'num' : '' }} {{ $bag->has($f['name']) ? 'is-invalid' : '' }}" id="{{ $fid }}" name="{{ $f['name'] }}" value="{{ $value }}"
                               @if($ftype === 'number') inputmode="decimal" @endif placeholder="{{ $f['placeholder'] ?? '' }}" autocomplete="off" @if(empty($f['optional'])) required @endif>
                    @endif
                    @isset($f['help'])<span class="hint">{{ $f['help'] }}</span>@endisset
                </div>
            @endforeach

            <div class="field">
                <label class="field-label" for="{{ $modal }}-active">Status</label>
                <select class="select" id="{{ $modal }}-active" name="is_active">
                    <option value="1" @selected((string) $val($modal, 'is_active', (int) ($m?->is_active ?? 1)) === '1')>Aktif, muncul di pilihan</option>
                    <option value="0" @selected((string) $val($modal, 'is_active', (int) ($m?->is_active ?? 1)) === '0')>Nonaktif, disembunyikan dari pilihan</option>
                </select>
                @if($m && $used && isset($def['renamed']))<span class="hint">Mengganti nama juga mengganti data yang memakainya ({{ $def['usageText']($used) }}).</span>@endif
            </div>
        </form>
        <div class="modal-foot">
            <div class="foot-main">
                @if($m && ! $used)
                    <form method="post" action="{{ route('master.destroy', [$type, $m->id]) }}" data-loading>
                        @csrf @method('DELETE')
                        <button type="submit" class="btn btn-danger-soft btn-sm" data-submit data-loading-text="Menghapus…"><x-icon name="trash" :size="16" /><span>Hapus</span></button>
                    </form>
                @else
                    <span class="note">{{ $m ? 'Sudah dipakai: nonaktifkan bila tidak dipakai lagi.' : '' }}</span>
                @endif
                <div class="foot-actions">
                    <button type="button" class="btn btn-secondary" data-dialog-close>Batal</button>
                    <button type="submit" form="form-{{ $modal }}" class="btn btn-primary" data-submit data-loading-text="Menyimpan…"><x-icon name="check" :size="18" /><span>Simpan</span></button>
                </div>
            </div>
        </div>
    </dialog>
@endforeach
@endsection
