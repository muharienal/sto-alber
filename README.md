# STO Alat Berat Wilayah 1

## Instalasi

```bash
git clone https://github.com/muharienal/sto-alber.git
cd sto-alber
composer install
cp .env.example .env
php artisan key:generate
```

Buat database:

```bash
mysql -u root -e "CREATE DATABASE IF NOT EXISTS sto_alat_berat_w1 CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
```

Edit `.env`: sesuaikan `DB_USERNAME` dan `DB_PASSWORD`, lalu isi akun admin awal (password minimal 6 karakter):

```dotenv
ADMIN_USERNAME=admin
ADMIN_PASSWORD="password"
```

Jalankan:

```bash
php artisan migrate --seed
php artisan serve
```

Buka http://127.0.0.1:8000 dan masuk dengan username dan password di atas.

## Cara kerja (mengikuti spreadsheet POSTO)

- **Kegiatan** diambil dari *Data Master → Kegiatan* (mis. Muat Pemindahan, Bongkar Pemindahan, Penerimaan Produksi). Saat impor PDF, kegiatan ditebak dari kata kunci di dokumen (kalimat pembuka, Referensi, Kondisi Penyerahan, Note PO STO), lalu dicek pengimpor di pratinjau.
- **Kelompok alat** (*Data Master → Kelompok Alat*): jenis alat, area/gudang, nomor unit — sama dengan blok *1, *2 … di sheet bulanan.
- **HPP** diisi per STO (detail STO atau *Lengkapi cepat*); **Laba = Total − HPP**.
- **SOJ** = Status (finish).
- **Laporan Bulanan**: STO satu bulan per kelompok alat, bisa dicetak dan diunduh Excel.
