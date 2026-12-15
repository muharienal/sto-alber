<?php
namespace Tests\Unit;
use App\Services\StoPdfParser;
use App\Support\ActivityGuesser;
use PHPUnit\Framework\TestCase;
class StoPdfParserTest extends TestCase {
 /** Kegiatan bawaan (sama dengan isi awal migrasi). */
 /** Arah kegiatan dari kalimat pembuka dokumen lama (petunjuk untuk penebak). */
 private function dir(array $row): ?string {
  $h=mb_strtolower($row['activity_hint']??''); return str_contains($h,'pemuatan')?'Muat':(str_contains($h,'bongkar')?'Bongkar':null);
 }
 private function guess(array $row): ?string {
  return (new ActivityGuesser([['Pengeluaran','keluar'],['Penerimaan Bagging','bagging'],['Penerimaan Produksi','produksi'],['Penjumbohan','jumbo'],['Pemindahan','pindah'],['Bongkar/Muat Reprod','reprod'],['Handling Non Muat','handling, non muat'],['Handling Non Pengeluaran','handling, non keluar'],['Penyobekan','sobek'],['Reclaming Conveyor','conveyor'],['Loading Muat','loading, muat'],['Loading Hopper','hopper'],['Handling','handling']]))->guess($row['activity_hint']??'')['activity'];
 }
 public function test_actual_uploaded_pdf_extracts_62_orders_and_correct_decimal_values(): void {
  $pdf=__DIR__.'/../Fixtures/STO.pdf';
  if(!is_file($pdf)) $this->markTestSkipped('Contoh PDF STO tidak tersedia (tidak disimpan di repo).');
  $result=(new StoPdfParser())->parse($pdf);
  $this->assertCount(62,$result['rows']);$this->assertSame([],$result['warnings']);$this->assertSame([],$result['failed']);
  $first=$result['rows'][0];$this->assertSame('Muat',$this->dir($first));$this->assertSame('5520078169',$first['number']);$this->assertSame('2026-01-05',$first['document_date']);$this->assertSame('Urea SUB @50 KG',$first['items'][0]['name']);$this->assertSame('185.000',$first['items'][0]['quantity']);$this->assertSame('2617750.00',$first['total']);
  $count=array_count_values(array_map(fn($r)=>$this->dir($r),$result['rows']));$this->assertSame(52,$count['Muat']);$this->assertSame(10,$count['Bongkar']);
  $this->assertSame('5520078285',$result['rows'][11]['number']);$this->assertSame('Bongkar',$this->dir($result['rows'][11]));
  $third=$result['rows'][2];$this->assertSame('172.400',$third['items'][0]['quantity']);$this->assertSame('14150.00',$third['items'][0]['rate']);$this->assertSame(3,$third['source_page']);
 }
 public function test_one_order_with_multiple_items(): void {
  $r=(new StoPdfParser())->parseText($this->text());
  $this->assertCount(1,$r['rows']);$this->assertCount(2,$r['rows'][0]['items']);$this->assertSame('Muat',$this->dir($r['rows'][0]));$this->assertSame('800.00',$r['rows'][0]['total']);
 }
 public function test_two_orders_on_same_page(): void {
  $r=(new StoPdfParser())->parseText($this->text().str_replace('1234567890','1234567891',$this->text()));$this->assertCount(2,$r['rows']);
 }
 public function test_scan_or_unknown_format_is_rejected(): void {
  $this->expectException(\RuntimeException::class);(new StoPdfParser())->parseText('');
 }
 public function test_invalid_date_is_rejected_but_other_parts_are_kept_for_manual_entry(): void {
  $r=(new StoPdfParser())->parseText(str_replace('01.02.2026','31.02.2026',$this->text()));
  $this->assertSame([],$r['rows']);$this->assertCount(1,$r['failed']);
  $f=$r['failed'][0];$this->assertSame('1234567890',$f['number']);$this->assertSame(1,$f['source_page']);$this->assertArrayNotHasKey('document_date',$f);
  $this->assertSame('Muat',$this->dir($f));$this->assertSame('Gudang Gresik',$f['origin']);$this->assertCount(2,$f['items']);$this->assertSame('2.000',$f['items'][0]['quantity']);
  $this->assertStringContainsString('Tanggal dokumen tidak valid',$f['message']);
 }
 public function test_broken_item_table_keeps_header_fields(): void {
  $r=(new StoPdfParser())->parseText(str_replace('Total 800','',$this->text()));
  $f=$r['failed'][0];$this->assertSame('2026-02-01',$f['document_date']);$this->assertSame('Gudang Malang',$f['destination']);$this->assertCount(2,$f['items']);
 }
 public function test_activity_is_detected_per_order_from_the_document_sentence(): void {
  $bongkar=str_replace(['1234567890','Mohon dilaksanakan pemuatan barang berikut :'],['1234567891','Mohon dibongkar barang berikut :'],$this->text());
  $r=(new StoPdfParser())->parseText($this->text()."\n".$bongkar);
  $this->assertSame(['Muat','Bongkar'],array_map(fn($x)=>$this->dir($x),$r['rows']));
 }
 public function test_order_without_activity_is_kept_for_the_user_to_choose(): void {
  $unknown=str_replace(['1234567890','Mohon dilaksanakan pemuatan barang berikut :'],['1234567891','barang berikut :'],$this->text());
  $r=(new StoPdfParser())->parseText($this->text()."\n".$unknown);
  $this->assertCount(2,$r['rows']);$this->assertSame([],$r['failed']);
  $this->assertSame(['Muat',null],array_map(fn($x)=>$this->dir($x),$r['rows']));
 }
 public function test_sentence_with_both_words_needs_a_choice(): void {
  $r=(new StoPdfParser())->parseText(str_replace('Mohon dilaksanakan pemuatan barang berikut :','Mohon dibongkar dan dimuat barang berikut :',$this->text()));
  $this->assertNull($this->guess($r['rows'][0]));
 }
 public function test_new_format_reads_po_info_and_activity_from_note(): void {
  $text=str_replace(["Mohon dilaksanakan pemuatan barang berikut :","Moda : Truck"],["barang berikut :","Moda : Truck\nKondisi Penyerahan : OKTOBER 2026 (NPK.I-GD.PANTONG)\nReferensi : PEMINDAHAN\nPemilik Barang : PT Petrokimia Gresik\nBatas Waktu Sampai di Tujuan : 31 October 2026\nBatas Waktu Pengambilan : 5 Mei 2026"],$this->text())
   ."\nNote PO STO : NILAI ORDER FORKLIFT:\nBONGKAR DI GUDANG PANTONG\nReferensi : 2279/PCS\nPETROKOPINDO CIPTA SELARAS PT Petrokimia Gresik\n____ ____";
  $row=(new StoPdfParser())->parseText(str_replace("Tanggal : 01.02.2026","Tanggal : 01.02.2026\nKepada Yth :\nPETROKOPINDO CIPTA SELARAS",$text))['rows'][0];
  $this->assertSame('Pemindahan',$this->guess($row));
  $this->assertSame('Truck',$row['mode']);$this->assertSame('PEMINDAHAN',$row['reference']);$this->assertSame('OKTOBER 2026 (NPK.I-GD.PANTONG)',$row['delivery_terms']);
  $this->assertSame('PT Petrokimia Gresik',$row['owner']);$this->assertSame('2026-10-31',$row['arrive_by']);$this->assertSame('2026-05-05',$row['pickup_by']);
  $this->assertSame("NILAI ORDER FORKLIFT:\nBONGKAR DI GUDANG PANTONG\nReferensi : 2279/PCS",$row['po_note']);
 }
 public function test_real_2026_pdfs_with_word_by_word_text(): void {
  $foxit=__DIR__.'/../Fixtures/STO-2026-foxit.pdf';$plain=__DIR__.'/../Fixtures/STO-2026-tanpa-kegiatan.pdf';
  if(!is_file($foxit)||!is_file($plain)) $this->markTestSkipped('Contoh PDF 2026 tidak tersedia.');
  $a=(new StoPdfParser())->parse($foxit)['rows'][0];
  $this->assertSame('5120391918',$a['number']);$this->assertSame('Pemindahan',$this->guess($a));
  $this->assertStringStartsWith('NPK I, PT PETROKIMIA GRESIK',$a['origin']);$this->assertStringStartsWith('PLANT GUDANG LINI 1 PELAYANAN',$a['destination']);
  $this->assertSame(['line'=>1,'name'=>'NPK 15-10-12 SUB @50KG','quantity'=>'690.000','unit'=>'TON','rate'=>'6985.00','amount'=>'4819650.00'],$a['items'][0]);
  $this->assertSame('4819650.00',$a['total']);
  $b=(new StoPdfParser())->parse($plain)['rows'][0];
  $this->assertSame('5120394729',$b['number']);$this->assertNull($this->guess($b));$this->assertSame('14857.600',$b['items'][0]['quantity']);$this->assertSame('192331632.00',$b['total']);
  $this->assertNull($b['reference']);$this->assertStringContainsString('Referensi : 2279/PCS/HU.00.01/PCS13/SE',$b['po_note']);
 }
 public function test_guesser_prefers_the_most_specific_match_and_respects_non(): void {
  $g=fn($t)=>$this->guess(['activity_hint'=>$t]);
  $this->assertSame('Pengeluaran',$g('PENGELUARAN PUPUK'));
  $this->assertSame('Penerimaan Produksi',$g('Penerimaan hasil produksi'));
  $this->assertSame('Penjumbohan',$g('PENJUMBOHAN UREA'));
  $this->assertSame('Penyobekan',$g('penyobekan karung'));
  $this->assertSame('Reclaming Conveyor',$g('RECLAMING CONVEYOR GD A'));
  $this->assertSame('Loading Hopper',$g('loading hopper'));
  $this->assertSame('Loading Muat',$g('Loading pemuatan truk'));
  $this->assertSame('Bongkar/Muat Reprod',$g('BONGKAR REPROD'));
  $this->assertNull($g('Mohon dilaksanakan pemuatan barang berikut')); // hanya sebagian kata kunci -> pengguna memilih
  $this->assertSame(['Loading Muat'],(new ActivityGuesser([['Loading Muat','loading, muat']]))->guess('pemuatan')['candidates']);
  $this->assertNull($g('Handling gudang')); // cocok dengan 2 kegiatan handling -> pengguna memilih
  $tie=(new ActivityGuesser([['Handling Non Muat','handling, non muat'],['Handling Non Pengeluaran','handling, non keluar']]))->guess('Handling, pengeluaran');
  $this->assertSame('Handling Non Muat',$tie['activity']); // "non keluar" menyingkirkan yang lain
  $this->assertNull($g('NILAI ORDER FORKLIFT'));
 }
 public function test_indonesian_numbers(): void {
  $p=new StoPdfParser();$this->assertSame('420.750',$p->decimal('420,750',3));$this->assertSame('6942375.00',$p->decimal('6.942.375',2));
 }

 private function noteText(string $note, string $ref='PEMINDAHAN'): string {
  return "[[PAGE:1]]\nNo. Po : 5120391918\nTanggal : 01.10.2026\nAsal Barang : Pengelola Barang Asal :\nNPK I, PT PETROKIMIA GRESIK\nJl. Jenderal Akhmad Yan\nTujuan Barang : Pengelola Barang Tujuan :\nPLANT GUDANG LINI 1 PELAYANAN\nModa : Truck\nReferensi : $ref\nPemilik Barang : PT Petrokimia Gresik\nNo. Nama Barang Qty Satuan Tarif Biaya\n1 NPK 15-10-12 SUB @50KG 690 TON 6.985 4.819.650\nTotal 4.819.650\nNote PO STO : $note\n________________________";
 }
 public function test_origin_and_destination_come_from_po_note(): void {
  $row=(new StoPdfParser())->parseText($this->noteText("NILAI ORDER FORKLIFT\nASAL : GD NPK I\nTUJUAN : GD PANTONG PHONSKA I\nBONGKAR DI GUDANG PANTONG"))['rows'][0];
  $this->assertSame('GD NPK I',$row['origin']);$this->assertSame('GD PANTONG PHONSKA I',$row['destination']);
  $this->assertSame([],array_values(array_filter($row['notes'],fn($n)=>str_contains($n,'Note PO'))));
  // kegiatan dari Referensi, bukan dari kata "BONGKAR" di note
  $this->assertSame('PEMINDAHAN',$row['activity_hint']);$this->assertSame('Pemindahan',$this->guess($row));
 }
 public function test_note_location_formats(): void {
  $p=new StoPdfParser();
  $this->assertSame('GD A',$p->noteLocation("Asal: GD A - Tujuan: GD B",'Asal'));
  $this->assertSame('GD B',$p->noteLocation("Asal: GD A - Tujuan: GD B",'Tujuan'));
  $this->assertSame('Gudang Lini 3',$p->noteLocation("Asal Barang :\nGudang Lini 3\nTujuan Barang : Pelabuhan",'Asal'));
  $this->assertSame('Pelabuhan',$p->noteLocation("Asal Barang :\nGudang Lini 3\nTujuan Barang : Pelabuhan",'Tujuan'));
  $this->assertNull($p->noteLocation("BERTUJUAN UNTUK STOK",'Tujuan'));
  $this->assertNull($p->noteLocation(null,'Asal'));
 }
 public function test_without_note_location_header_is_used_and_flagged(): void {
  $row=(new StoPdfParser())->parseText($this->noteText("KETENTUAN MENGIKUTI AGREEMENT"))['rows'][0];
  $this->assertStringStartsWith('NPK I, PT PETROKIMIA GRESIK',$row['origin']);
  $this->assertContains('Asal & Tujuan tidak ada di Note PO, diambil dari alamat dokumen.',$row['notes']);
 }
 public function test_empty_reference_gives_no_guess_from_note(): void {
  $row=(new StoPdfParser())->parseText(str_replace("Referensi : \n","Referensi :\n",$this->noteText("PEMINDAHAN BONGKAR MUAT",'')))['rows'][0];
  $this->assertNull($this->guess($row));
 }
 private function text(): string {return "[[PAGE:1]]\nNo. Po : 1234567890\nTanggal : 01.02.2026\nMohon dilaksanakan pemuatan barang berikut :\nAsal Barang : Pengelola Barang Asal :\nGudang Gresik\nTujuan Barang : Pengelola Barang Tujuan :\nGudang Malang\nModa : Truck\nNo. Nama Barang Qty Satuan Tarif Biaya\n1 Urea SUB @50 KG 2 TON 100 200\n2 NPK 3 TON 200 600\nTotal 800";}
}
