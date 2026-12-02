{{-- ============ Modal pratinjau impor ============ --}}
@php
    $newCount = collect($rows)->where('duplicate', false)->count();
    $dupCount = collect($rows)->where('duplicate', true)->count();
    $batches = $batches ?? collect([$batch]);
    $multi = $batches->count() > 1;
    $failed = $batches->flatMap(fn ($b) => collect($b->failed ?? [])->map(fn ($f) => $f + ['batch_id' => $b->id, 'file' => $b->original_name]))->all();
    $uploadErrors = (array) session('upload_errors', []);
    $fileCounts = collect($rows)->countBy('batch_id');
    $failCount = count($failed);
    $needChoice = collect($rows)->where('duplicate', false)->filter(fn ($r) => empty($r['activity']))->count();
    $place = function (?string $address) {
        $lines = array_values(array_filter(array_map('trim', preg_split('/\n/', (string) $address))));
        // Baris pertama = nama tempat; bila nama terpotong ke baris kedua (mis. "...PT PETROKIMIA" + "GRESIK"), gabungkan.
        $name = array_shift($lines) ?? '—';
        if ($lines && preg_match('/^[A-Z0-9 ,.&()\-]+$/', $lines[0]) && ! preg_match('/^(JL|JALAN)\b/i', $lines[0]) && mb_strlen($lines[0]) <= 25 && ! str_contains($lines[0], ',')) {
            $name .= ' '.array_shift($lines);
        }

        return [$name, implode(', ', $lines)];
    };

@endphp
<dialog class="modal" id="preview-modal" open autofocus data-autoopen data-persistent aria-labelledby="preview-title">
    <div class="modal-head">
        <span class="chip-icon tone-blue"><x-icon name="file" :size="20" /></span>
        <div class="titles">
            <h2 id="preview-title">Pratinjau Impor</h2>
            @if($multi)
                <p title="{{ $batches->pluck('original_name')->implode(', ') }}">{{ $batches->count() }} file · {{ count($rows) }} STO</p>
            @else
                <p title="{{ $batch->original_name }}">{{ $batch->original_name }}</p>
            @endif
        </div>
        <button type="button" class="icon-btn" data-confirm-toggle aria-label="Tutup dan batalkan impor"><x-icon name="x" :size="20" /></button>
    </div>

    <div class="modal-body">
        <div class="summary">
            <div><span class="chip-icon tone-green"><x-icon name="check-circle" :size="20" /></span><div><strong>{{ $newCount }}</strong><span>STO baru</span></div></div>
            @if($dupCount)
                <div><span class="chip-icon tone-gray"><x-icon name="shield" :size="20" /></span><div><strong>{{ $dupCount }}</strong><span>Sudah ada, dilewati</span></div></div>
            @endif
            @if($needChoice)
                <div class="is-attn"><span class="chip-icon tone-amber"><x-icon name="edit" :size="20" /></span><div><strong>{{ $needChoice }}</strong><span>Kegiatan belum dipilih</span></div></div>
            @endif
            @if($failCount)
                <div><span class="chip-icon tone-red"><x-icon name="file-alert" :size="20" /></span><div><strong>{{ $failCount }}</strong><span>Gagal dibaca</span></div></div>
            @endif
        </div>

        @if($uploadErrors)
            <div class="alert alert-warn" role="status"><x-icon name="alert" :size="18" /><div>@foreach($uploadErrors as $e)<p>{{ $e }}</p>@endforeach</div></div>
        @endif

        @if(count($rows) && $newCount === 0)
            <div class="alert alert-info" role="status"><x-icon name="info" :size="18" /><p>Semua STO {{ $multi ? 'di file yang diunggah' : 'di file ini' }} sudah ada di sistem. Tidak ada yang perlu disimpan.</p></div>
        @endif

        @if($failCount)
            <section class="failed-box" aria-labelledby="failed-title">
                <div class="failed-head">
                    <x-icon name="file-alert" :size="18" />
                    <div>
                        <strong id="failed-title">{{ $failCount }} STO gagal dibaca</strong>
                        <p>Tidak ikut tersimpan. Nanti bisa ditambah manual dari Master STO.</p>
                    </div>
                </div>
                <ul class="failed-list">
                    @foreach($failed as $f)
                        <li>
                            <span class="sto-no">{{ $f['number'] }}</span>
                            <span class="fl-msg">{{ $f['message'] }}@if($multi)<small class="muted"> · {{ $f['file'] }}</small>@endif</span>
                            <a class="btn btn-ghost btn-sm" href="{{ route('sto.batch-pdf', $f['batch_id']) }}#page={{ $f['source_page'] }}" target="_blank" rel="noopener"><x-icon name="external" :size="15" />Halaman {{ $f['source_page'] }}</a>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        @if(count($rows))
        @error('activity')
            <div class="alert alert-error" role="alert"><x-icon name="alert" :size="18" /><p>{{ $message }}</p></div>
        @enderror
        @if($newCount)
        <div class="pv-choose {{ $needChoice ? '' : 'is-calm' }}" role="group" aria-label="Isi sekaligus">
            <p>Isi sekaligus yang masih kosong:</p>
            <span class="pv-choose-btns">
                <select class="select input-sm" data-fill-select="activity" aria-label="Kegiatan untuk baris kosong">
                    <option value="">Kegiatan…</option>
                    @foreach($activityOptions as $name)<option value="{{ $name }}">{{ $name }}</option>@endforeach
                </select>
                <select class="select input-sm" data-fill-select="group" aria-label="Kelompok untuk baris kosong">
                    <option value="">Kelompok alat…</option>
                    @foreach($groupOptions as $g)<option value="{{ $g->id }}">{{ $g->label() }}</option>@endforeach
                </select>
                <button type="button" class="btn btn-secondary btn-sm" data-fill-empty>Isi</button>
            </span>
            @if($groupOptions->isEmpty())
                <p class="pv-nogroup">Belum ada kelompok alat. Buat di menu <a href="{{ route('master.show', 'kelompok') }}" target="_blank" rel="noopener">Kelompok Alat</a>.</p>
            @endif
        </div>
        @endif
        <div class="table-card">
            <div class="table-scroll" tabindex="0" role="region" aria-label="Hasil bacaan PDF">
                <table class="data-table compact stack-table pv-table">
                    <thead>
                        <tr>
                            <th scope="col">No</th>
                            <th scope="col">STO</th>
                            <th scope="col">Kegiatan &amp; kelompok</th>
                            <th scope="col">Asal → Tujuan</th>
                            <th scope="col">Barang</th>
                            <th scope="col" class="ta-r">Total (Rp)</th>
                            <th scope="col">Keterangan PO</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($rows as $row)
                            @if($multi && ($loop->first || $rows[$loop->index - 1]['batch_id'] !== $row['batch_id']))
                                <tr class="pv-file-row"><th colspan="7" scope="colgroup"><x-icon name="file" :size="16" /> {{ $row['file'] }} <span class="muted">· {{ $fileCounts[$row['batch_id']] }} STO</span></th></tr>
                            @endif
                            @php
                                [$fromName, $fromAddr] = $place($row['origin']);
                                [$toName, $toAddr] = $place($row['destination']);
                                $chosen = (string) old('activity.'.$row['number'], $row['activity'] ?? '');
                                $info = array_filter([
                                    'Moda' => $row['mode'] ?? null,
                                    'Referensi' => $row['reference'] ?? null,
                                    'Kondisi' => $row['delivery_terms'] ?? null,
                                    'Pemilik' => $row['owner'] ?? null,
                                    'Batas tiba' => isset($row['arrive_by']) ? $date($row['arrive_by']) : null,
                                    'Batas ambil' => isset($row['pickup_by']) ? $date($row['pickup_by']) : null,
                                ]);
                            @endphp
                            <tr class="{{ $row['duplicate'] ? 'is-dup' : '' }} {{ ! $row['duplicate'] && ! $chosen ? 'is-attn' : '' }}">
                                <td data-label="No" class="col-no num">{{ $loop->iteration }}</td>
                                <td data-label="STO">
                                    <div class="pv-sto">
                                        <span class="sto-no">{{ $row['number'] }}</span>
                                        <span>Tanggal <b class="num">{{ $date($row['document_date']) }}</b></span>
                                        <a href="{{ route('sto.batch-pdf', $row['batch_id'] ?? $batch->id) }}#page={{ $row['source_page'] }}" target="_blank" rel="noopener">Lihat PDF, halaman {{ $row['source_page'] }}</a>
                                        <span class="badge {{ $row['duplicate'] ? 'badge-gray' : 'badge-green' }}">{{ $row['duplicate'] ? ($row['dup_reason'] ?? 'Sudah ada, dilewati') : 'Baru' }}</span>
                                        @foreach($row['notes'] as $note)<p class="notes">{{ $note }}</p>@endforeach
                                    </div>
                                </td>
                                <td data-label="Kegiatan & kelompok">
                                    @if($row['duplicate'])
                                        @if($row['activity'])<span class="badge badge-{{ \App\Support\Format::activityTone($row['activity']) }}">{{ $row['activity'] }}</span>@else<span class="muted">—</span>@endif
                                    @else
                                        @php
                                            $cands = $row['activity_candidates'] ?? [];
                                            $list = $activityOptions;
                                            if ($chosen && ! in_array($chosen, $list, true)) { $list[] = $chosen; }
                                            $chosenGroup = (string) old('group.'.$row['number'], '');
                                        @endphp
                                        <select class="select pv-activity {{ $chosen ? '' : 'is-empty' }}" name="activity[{{ $row['number'] }}]" form="commit-form" aria-label="Kegiatan STO {{ $row['number'] }}" required>
                                            <option value="" @selected(! $chosen)>Pilih kegiatan…</option>
                                            @foreach($list as $name)<option value="{{ $name }}" @selected($chosen === $name)>{{ $name }}</option>@endforeach
                                        </select>
                                        <small class="pv-hint {{ $row['activity'] ? 'is-warn' : '' }}">
                                            @if($row['activity'])
                                                {{ ! empty($row['reference']) ? 'Dari Referensi, cek lagi' : 'Ditebak dari dokumen, cek lagi' }}
                                            @elseif(count($cands))
                                                Mungkin: {{ implode(' / ', $cands) }}
                                            @else
                                                {{ empty($row['reference']) ? 'Referensi kosong, pilih sendiri' : 'Referensi tidak cocok, pilih sendiri' }}
                                            @endif
                                        </small>
                                        <select class="select pv-group" name="group[{{ $row['number'] }}]" form="commit-form" aria-label="Kelompok alat STO {{ $row['number'] }}">
                                            <option value="">Kelompok alat…</option>
                                            @foreach($groupOptions as $g)<option value="{{ $g->id }}" @selected($chosenGroup === (string) $g->id)>{{ $g->label() }}</option>@endforeach
                                        </select>
                                    @endif
                                </td>
                                <td data-label="Asal → Tujuan">
                                    <div class="pv-route">
                                        <div><small>Asal</small><strong>{{ $fromName }}</strong>@if($fromAddr)<span>{{ $fromAddr }}</span>@endif</div>
                                        <div><small>Tujuan</small><strong>{{ $toName }}</strong>@if($toAddr)<span>{{ $toAddr }}</span>@endif</div>
                                    </div>
                                </td>
                                <td data-label="Barang">
                                    <div class="line-items">
                                        @foreach($row['items'] as $item)
                                            <div class="li">
                                                <strong>{{ $item['name'] }}</strong>
                                                <span><b>{{ $qty($item['quantity']) }} {{ $item['unit'] }}</b> × Rp {{ $rupiah($item['rate']) }} = Rp {{ $rupiah($item['amount']) }}</span>
                                            </div>
                                        @endforeach
                                    </div>
                                </td>
                                <td data-label="Total (Rp)" class="total ta-r">{{ $rupiah($row['total']) }}</td>
                                <td data-label="Keterangan PO">
                                    <div class="pv-info">
                                        @if($info)
                                            <dl>@foreach($info as $label => $value)<div><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>@endforeach</dl>
                                        @endif
                                        @if(! empty($row['po_note']))
                                            <details><summary>Note PO STO</summary><p>{!! nl2br(e($row['po_note'])) !!}</p></details>
                                        @endif
                                        @if(! $info && empty($row['po_note']))<span class="muted">—</span>@endif
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
        @endif
    </div>

    <div class="modal-foot">
        <div class="foot-main">
            @if($newCount === 0 && $failCount === 0)
                <span></span>
                <div class="foot-actions">
                    <form method="post" action="{{ route('sto.cancel', $batch) }}" data-loading>
                        @csrf @method('DELETE')
                        <button type="submit" class="btn btn-primary" data-submit data-loading-text="Menutup…"><span>Tutup</span></button>
                    </form>
                </div>
            @else
                <p class="note">Belum tersimpan.</p>
                <div class="foot-actions">
                    <button type="button" class="btn btn-secondary" data-confirm-toggle>Batalkan</button>
                    <form id="commit-form" method="post" action="{{ route('sto.commit', $batch) }}" data-loading>
                        @csrf
                        <button type="submit" class="btn btn-primary" data-submit data-loading-text="Menyimpan…">
                            <x-icon name="check" :size="18" /><span>{{ $newCount > 0 ? 'Simpan '.$newCount.' STO' : 'Lanjut ke tambah manual' }}</span>
                        </button>
                    </form>
                </div>
            @endif
        </div>
        <div class="foot-confirm">
            <p><strong>Batalkan impor?</strong> Tidak ada STO yang disimpan.</p>
            <div class="foot-actions">
                <button type="button" class="btn btn-secondary" data-confirm-toggle>Kembali</button>
                <form id="cancel-form" method="post" action="{{ route('sto.cancel', $batch) }}" data-loading>
                    @csrf @method('DELETE')
                    <button type="submit" class="btn btn-danger" data-submit data-loading-text="Membatalkan…"><span>Ya, batalkan</span></button>
                </form>
            </div>
        </div>
    </div>
</dialog>
