{{--
    STO yang gagal dibaca dari PDF dan belum ditambahkan manual (milik pengguna yang sedang masuk).
    Tombol "Tambah manual" membuka form tambah yang sudah terisi dari bagian yang terbaca.
    Parameter: $failedRows (koleksi ['batch' => ImportBatch, 'row' => array])
--}}
@php $failCount = $failedRows->count(); @endphp
{{-- Ringkas di halaman: satu baris pemberitahuan. Daftarnya dibuka di popup agar halaman tidak penuh. --}}
<div class="failed-bar" role="status">
    <span class="chip-icon tone-red"><x-icon name="file-alert" :size="18" /></span>
    <p><strong>{{ $failCount }} STO belum tersimpan</strong> <span>karena PDF-nya tidak terbaca lengkap. Tambahkan manual dari daftar.</span></p>
    <button type="button" class="btn btn-secondary btn-sm" data-dialog-open="failed-modal">Lihat daftar<span class="btn-count">{{ $failCount }}</span></button>
</div>

<dialog class="modal modal-md" id="failed-modal" aria-labelledby="failed-panel-title">
    <div class="modal-head">
        <span class="chip-icon tone-red"><x-icon name="file-alert" :size="20" /></span>
        <div class="titles">
            <h2 id="failed-panel-title">{{ $failCount }} STO belum tersimpan</h2>
            <p>Klik <b>Tambah manual</b>: form terbuka dengan bagian yang sudah terbaca. Lengkapi sisanya sambil melihat halaman PDF.</p>
        </div>
        <button type="button" class="icon-btn" data-dialog-close aria-label="Tutup"><x-icon name="x" :size="20" /></button>
    </div>
    <div class="modal-body failed-body">
    @foreach($failedRows->groupBy(fn ($f) => $f['batch']->id) as $group)
        @php $batch = $group->first()['batch']; @endphp
        <div class="failed-group">
            <div class="failed-group-head">
                <span><x-icon name="file" :size="15" /> {{ $batch->original_name }} · diimpor {{ $batch->updated_at->format('d/m/Y H:i') }}</span>
                <form method="post" action="{{ route('sto.failed.dismiss', $batch) }}">@csrf<button type="submit" class="btn btn-ghost btn-sm" title="Hapus daftar gagal dari PDF ini tanpa menambahkannya">Abaikan semua dari PDF ini</button></form>
            </div>
            <ul class="failed-list">
                @foreach($group as $f)
                    @php
                        $row = $f['row'];
                        $prefill = [
                            'number' => $row['number'],
                            'document_date' => $row['document_date'] ?? '',
                            'activity' => $row['activity'] ?? '',
                            'origin' => $row['origin'] ?? '',
                            'destination' => $row['destination'] ?? '',
                            'items' => array_map(fn ($i) => [
                                'name' => $i['name'] ?? '',
                                'quantity' => isset($i['quantity']) && $i['quantity'] !== '' ? rtrim(rtrim($i['quantity'], '0'), '.') : '',
                                'unit' => $i['unit'] ?? 'TON',
                                'rate' => isset($i['rate']) && $i['rate'] !== '' ? rtrim(rtrim($i['rate'], '0'), '.') : '',
                            ], $row['items'] ?? []),
                            'import_batch_id' => $batch->id,
                            'source_page' => $row['source_page'],
                            'source' => $batch->original_name.' · halaman '.$row['source_page'],
                            'pdf' => route('sto.batch-pdf', $batch).'#page='.$row['source_page'],
                            'message' => $row['message'] ?? '',
                        ];
                    @endphp
                    <li>
                        <span class="sto-no">{{ $row['number'] }}</span>
                        <span class="fl-msg">{{ trim(preg_replace('/Kegiatan \(bongkar\/muat\) tidak ditemukan\.\s*/', '', $row['message'] ?? '')) ?: 'Sebagian data tidak terbaca.' }}</span>
                        <span class="fl-actions">
                            <a class="btn btn-ghost btn-sm" href="{{ $prefill['pdf'] }}" target="_blank" rel="noopener"><x-icon name="external" :size="15" />Halaman {{ $row['source_page'] }}</a>
                            <button type="button" class="btn btn-secondary btn-sm" data-dialog-open="create-sto" data-prefill="{{ json_encode($prefill, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}"><x-icon name="plus" :size="15" />Tambah manual</button>
                        </span>
                    </li>
                @endforeach
            </ul>
        </div>
    @endforeach
    </div>
    <div class="modal-foot">
        <p class="note">STO yang sudah ditambahkan otomatis hilang dari daftar ini.</p>
        <div class="foot-actions"><button type="button" class="btn btn-secondary" data-dialog-close>Tutup</button></div>
    </div>
</dialog>
