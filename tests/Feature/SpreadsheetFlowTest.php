<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\EquipmentGroup;
use App\Models\ImportBatch;
use App\Models\Sto;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Cara kerja spreadsheet POSTO: kegiatan beragam, kelompok alat, HPP/Laba, laporan bulanan. */
class SpreadsheetFlowTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role = 'petugas'): User
    {
        return User::create(['name' => 'Sari', 'username' => 'sari'.$role, 'password' => 'rahasia', 'role' => $role, 'is_active' => true]);
    }

    private function group(array $attrs = []): EquipmentGroup
    {
        return EquipmentGroup::create($attrs + ['type' => 'Forklift', 'area' => 'GMG, GBB', 'units' => '48 49 66']);
    }

    private function sto(array $attrs = []): Sto
    {
        $sto = Sto::create($attrs + ['number' => '5120392826', 'document_date' => '2026-10-05', 'activity' => 'Bongkar Pemindahan',
            'origin' => "Gd Urea I, PT PETROKIMIA GRESIK\nJl. A", 'destination' => 'GMG', 'total' => '13683600.00']);
        $sto->items()->create(['line' => 1, 'name' => 'Urea SUB', 'quantity' => '1800.000', 'unit' => 'TON', 'rate' => '7602.00', 'amount' => '13683600.00']);

        return $sto;
    }

    public function test_default_activities_from_spreadsheet_exist_and_old_values_are_converted(): void
    {
        $names = Activity::pluck('name')->all();
        $this->assertSame(['Pengeluaran', 'Penerimaan Bagging', 'Penerimaan Produksi', 'Penjumbohan', 'Pemindahan', 'Bongkar/Muat Reprod',
            'Handling Non Muat', 'Handling Non Pengeluaran', 'Penyobekan', 'Reclaming Conveyor', 'Loading Muat', 'Loading Hopper', 'Handling'], \App\Models\Activity::activeNames());
        $this->assertSame([], array_diff($names, \App\Models\Activity::activeNames())); // isi awal lama yang tak terpakai dihapus
    }

    public function test_petugas_manages_activities_and_rename_follows_to_stos(): void
    {
        $this->actingAs($this->user());
        $this->get(route('master.index'))->assertRedirect('/master/kegiatan');
        $this->get(route('master.show', 'kegiatan'))->assertOk()->assertSee('Penjumbohan')->assertSee('Kelompok Alat');

        $this->post(route('master.store', 'kegiatan'), ['_modal' => 'act-create', 'name' => '  Bongkar   Kapal ', 'keywords' => 'Bongkar, KAPAL, bongkar'])->assertRedirect(route('master.show', 'kegiatan'));
        $a = Activity::where('name', 'Bongkar Kapal')->firstOrFail();
        $this->assertSame('bongkar, kapal', $a->keywords);

        $this->post(route('master.store', 'kegiatan'), ['_modal' => 'act-create', 'name' => 'Bongkar Kapal'])->assertSessionHasErrorsIn('master', 'name');

        $sto = $this->sto(['activity' => 'Bongkar Kapal']);
        $this->put(route('master.update', ['kegiatan', $a->id]), ['name' => 'Bongkar Kapal Laut', 'keywords' => 'kapal', 'is_active' => '1'])->assertRedirect();
        $this->assertSame('Bongkar Kapal Laut', $sto->fresh()->activity);

        // Sudah dipakai → tidak bisa dihapus, hanya dinonaktifkan.
        $this->delete(route('master.destroy', ['kegiatan', $a->id]))->assertSessionHas('error');
        $this->assertModelExists($a);
        $this->put(route('master.update', ['kegiatan', $a->id]), ['name' => 'Bongkar Kapal Laut', 'is_active' => '0']);
        $this->get(route('sto.index'))->assertDontSee('<option value="Bongkar Kapal Laut"', false);

        $unused = Activity::create(['name' => 'Coba']);
        $this->delete(route('master.destroy', ['kegiatan', $unused->id]))->assertSessionHas('success');
        $this->assertModelMissing($unused);
    }

    public function test_groups_are_managed_and_used_in_manual_form_with_hpp(): void
    {
        $this->actingAs($this->user());
        // Unit alat (kendaraan) punya menu sendiri, lalu dipilih di kelompok.
        foreach (['57', '44', '56'] as $code) {
            $this->post(route('master.store', 'unit'), ['_modal' => 'm-create', 'type' => 'Payloader', 'code' => $code])->assertSessionHasNoErrors();
        }
        $this->post(route('master.store', 'unit'), ['_modal' => 'm-create', 'type' => 'Payloader', 'code' => '44'])->assertSessionHasErrorsIn('master', 'code');
        $this->post(route('master.store', 'unit'), ['_modal' => 'm-create', 'type' => 'Becak', 'code' => '1'])->assertSessionHasErrorsIn('master', 'type');
        $this->post(route('master.store', 'kelompok'), ['_modal' => 'm-create', 'type' => 'Payloader', 'area' => 'UREA',
            'unit_ids' => \App\Models\EquipmentUnit::pluck('id')->all()])->assertRedirect(route('master.show', 'kelompok'));
        $g = EquipmentGroup::firstOrFail();
        $this->assertSame('Payloader · UREA', $g->label());
        $this->assertSame('44 56 57', $g->units);
        $this->get(route('master.show', 'unit'))->assertOk()->assertSee('UREA');

        $this->post('/sto', [
            '_modal' => 'create-sto', '_form' => 'create', 'number' => '5120391808', 'document_date' => '2026-10-07',
            'activity' => 'Handling Non Muat', 'equipment_group_id' => $g->id, 'hpp' => '3.500.000',
            'origin' => 'Gd Urea I', 'destination' => 'DW I',
            'items' => [['name' => 'Urea SUB', 'quantity' => '5948.15', 'unit' => 'TON', 'rate' => '7602']],
        ])->assertSessionHasNoErrors();
        $sto = Sto::where('number', '5120391808')->firstOrFail();
        $this->assertSame($g->id, $sto->equipment_group_id);
        $this->assertSame('3500000.00', $sto->hpp);
        $this->assertEqualsWithDelta((float) $sto->total - 3500000, $sto->profit(), 0.001);

        // Kegiatan di luar daftar ditolak.
        $this->post('/sto', ['_modal' => 'create-sto', '_form' => 'create', 'number' => 'X1', 'document_date' => '2026-10-07', 'activity' => 'BEBAS',
            'origin' => 'a', 'destination' => 'b', 'items' => [['name' => 'x', 'quantity' => '1', 'unit' => 'TON', 'rate' => '1']]])
            ->assertSessionHasErrorsIn('sto', 'activity');

        $this->get(route('sto.panel', $sto))->assertSee('Payloader · UREA')->assertSee('Rp 3.500.000');
        $this->delete(route('master.destroy', ['kelompok', $g->id]))->assertSessionHas('error');
    }

    public function test_import_commit_saves_chosen_group(): void
    {
        $u = $this->user();
        $g = $this->group();
        $row = ['number' => '9000000001', 'document_date' => '2026-10-05', 'activity' => 'Pemindahan', 'activity_candidates' => ['Pemindahan'],
            'origin' => 'Gd Urea I', 'destination' => 'GMG', 'total' => '200.00', 'source_page' => 1, 'notes' => [],
            'items' => [['line' => 1, 'name' => 'Urea', 'quantity' => '2.000', 'unit' => 'TON', 'rate' => '100.00', 'amount' => '200.00']]];
        $b = ImportBatch::create(['user_id' => $u->id, 'original_name' => 'a.pdf', 'path' => 'sto/a.pdf', 'sha256' => str_repeat('b', 64), 'warnings' => [], 'payload' => [$row], 'expires_at' => now()->addDay()]);

        $this->actingAs($u)->get(route('sto.preview', $b))->assertOk()->assertSee('Forklift · GMG, GBB')->assertSee('<option value="Pemindahan" selected>', false);
        $this->post(route('sto.commit', $b), ['group' => ['9000000001' => $g->id]])->assertRedirect(route('sto.index'));
        $this->assertSame($g->id, Sto::firstOrFail()->equipment_group_id);
    }

    public function test_quick_fill_sets_group_and_hpp(): void
    {
        $this->actingAs($this->user());
        $g = $this->group();
        $sto = $this->sto();
        $this->get(route('sto.index', ['mode' => 'isi']))->assertOk()->assertSee('Kelompok alat')->assertSee('HPP (Rp)');

        $this->patch(route('sto.references.bulk'), ['refs' => [$sto->id => [
            'group' => (string) $g->id, 'group_awal' => '', 'hpp' => 'Rp 10.000.000', 'hpp_awal' => '', 'soj' => 'so 1551', 'soj_awal' => '',
        ]]])->assertSessionHas('success', 'Data 1 STO disimpan.');
        $sto->refresh();
        $this->assertSame($g->id, $sto->equipment_group_id);
        $this->assertSame('10000000.00', $sto->hpp);
        $this->assertSame('so 1551', $sto->soj);
        $note = $sto->activities()->latest('id')->first();
        $this->assertArrayHasKey('group', $note->changes);
        $this->assertSame([null, 'Forklift · GMG, GBB'], $note->changes['group']);
    }

    public function test_master_menus_each_have_their_own_page_and_rename_cascades(): void
    {
        $this->actingAs($this->user());
        foreach (['kegiatan', 'kelompok', 'unit', 'jenis-alat', 'satuan'] as $t) {
            $this->get(route('master.show', $t))->assertOk();
        }
        $this->get('/master/lain')->assertNotFound();

        // Jenis alat: ganti nama ikut ke kelompok dan unit.
        $type = \App\Models\EquipmentType::where('name', 'Forklift')->firstOrFail();
        $g = $this->group();
        $this->put(route('master.update', ['jenis-alat', $type->id]), ['name' => 'Forklift Diesel', 'is_active' => '1'])->assertSessionHasNoErrors();
        $this->assertSame('Forklift Diesel', $g->fresh()->type);
        $this->delete(route('master.destroy', ['jenis-alat', $type->id]))->assertSessionHas('error');

        // Satuan: faktor ton dipakai menghitung tonase; ZAK 50 kg = 0,05 ton.
        $sto = $this->sto();
        $sto->items()->create(['line' => 2, 'name' => 'Pupuk', 'quantity' => '100.000', 'unit' => 'ZAK', 'rate' => '1.00', 'amount' => '100.00']);
        $zak = \App\Models\MeasureUnit::where('code', 'ZAK')->firstOrFail();
        $this->get(route('dashboard'))->assertViewHas('tonnage', 1800.0);
        $this->put(route('master.update', ['satuan', $zak->id]), ['code' => 'zak', 'name' => 'Zak 50 kg', 'ton_factor' => '0,05', 'is_active' => '1'])->assertSessionHasNoErrors();
        $this->assertEquals(0.05, (float) $zak->fresh()->ton_factor);
        $this->assertSame('ZAK', $zak->fresh()->code);
        $this->get(route('dashboard'))->assertViewHas('tonnage', 1805.0);
        $this->get(route('sto.index'))->assertSee('<option value="ZAK">', false);
    }

    public function test_monthly_report_groups_like_the_spreadsheet(): void
    {
        $this->actingAs($this->user());
        $g = $this->group();
        $this->sto(['equipment_group_id' => $g->id, 'soj' => 'so 1551', 'hpp' => '10000000']);
        $this->sto(['number' => '5120392825', 'document_date' => '2026-10-09']);
        $this->sto(['number' => '5120300000', 'document_date' => '2026-09-30']); // bulan lain

        $res = $this->get(route('laporan', ['bulan' => '2026-10']))->assertOk()
            ->assertSee('Laporan Oktober 2026')
            ->assertSee('PO STO FORKLIFT')->assertSee('Unit 48 49 66')
            ->assertSee('Belum dikelompokkan')
            ->assertSee('Gd Urea I')->assertDontSee('5120300000')
            ->assertSee('so 1551')->assertSee('3.683.600'); // laba 13.683.600 − 10.000.000
        $res->assertViewHas('total', fn ($t) => $t['count'] === 2 && $t['finished'] === 1 && $t['ton'] == 3600.0 && $t['hppMissing'] === 1);
        $res->assertViewHas('blocks', fn ($b) => count($b) === 2 && $b[0]['group']?->id === $g->id && $b[1]['group'] === null);

        $xlsx = $this->get(route('laporan.export', ['bulan' => '2026-10']))->assertOk();
        $this->assertStringContainsString('laporan-sto-2026-10.xlsx', $xlsx->headers->get('content-disposition'));
    }

    public function test_dashboard_and_rekap_show_activity_and_group_breakdown(): void
    {
        $this->actingAs($this->user());
        $g = $this->group();
        $this->sto(['equipment_group_id' => $g->id, 'hpp' => '13000000']);
        $this->get(route('dashboard'))->assertOk()->assertSee('Per Kegiatan')->assertSee('Bongkar Pemindahan')
            ->assertSee('Per Kelompok Alat')->assertSee('Forklift · GMG, GBB')->assertSee('Laba Rp 683.600');
        $this->get(route('rekap'))->assertOk()->assertSee('Per Kelompok Alat')->assertViewHas('byGroup', fn ($b) => isset($b['Forklift · GMG, GBB']) && $b['Forklift · GMG, GBB']['profit'] == 683600.0);
        $this->get(route('sto.index', ['kelompok' => $g->id]))->assertSee('5120392826');
        $this->get(route('sto.index', ['kelompok' => 'none']))->assertDontSee('5120392826');
        $this->get(route('sto.index', ['activity' => 'Bongkar Pemindahan']))->assertSee('5120392826');
    }
}
