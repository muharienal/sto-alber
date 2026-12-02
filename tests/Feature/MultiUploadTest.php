<?php

namespace Tests\Feature;

use App\Models\ImportBatch;
use App\Models\Sto;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Unggah beberapa PDF sekaligus: tiap file tetap terpisah, tidak tercampur. */
class MultiUploadTest extends TestCase
{
    use RefreshDatabase;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = __DIR__.'/../Fixtures/';
        foreach (['STO-2026-foxit.pdf', 'STO-2026-tanpa-kegiatan.pdf'] as $f) {
            if (! is_file($this->dir.$f)) {
                $this->markTestSkipped("Contoh PDF $f tidak tersedia.");
            }
        }
        Storage::fake('local');
        $this->actingAs(User::create(['name' => 'Admin', 'username' => 'admin', 'password' => 'rahasia', 'role' => 'admin', 'is_active' => true]));
    }

    private function file(string $name, string $as = null, string $extra = ''): UploadedFile
    {
        $path = $this->dir.$name;
        if ($extra !== '') {
            $tmp = tempnam(sys_get_temp_dir(), 'sto').'.pdf';
            file_put_contents($tmp, file_get_contents($path).$extra);
            $path = $tmp;
        }

        return new UploadedFile($path, $as ?? $name, 'application/pdf', null, true);
    }

    public function test_each_file_gets_its_own_batch_and_saved_stos_keep_their_source(): void
    {
        $this->post('/sto/upload', ['pdf' => [
            $this->file('STO-2026-foxit.pdf', 'A.pdf'),
            $this->file('STO-2026-tanpa-kegiatan.pdf', 'B.pdf'),
        ]])->assertRedirect();

        $batches = ImportBatch::orderBy('id')->get();
        $this->assertCount(2, $batches);
        $this->assertNotNull($batches[0]->group_key);
        $this->assertSame($batches[0]->group_key, $batches[1]->group_key);
        $this->assertSame(['A.pdf', 'B.pdf'], $batches->pluck('original_name')->all());
        $this->assertNotSame($batches[0]->path, $batches[1]->path);

        $page = $this->get(route('sto.preview', $batches[0]))->assertOk()
            ->assertSee('2 file')
            ->assertSee(route('sto.batch-pdf', $batches[0]->id), false)
            ->assertSee(route('sto.batch-pdf', $batches[1]->id), false);
        $page->assertSeeInOrder(['A.pdf', 'B.pdf']);

        // Isi kegiatan untuk semua STO yang belum ditebak, lalu simpan.
        $numbers = $batches->flatMap(fn ($b) => array_column($b->payload, 'number'));
        $activity = $numbers->mapWithKeys(fn ($n) => [$n => 'Pengeluaran'])->all();
        $this->post(route('sto.commit', $batches[0]), ['activity' => $activity])->assertRedirect(route('sto.index'));

        foreach ($batches as $b) {
            foreach (array_column($b->payload, 'number') as $n) {
                $this->assertSame($b->id, Sto::where('number', $n)->value('import_batch_id'), "STO $n harus dari {$b->original_name}");
            }
        }
        $this->assertSame(0, ImportBatch::where('status', 'preview')->count());
    }

    public function test_same_sto_in_two_files_is_saved_once_and_identical_files_are_skipped(): void
    {
        $this->post('/sto/upload', ['pdf' => [
            $this->file('STO-2026-foxit.pdf', 'A.pdf'),
            $this->file('STO-2026-foxit.pdf', 'A-salinan.pdf'),
            $this->file('STO-2026-foxit.pdf', 'A-revisi.pdf', "\n%rev\n"),
        ]])->assertRedirect()->assertSessionHas('upload_errors');

        $this->assertCount(2, ImportBatch::all());
        [$a, $rev] = ImportBatch::orderBy('id')->get()->all();
        $count = count($a->payload);

        $this->get(route('sto.preview', $a))->assertOk()
            ->assertSee('A-salinan.pdf: sama persis dengan A.pdf, dilewati.')
            ->assertSee('Sama dengan A.pdf, dilewati');

        $this->post(route('sto.commit', $a))->assertRedirect(route('sto.index'));
        $this->assertSame($count, Sto::count());
        $this->assertSame([$a->id], Sto::pluck('import_batch_id')->unique()->values()->all());
    }

    public function test_cancel_removes_every_file_and_new_upload_replaces_old_preview(): void
    {
        $this->post('/sto/upload', ['pdf' => [$this->file('STO-2026-foxit.pdf'), $this->file('STO-2026-tanpa-kegiatan.pdf')]]);
        $old = ImportBatch::orderBy('id')->get();

        // Unggahan baru membuang pratinjau lama agar tidak tercampur.
        $this->post('/sto/upload', ['pdf' => [$this->file('STO-2026-foxit.pdf')]])->assertRedirect();
        $this->assertSame(0, ImportBatch::whereIn('id', $old->pluck('id'))->count());
        foreach ($old as $b) {
            Storage::disk('local')->assertMissing($b->path);
        }

        $this->post('/sto/upload', ['pdf' => [$this->file('STO-2026-foxit.pdf'), $this->file('STO-2026-tanpa-kegiatan.pdf')]]);
        $now = ImportBatch::orderBy('id')->get();
        $this->assertCount(2, $now);
        $this->delete(route('sto.cancel', $now[1]))->assertRedirect();
        $this->assertSame(0, ImportBatch::count());
        $this->assertSame(0, Sto::count());
    }

    public function test_non_pdf_in_selection_is_rejected(): void
    {
        $this->post('/sto/upload', ['pdf' => [
            $this->file('STO-2026-foxit.pdf'),
            UploadedFile::fake()->create('foto.jpg', 10, 'image/jpeg'),
        ]])->assertSessionHasErrors('pdf.1');
        $this->assertSame(0, ImportBatch::count());
    }
}
