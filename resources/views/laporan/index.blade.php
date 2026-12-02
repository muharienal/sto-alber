@extends('layouts.app')
@section('title', 'Laporan Bulanan')

@section('content')
@php
    use App\Support\Format;
    $rp = fn ($v) => Format::rupiah($v);
    $prev = $month->copy()->subMonth()->format('Y-m');
    $next = $month->copy()->addMonth()->format('Y-m');
    $q = fn (array $extra) => array_filter(['bulan' => $monthKey, 'jenis' => $type] + $extra);
@endphp

<div class="page-head">
    <div>
        <span class="eyebrow">PO STO per kelompok alat</span>
        <h1>Laporan {{ $month->translatedFormat('F Y') }}</h1>
        <p class="lead">Pengganti sheet bulanan di spreadsheet POSTO. STO menurut tanggal dokumen.</p>
    </div>
    <div class="head-actions no-print">
        <a class="btn btn-secondary" href="{{ route('laporan.export', $q([])) }}"><x-icon name="download" :size="16" />Unduh Excel</a>
        <button type="button" class="btn btn-secondary" data-print><x-icon name="file" :size="16" />Cetak / PDF</button>
    </div>
</div>

<form class="period-bar no-print" method="get" action="{{ route('laporan') }}" aria-label="Pilih bulan">
    <span class="period-chips">
        <a class="chip" href="{{ route('laporan', $q(['bulan' => $prev])) }}" aria-label="Bulan sebelumnya">‹ {{ $month->copy()->subMonth()->translatedFormat('M Y') }}</a>
        <a class="chip {{ $monthKey === now()->format('Y-m') ? 'is-on' : '' }}" href="{{ route('laporan', $q(['bulan' => now()->format('Y-m')])) }}">Bulan ini</a>
        <a class="chip" href="{{ route('laporan', $q(['bulan' => $next])) }}" aria-label="Bulan berikutnya">{{ $month->copy()->addMonth()->translatedFormat('M Y') }} ›</a>
    </span>
    <label class="period">
        <span>Bulan</span>
        <input class="input" type="month" name="bulan" value="{{ $monthKey }}" aria-label="Bulan laporan">
    </label>
    <select class="select" name="jenis" aria-label="Jenis alat">
        <option value="">Semua jenis alat</option>
        @foreach($types as $t)<option value="{{ $t }}" @selected($type === $t)>{{ $t }}</option>@endforeach
    </select>
    <button type="submit" class="btn btn-secondary"><x-icon name="calendar" :size="16" />Tampilkan</button>
</form>

<div class="rekap-sum lap-sum">
    <div><span>STO</span><strong>{{ $rp($total['count']) }}</strong></div>
    <div><span>Tonase</span><strong>{{ Format::ton($total['ton']) }} <small>TON</small></strong></div>
    <div><span>Biaya</span><strong><small>Rp</small> {{ $rp($total['amount']) }}</strong></div>
    <div><span>Laba @if($total['hppMissing'])<em>({{ $total['hppMissing'] }} STO belum ada HPP)</em>@endif</span><strong><small>Rp</small> {{ $rp($total['profit']) }}</strong></div>
    <div><span>Finish (SOJ terisi)</span><strong>{{ $total['finished'] }}<small> / {{ $total['count'] }}</small></strong></div>
</div>

@if($total['count'] === 0)
    <section class="card">
        <div class="empty">
            <span class="chip-icon"><x-icon name="inbox" :size="26" /></span>
            <h3>Tidak ada STO di {{ $month->translatedFormat('F Y') }}</h3>
            <p>Pilih bulan lain di atas.</p>
        </div>
    </section>
@else
    @if($byType->count() > 1)
        <section class="card lap-types" aria-label="Ringkasan per jenis alat">
            <table class="data-table rekap-table">
                <thead><tr><th scope="col">Jenis alat</th><th scope="col" class="ta-r">STO</th><th scope="col" class="ta-r">Tonase</th><th scope="col" class="ta-r">Biaya (Rp)</th><th scope="col" class="ta-r">HPP (Rp)</th><th scope="col" class="ta-r">Laba (Rp)</th><th scope="col" class="ta-r">Finish</th></tr></thead>
                <tbody>
                    @foreach($byType as $t)
                        <tr><th scope="row">{{ $t['type'] }}</th><td class="num ta-r">{{ $t['count'] }}</td><td class="num ta-r">{{ Format::ton($t['ton']) }}</td><td class="num ta-r">{{ $rp($t['amount']) }}</td><td class="num ta-r">{{ $rp($t['hpp']) }}</td><td class="num ta-r">{{ $rp($t['profit']) }}</td><td class="num ta-r">{{ $t['finished'] }}/{{ $t['count'] }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        </section>
    @endif

    @foreach($blocks as $b)
        <section class="card lap-block" aria-labelledby="blk-{{ $loop->index }}">
            <div class="lap-head">
                <span class="lap-no">*{{ $loop->iteration }}</span>
                <div class="lap-title">
                    <h2 id="blk-{{ $loop->index }}">PO STO {{ $b['group'] ? mb_strtoupper($b['group']->type) : '' }} <span>{{ $b['group'] ? $b['group']->area : 'Belum dikelompokkan' }}</span></h2>
                    <p>
                        @if($b['group']?->units)Unit {{ $b['group']->units }} · @endif
                        @if($b['group']?->note){{ $b['group']->note }} · @endif
                        {{ $b['sum']['count'] }} STO · finish {{ $b['sum']['finished'] }}/{{ $b['sum']['count'] }}
                        @if(! $b['group']) · <a class="no-print" href="{{ route('sto.index', ['mode' => 'isi', 'kelompok' => 'none', 'dari' => $month->toDateString(), 'sampai' => $month->copy()->endOfMonth()->toDateString()]) }}">pilihkan kelompoknya</a>@endif
                    </p>
                </div>
                <dl class="lap-totals">
                    <div><dt>Tonase</dt><dd>{{ Format::ton($b['sum']['ton']) }}</dd></div>
                    <div><dt>Biaya</dt><dd>Rp {{ $rp($b['sum']['amount']) }}</dd></div>
                    <div><dt>Laba</dt><dd>Rp {{ $rp($b['sum']['profit']) }}</dd></div>
                </dl>
            </div>
            <div class="table-scroll" tabindex="0" role="region" aria-label="STO {{ $b['label'] }}">
                <table class="data-table lap-table">
                    <thead>
                        <tr>
                            <th scope="col">No</th><th scope="col">PO STO</th><th scope="col">Material</th><th scope="col">Dari / Muat</th><th scope="col">Ke / Bongkar</th>
                            <th scope="col" class="ta-r">Tonase</th><th scope="col" class="ta-r">Biaya (Rp)</th><th scope="col">Kegiatan</th><th scope="col">Status (finish)</th>
                            <th scope="col" class="ta-r">HPP (Rp)</th><th scope="col" class="ta-r">Laba (Rp)</th>
                        </tr>
                    </thead>
                    @foreach($b['stos'] as $sto)
                        @php $items = $sto->items->values(); $span = max(1, $items->count()); @endphp
                        <tbody class="group">
                            @for($i = 0; $i < $span; $i++)
                                @php $item = $items[$i] ?? null; @endphp
                                <tr>
                                    @if($i === 0)
                                        <td rowspan="{{ $span }}" class="num">{{ $loop->iteration }}</td>
                                        <td rowspan="{{ $span }}"><a class="sto-no" href="{{ route('sto.index', ['open' => $sto->id]) }}">{{ $sto->number }}</a><small class="muted d-block">{{ $sto->document_date->format('d/m/Y') }}</small></td>
                                    @endif
                                    <td>{{ $item?->name ?? '—' }}</td>
                                    @if($i === 0)
                                        <td rowspan="{{ $span }}" title="{{ $sto->origin }}">{{ Format::place($sto->origin) }}</td>
                                        <td rowspan="{{ $span }}" title="{{ $sto->destination }}">{{ Format::place($sto->destination) }}</td>
                                    @endif
                                    <td class="num ta-r">@if($item){{ Format::qty($item->quantity) }}@if(strtoupper($item->unit) !== 'TON') <small>{{ $item->unit }}</small>@endif @endif</td>
                                    <td class="num ta-r">{{ $item ? $rp($item->amount) : '' }}</td>
                                    @if($i === 0)
                                        <td rowspan="{{ $span }}">{{ $sto->activity }}</td>
                                        <td rowspan="{{ $span }}">@if(filled($sto->soj)){{ $sto->soj }}@else<span class="badge badge-amber">Belum</span>@endif</td>
                                        <td rowspan="{{ $span }}" class="num ta-r">{{ $sto->hpp !== null ? $rp($sto->hpp) : '—' }}</td>
                                        <td rowspan="{{ $span }}" class="num ta-r {{ $sto->hpp !== null && $sto->profit() < 0 ? 'neg' : '' }}">{{ $sto->hpp !== null ? $rp($sto->profit()) : '—' }}</td>
                                    @endif
                                </tr>
                            @endfor
                        </tbody>
                    @endforeach
                    <tfoot>
                        <tr>
                            <th scope="row" colspan="5">Total</th>
                            <td class="num ta-r">{{ Format::ton($b['sum']['ton']) }}</td>
                            <td class="num ta-r">{{ $rp($b['sum']['amount']) }}</td>
                            <td colspan="2"></td>
                            <td class="num ta-r">{{ $rp($b['sum']['hpp']) }}</td>
                            <td class="num ta-r">{{ $rp($b['sum']['profit']) }}</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </section>
    @endforeach
    <p class="hint">Tonase dihitung dari satuan yang punya faktor ton di menu <a href="{{ route('master.show', 'satuan') }}">Satuan</a> ({{ \App\Support\Tonnage::countedText() }}). Laba hanya dari STO yang HPP-nya sudah diisi. Isi HPP dan kelompok lewat <a href="{{ route('sto.index', ['mode' => 'isi', 'dari' => $month->toDateString(), 'sampai' => $month->copy()->endOfMonth()->toDateString()]) }}">Lengkapi cepat</a>.</p>
@endif
@endsection
