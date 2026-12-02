<?php

namespace Tests\Feature;

use App\Models\ImportBatch;
use App\Models\Sto;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Impor STO format 2026: tanpa kalimat "Mohon dibongkar/dimuat", teks per kata (Foxit). */
class ImportNewFormatTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::create(['name' => 'Admin', 'username' => 'admin', 'password' => 'rahasia', 'role' => 'admin', 'is_active' => true]);
    }

    private function upload(string $fixture): ImportBatch
    {
        $path = __DIR__.'/../Fixtures/'.$fixture;
        if (! is_file($path)) {
            $this->markTestSkipped("Contoh PDF $fixture tidak tersedia.");
        }
        Storage::fake('local');
        $this->post('/sto/upload', ['pdf' => new UploadedFile($path, $fixture, 'application/pdf', null, true)])->assertRedirect();

        return ImportBatch::latest('id')->firstOrFail();
    }

    public function test_foxit_pdf_is_read_completely_with_activity_from_note(): void
    {
        $this->actingAs($this->admin());
        $batch = $this->upload('STO-2026-foxit.pdf');
        $this->assertSame([], $batch->failed);

        $this->get(route('sto.preview', $batch))->assertOk()
            ->assertSee('5120391918')
            ->assertSee('NPK 15-10-12 SUB @50KG')
            ->assertSee('PLANT GUDANG LINI 1 PELAYANAN, PT PETROKIMIA GRESIK')
            ->assertSee('<option value="Pemindahan" selected>', false)
            ->assertSee('Dari Referensi, cek lagi')
            ->assertSee('PEMINDAHAN')
            ->assertDontSee('STO gagal dibaca');

        $this->post(route('sto.commit', $batch))->assertRedirect(route('sto.index'));
        $sto = Sto::where('number', '5120391918')->firstOrFail();
        $this->assertSame('Pemindahan', $sto->activity);
        $this->assertSame('Truck', $sto->mode);
        $this->assertSame('PEMINDAHAN', $sto->reference);
        $this->assertSame('2026-10-31', $sto->arrive_by->toDateString());
        $this->assertStringContainsString('BONGKAR DI GUDANG PANTONG PHONSKA I', $sto->po_note);
        $this->assertSame('690.000', $sto->items->first()->quantity);
        $this->assertStringContainsString('kegiatan Pemindahan ditebak dari dokumen', $sto->activities()->first()->note);

        $this->get(route('sto.panel', $sto))->assertSee('Keterangan PO')->assertSee('AGREEMENT 4000001395');
    }

    public function test_pdf_without_activity_requires_a_choice_before_saving(): void
    {
        $this->actingAs($this->admin());
        $batch = $this->upload('STO-2026-tanpa-kegiatan.pdf');

        $this->get(route('sto.preview', $batch))->assertOk()
            ->assertSee('Kegiatan belum dipilih')
            ->assertSee('Referensi kosong, pilih sendiri')
            ->assertSee('14.857,6 TON', false);

        $this->post(route('sto.commit', $batch))
            ->assertRedirect(route('sto.preview', $batch))
            ->assertSessionHasErrors(['activity' => 'Pilih kegiatan untuk STO 5120394729.']);
        $this->assertDatabaseCount('stos', 0);
        $this->get(route('sto.preview', $batch))->assertSee('Pilih kegiatan untuk STO 5120394729.');

        $this->post(route('sto.commit', $batch), ['activity' => ['5120394729' => 'Pengeluaran']])->assertRedirect(route('sto.index'));
        $sto = Sto::where('number', '5120394729')->firstOrFail();
        $this->assertSame('Pengeluaran', $sto->activity);
        $this->assertSame('192331632.00', $sto->total);
        $this->assertNull($sto->reference);
    }

    public function test_chosen_activity_overrides_a_guess_and_bad_values_are_ignored(): void
    {
        $this->actingAs($this->admin());
        $batch = $this->upload('STO-2026-foxit.pdf');
        $this->post(route('sto.commit', $batch), ['activity' => ['5120391918' => 'Loading Muat', '999' => 'X']])->assertRedirect(route('sto.index'));
        $this->assertSame('Loading Muat', Sto::where('number', '5120391918')->value('activity'));
    }
}
