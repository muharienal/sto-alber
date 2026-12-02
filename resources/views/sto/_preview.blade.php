{{-- ============ Modal pratinjau impor ============ --}}
@php
    $newCount = collect($rows)->where('duplicate', false)->count();
    $dupCount = collect($rows)->where('duplicate', true)->count();
    $failed = $batch->failed ?? [];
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
            <p title="{{ $batch->original_name }}">{{ $batch->original_name }} · belum tersimpan</p>
        </div>
        <button type="button" class="icon-btn" data-confirm-toggle aria-label="Tutup dan batalkan impor"><x-icon name="x" :size="20" /></button>
    </div>

    <div class="modal-body">
        <div class="summary">
            <div><span class="chip-icon tone-dark"><x-icon name="layers" :size="20" /></span><div><strong>{{ count($rows) }}</strong><span>STO terbaca</span></div></div>
            <div><span class="chip-icon tone-green"><x-icon name="check-circle" :size="20" /></span><div><strong>{{ $newCount }}</strong><span>Akan disimpan</span></div></div>
            <div><span class="chip-icon {{ $dupCount ? 'tone-amber' : 'tone-gray' }}"><x-icon :name="$dupCount ? 'alert' : 'shield'" :size="20" /></span><div><strong>{{ $dupCount }}</strong><span>Duplikat (dilewati)</span></div></div>
            @if($needChoice)
                <div class="is-attn"><span class="chip-icon tone-amber"><x-icon name="edit" :size="20" /></span><div><strong>{{ $needChoice }}</strong><span>Kegiatan perlu dipilih</span></div></div>
            @endif
            @if($failCount)
                <div><span class="chip-icon tone-red"><x-icon name="file-alert" :size="20" /></span><div><strong>{{ $failCount }}</strong><span>Gagal dibaca</span></div></div>
            @endif
        </div>



        @if($failCount)
            <section class="failed-box" aria-labelledby="failed-title">
                <div class="failed-head">
                    <x-icon name="file-alert" :size="18" />
                    <div>
                        <strong id="failed-title">{{ $failCount }} STO gagal dibaca</strong>
                        <p>Tidak ikut tersimpan otomatis. Setelah klik Simpan, STO ini muncul di Master STO dengan tombol <b>Tambah manual</b> yang sudah terisi dari bagian yang terbaca.</p>
                    </div>
                </div>
                <ul class="failed-list">
                    @foreach($failed as $f)
                        <li>
                            <span class="sto-no">{{ $f['number'] }}</span>
                            <span class="fl-msg">{{ $f['message'] }}</span>
                            <a class="btn btn-ghost btn-sm" href="{{ route('sto.batch-pdf', $batch) }}#page={{ $f['source_page'] }}" target="_blank" rel="noopener"><x-icon name="external" :size="15" />Halaman {{ $f['source_page'] }}</a>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        @if(count($rows))
        @error('activity')
            <div class="alert alert-error" role="alert"><x-icon name="alert" :size="18" /><p>{{ $message }}</p></div>
        @enderror
        <div class="pv-choose {{ $needChoice ? '' : 'is-calm' }}" role="group" aria-label="Isi sekaligus">
            <x-icon name="info" :size="18" />
            <p>
                @if($needChoice)<strong>{{ $needChoice }} STO belum ada kegiatannya.</strong> Dokumen tidak memberi petunjuk yang jelas.@else Kegiatan sudah ditebak dari isi dokumen. @endif
                Cek kolom <b>Kegiatan</b> dan pilih <b>Kelompok alat</b>. Isi sekaligus untuk baris yang masih kosong:
            </p>
            <span class="pv-choose-btns">
                <select class="select input-sm" data-fill-select="activity" aria-label="Kegiatan untuk baris kosong">
                    <option value="">Kegiatan…</option>
                    @foreach($activityOptions as $name)<option value="{{ $name }}">{{ $name }}</option>@endforeach
                </select>
                <select class="select input-sm" data-fill-select="group" aria-label="Kelompok untuk baris kosong">
                    <option value="">Kelompok alat…</option>
                    @foreach($groupOptions as $g)<option value="{{ $g->id }}">{{ $g->label() }}</option>@endforeach
                </select>
                <button type="button" class="btn btn-secondary btn-sm" data-fill-empty>Isi yang kosong</button>
            </span>
            @if($groupOptions->isEmpty())
                <p class="pv-nogroup">Belum ada kelompok alat. Tambahkan di menu <a href="{{ route('master.show', 'kelompok') }}" target="_blank" rel="noopener">Kelompok Alat</a>, lalu muat ulang halaman ini.</p>
            @endif
        </div>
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
                                        <a href="{{ route('sto.batch-pdf', $batch) }}#page={{ $row['source_page'] }}" target="_blank" rel="noopener">Lihat PDF, halaman {{ $row['source_page'] }}</a>
                                        <span class="badge {{ $row['duplicate'] ? 'badge-amber' : 'badge-green' }}">{{ $row['trashed'] ?? false ? 'Ada di Sampah, dilewati' : ($row['duplicate'] ? 'Sudah ada, dilewati' : 'Baru') }}</span>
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
                                                Ditebak dari isi dokumen. Mohon dicek.
                                            @elseif(count($cands))
                                                Kemungkinan: {{ implode(' / ', $cands) }}. Pilih yang sesuai.
                                            @else
                                                Tidak ada petunjuk di dokumen. Pilih sendiri.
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
            <p class="note">Berlaku sampai {{ $batch->expires_at->format('d/m/Y H:i') }}.</p>
            <div class="foot-actions">
                <button type="button" class="btn btn-secondary" data-confirm-toggle>Batalkan</button>
                <form id="commit-form" method="post" action="{{ route('sto.commit', $batch) }}" data-loading>
                    @csrf
                    <button type="submit" class="btn btn-primary" data-submit data-loading-text="Menyimpan…" @disabled($newCount === 0 && $failCount === 0)>
                        <x-icon name="check" :size="18" /><span>{{ $newCount > 0 ? 'Simpan '.$newCount.' STO' : ($failCount ? 'Lanjut ke tambah manual' : 'Tidak ada STO baru') }}</span>
                    </button>
                </form>
            </div>
        </div>
        <div class="foot-confirm">
            <p><strong>Batalkan impor?</strong> Hasil bacaan dibuang dan PDF yang diunggah dihapus. Tidak ada STO yang tersimpan.</p>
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
