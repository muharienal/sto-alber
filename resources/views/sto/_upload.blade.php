{{-- Jendela unggah PDF STO. Terbuka otomatis bila ada error unggah atau ?unggah=1. --}}
@php
    $pdfErrors = array_merge($errors->get('pdf'), $errors->get('pdf.*') ? array_merge(...array_values($errors->get('pdf.*'))) : []);
    $openUpload = $pdfErrors || request()->boolean('unggah');
@endphp
<dialog class="modal modal-sm" id="upload-pdf" aria-labelledby="upload-title" @if($openUpload) data-autoopen @endif>
    <div class="modal-head">
        <span class="chip-icon tone-yellow"><x-icon name="upload" :size="20" /></span>
        <div class="titles">
            <h2 id="upload-title">Unggah PDF STO</h2>
            <p>Boleh pilih beberapa file sekaligus.</p>
        </div>
        <button type="button" class="icon-btn" data-dialog-close aria-label="Tutup"><x-icon name="x" :size="20" /></button>
    </div>
    <form class="modal-body upload-body" method="post" action="{{ route('sto.upload') }}" enctype="multipart/form-data" data-loading data-upload-form>
        @csrf
        @if($pdfErrors)
            <div class="alert alert-error" role="alert">
                <x-icon name="alert" :size="18" />
                <ul>@foreach($pdfErrors as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif
        <label class="dropzone" data-dropzone for="pdf">
            <input class="sr-only" type="file" id="pdf" name="pdf[]" accept="application/pdf,.pdf" multiple required aria-label="Pilih PDF STO">
            <span class="dz-icon"><x-icon name="upload" :size="28" /></span>
            <span class="dz-title" data-dz-title>Pilih PDF STO</span>
            <span class="dz-hint" data-dz-hint>Maks. 20 file, masing-masing 10 MB</span>
            <span class="btn btn-secondary btn-sm dz-btn">Pilih file atau seret ke sini</span>
        </label>
        <button type="submit" class="btn btn-primary btn-lg btn-block" data-submit data-loading-text="Membaca PDF…">
            <x-icon name="eye" :size="18" /><span>Baca PDF</span>
        </button>
        <p class="upload-note">Belum ada yang tersimpan sampai Anda menekan Simpan di pratinjau.</p>
    </form>
</dialog>
