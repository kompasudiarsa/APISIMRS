<!-- Jhon | 2026-11-29 12:19 WITA | UBAH: status historis sesudah rollback. -->
> NONAKTIF: Implementasi juknis dibatalkan atas permintaan Pasek. RL3.2 kembali ke cadangan sebelum juknis, termasuk saldo komponen sebelumnya. Isi di bawah adalah riwayat, bukan kondisi aktif. Cadangan rollback: `/tmp/rl32-rollback-before-juknis-20261129T121932`.

# RL3.2 — implementasi Juknis SIRS 6.3

<!-- Jhon | 2026-11-29 09:28 WITA | TAMBAH: kontrak kalkulasi, kebutuhan data resmi, dan bukti uji tanpa data pasien. -->
Acuan: Juknis Kemenkes SIRS Revisi 6.3, halaman cetak 19–21 (halaman PDF 29–31):
https://arissusanto.com/wp-content/uploads/2024/11/JUKNIS-SIRS-6.3-2025.pdf
Salinan dokumen asli; bukan aturan klinis baru yang dibuat aplikasi.

## Jalur dan ruang lingkup

`GET /api/service/sirs/rl/rl3-2` tetap di grup signature dan throttle existing.
`SirsRlReportService::run` → `SirsRl32V1Service` → `Rl32CensusCalculator`.
Versi respons `RL32-JUKNIS-6.3-1`. Profil 1 mengikuti kontrak API existing.
Tidak mengubah data pasien, reservasi, mapping master, atau laporan RL lainnya.
Algoritme November 27 yang dibatalkan tetap arsip di `RL32_CENSUS_CORRECTION.md`; patch ini penerapan juknis yang diminta November 29, bukan pemulihan diam-diam rancangan lama atau pemaksaan angka 927.

## Kontrak sumber

- Departemen rawat inap dari `KdListDepartemen`, jenis laporan dari `KdJenisLapRanap` profil 1. Petugas wajib memastikan daftar departemen mencakup seluruh rawat inap dan tidak memasukkan kunjungan nonrawat.
- Episode aktif dan registrasi aktif dari APD/pasiendaftar; ambil episode sebelum akhir bulan dengan registrasi belum pulang sebelum awal bulan. Tidak dibatasi tanggal registrasi dalam bulan.
- `app.tglmasuk/tglkeluar` adalah waktu perpindahan aktual sesuai penulis `PulangPindahCtrl` SIMRS; `app.objectkelasfk` adalah kelas episode, bukan kelas terakhir registrasi untuk seluruh masa rawat.
- Tanggal tanpa offset diperlakukan sebagai waktu klinis lokal Asia/Makassar; ini harus dicocokkan dengan penyimpanan timestamp SIMRS saat UAT. Konfigurasi timezone aplikasi lain tidak diubah.
- Hanya proyeksi ID teknis, timestamp, layanan/ruang, kelas, status keluar dan jenis kelamin. Nama pasien, RM, kartu, alamat tidak diambil/ditampilkan pada diagnosis.
- Mapping aktif ruangan → master jenis pelayanan (semua kategori, bukan hanya intensif). Ruang campuran dipetakan eksplisit ke Umum. Tidak ada fallback semua mapping kosong ke Umum.
- Override ruangan 320 → NICU tetap dipertahankan sesuai keputusan pengguna. Resolver token penuh untuk konflik yang telah disepakati tetap ada; konflik tak terpecahkan menghentikan report dengan ID/nama ruangan saja.

## Definisi kalkulator

1. Satu bulan kalender, interval [tanggal 1 pukul 00:00, tanggal 1 berikutnya pukul 00:00). API menolak rentang manual yang berbeda.
2. Pasien awal = pasien masih dirawat tepat sebelum awal bulan; masuk tanggal 1 bukan pasien awal.
3. Satu registrasi menjadi satu rangkaian rawat inap. Setiap tanggal hanya layanan/kelas terakhir yang menyumbang sensus hari itu; pindah berkali-kali sehari tidak menggandakan HP.
4. Pasien masuk pada tanggal rawat inap pertama, ditempatkan pada layanan terakhir tanggal itu. Perubahan layanan antarhari mencatat pindahan masuk/keluar berpasangan. Pindah ruangan/kelas dalam layanan sama bukan pindah jenis pelayanan.
5. Keluar hidup/mati dihitung sekali di layanan terakhir tanggal keluar. Kematian dipilah laki/perempuan dan <48/≥48 jam sejak masuk rawat inap pertama, dengan presisi timestamp. Jenis kelamin kosong tidak ditebak.
6. Lama dirawat hanya registrasi yang keluar pada bulan itu: tanggal keluar dikurangi tanggal masuk rawat inap pertama. Masa rawat yang masih berjalan tidak dijumlahkan ke LOS. LOS ditempatkan pada layanan terakhir saat keluar, bukan diulang pada semua episode.
7. HP dari sensus setiap tanggal dalam bulan, termasuk tanggal keluar (opsi sensus harian dari butir 16 juknis). Masuk-pulang hari sama = satu HP, LOS nol. Setiap HP masuk kelas terakhir hari itu. Kelas 5/4/3/2/1 memakai mapping existing VVIP/VIP/I/II/III; kelas positif lain → Khusus. Kelas kosong/tidak valid tidak dianggap Khusus.
8. Akhir = awal + masuk + pindahan − dipindahkan − keluar hidup − empat kelompok kematian. Dibandingkan dengan sensus akhir yang dihitung terpisah; tidak clamp negatif atau memaksa keseimbangan. Kematian belum terklasifikasi membuat saldo resmi terkait null, bukan mengarang kelompok kematian.
9. Jumlah HP = enam kelas. Rincian belum lengkap membuat total HP null. Baris TOTAL menjumlahkan layanan; null komponen menjadikan total komponen tersebut null.
10. Bulan berjalan hanya dihitung sampai waktu pemeriksaan, bukan diproyeksikan hingga tanggal terakhir. Selalu diberi status sementara; periode masa depan ditolak.
11. Ketentuan HP ≥ LOS dan LOS ≥ awal+masuk+pindahan diperiksa sebagai peringatan verifikasi, bukan alasan menaikkan angka secara buatan. Misalnya LOS pasien lintas bulan dapat lebih besar dari HP bulan berjalan; petugas harus mencocokkan konteks/sumber dengan pengelola SIRS sebelum pengesahan.

Episode bertumpuk, gap waktu, tanggal hilang/invalid, episode terminal ditutup tanpa tanggal keluar RS yang konsisten, dan konflik identitas episode mengembalikan `RL32_SOURCE_INCOMPLETE` + reason_code allowlist. Monitoring menampilkan diagnosis aman, bukan nol. Tidak ada ID pasien yang keluar bersama error.

## Alokasi bed awal bulan — input yang harus disahkan RS

Tidak tersedia sumber historis/SK di kode yang ditelusuri. `tempattidur_m` saat ini bukan bukti alokasi awal bulan. Karena itu tidak dipakai sebagai fallback.
Snapshot privat: `storage/app/reports/rl32-bed-allocation/1/YYYY-MM.json`.

Struktur contoh (potongan; **counts harus mencakup seluruh kategori master aktif selain TOTAL**, bukan hanya dua kategori contoh):

```json
{
  "kdprofile": 1,
  "period": "2026-10",
  "as_of": "2026-10-01",
  "reference": "nomor dokumen/SK alokasi yang benar",
  "approved_by": "nama petugas yang benar-benar mengesahkan sumber",
  "approved_at": "2026-10-01",
  "counts": {"Umum": 0, "NICU": 0}
}
```

Angka nol contoh **bukan alokasi RS**. Isi berdasarkan dokumen resmi, gunakan 0 hanya bila benar-benar nol. Tanggal approved_at adalah tanggal pengesahan nyata; as_of harus tanggal awal bulan laporan.

Impor eksplisit pada runtime API-SIMRS:

```text
php artisan rl32:import-bed-snapshot "C:\path\alokasi-bed-2026-10.json"
```

Impor menolak kategori hilang/tambahan, angka negatif/pecahan/string, bulan/profil salah, dan metadata kosong. Tidak menimpa file existing kecuali operator memilih `--replace`; penggantian mencadangkan versi lama dan rename file sementara secara atomik. Tidak ada endpoint web publik untuk impor. Command tidak dijalankan oleh agen karena dokumen/SK aktual belum diberikan.
Tanpa snapshot valid: bed `—`, status belum siap disahkan; bukan 0 atau angka master terkini.

## Monitoring

`Rl32ClosingBalance` kini validator, bukan penulis ulang angka API. Menampilkan hasil pembanding sebagai field audit; nilai saldo/HP dari sumber dipertahankan bahkan saat berbeda. API versi lama diberi peringatan agar frontend yang diperbarui tidak seolah-olah membuktikan backend sudah diperbarui. Peringatan kelengkapan tampil di halaman dan cetak, serta ikut payload CSV rincian. UI tidak mengirim laporan ke SIRS atau mengesahkan angka secara otomatis.

## Verifikasi dan UAT

Telah dijalankan pada PHP 8.5.12 WebAssembly sementara di `/tmp/rl32-php-runtime`, tanpa bootstrap .env, tanpa database/jaringan RS:

- `tests/Standalone/rl32-juknis.php`: 63 assertion kalkulator, snapshot dan mapping.
- `tests/Standalone/rl32-adapter.php`: 15 assertion adapter/facade DB palsu dan impor filesystem dummy.
- monitoring `tests/Standalone/rl32-juknis.php`: 12 assertion validator dan render Blade asli.
- Parser sintaks target PHP 7.3 dan pemeriksaan whitespace. Runtime WebAssembly bukan PHP/Laragon yang melayani RS; tes mock bukan bukti query PostgreSQL berhasil.

Kasus meliputi lintas bulan, awal/akhir tepat tengah malam, keluar bulan berikutnya, masuk-keluar sehari, perpindahan tiga layanan sehari, transfer kembali, kelas berubah, ID episode duplikat, kematian sebelum/tepat 48 jam termasuk mikrodetik, gender/kelas kosong, Februari kabisat, bulan berjalan tanpa proyeksi, gap/overlap, snapshot hilang/salah/valid dan backup penggantian, nilai sumber tidak ditimpa, dan escaping HTML.

Sebelum dipakai untuk pengesahan:

1. Jalankan lint/test pada PHP RS; panggil endpoint bertanda tangan dari monitoring pada bulan yang sudah tutup.
2. Cocokkan schema/tipe timestamp, departemen, mapping ruangan, kelas dan snapshot SK. Tidak ada pembacaan database produksi oleh agen saat implementasi.
3. Bandingkan komponen dengan sensus harian, bukan hanya jumlah akhir; akhir bulan harus sama dengan awal bulan berikutnya untuk cakupan yang sama.
4. Uji pasien yang masuk bulan sebelumnya, pindah lintas bulan, keluar tepat 48 jam dan kelas berubah; hasil report, cetak dan CSV harus sama.
5. Selesaikan setiap status belum siap disahkan dan lakukan pemeriksaan/pengesahan petugas. Tes dummy tidak menyatakan angka laporan RS sudah benar.

Cadangan sebelum perubahan: `/tmp/rl32-juknis-backup/`. Tidak dilakukan deployment, restart, clear cache, migrasi, pengubahan data pasien, maupun pengiriman pelaporan eksternal.

<!-- Jhon | 2026-11-29 11:43 WITA | TAMBAH: keputusan kategori ruangan CEMPAKA. -->
## Keputusan ruangan CEMPAKA306
Pasek menetapkan CEMPAKA (ID 306) masuk Umum. Override dibatasi ke ID306 dan RL3.2; mapping master Umum/Rehabilitasi Medik tidak dihapus. Nama ruangan bukan kunci override. Master Umum harus tersedia, ruangan lain yang ambigu tetap ditolak. Fixture konflik dua kategori dan batas scope diuji.

<!-- Jhon | 2026-11-29 11:49 WITA | UBAH: kembali ke cakupan pengelompokan anotasi workbook atas arahan pengguna. -->
## Pengelompokan acuan RS: KASUARI dan kategori nonspesifik
Pasek meminta hasil terdahulu menjadi acuan setelah konflik KASUARI307 (Umum/Rehabilitasi Medik). Workbook `RL_3.2_REKAPITULASI_KEGIATAN_PELAYANAN_RAWAT_INAP_12` drawing1.xml memiliki penanda B5:B29 (anchor row4–28): kategori Penyakit Dalam sampai Rehabilitasi Medik boleh masuk Umum karena SK tidak merinci spesifik. Aturan laporan RS ini kini menggabungkan daftar tersebut ke Umum sebelum deduplikasi kandidat. KASUARI307 tidak memerlukan override ID tersendiri. Umum/Rehab tidak menggandakan kunjungan/HP.
Kategori khusus ICU/HCU/ICCU-ICVCU/RICU/NICU/PICU/Isolasi dan Perinatologi tetap terpisah; kategori di luar rentang anotasi tidak diubah. Override320 NICU dan306 Umum tetap dipertahankan. Semua baris master tetap ditampilkan, termasuk kategori tanpa hasil. Ini aturan pengelompokan acuan RS, bukan pernyataan bahwa seluruh rumah sakit harus menggabungkan spesialisasi ke Umum.
Ketentuan sebelumnya yang menyatakan semua kategori spesialisasi dipertahankan kini dibatasi oleh pengelompokan acuan ini. Mapping master dan data pasien tidak diubah. Konflik antarkategori khusus/ruangan tanpa mapping tetap ditolak; snapshot bed tidak dihitung ulang atau digabung otomatis dari angka yang belum disahkan.

<!-- Jhon | 2026-11-29 11:52 WITA | TAMBAH: penelusuran dan fixture kemoterapi tanpa mengarang mapping aktual. -->
## Rawat inap kemoterapi pada acuan RS ini
Workbook menempatkan Kanker pada B23, dalam rentang nonspesifik B5:B29 yang dinormalisasi ke Umum atas arahan pengguna. Karena itu episode ruang kemoterapi yang mapping aktifnya Kanker, Umum, atau Rehabilitasi Medik akan masuk Umum tepat sekali pada RL3.2, bukan menggandakan pasien pada tiga baris. Baris Kanker master tetap ditampilkan tanpa memaksa nilai.
Tidak ditemukan ID/mapping aktual ruang kemoterapi pada dokumen/kode yang tersedia; pencarian sesi tidak menemukan rincian sebelumnya. Fixture menggunakan ID99001 dummy, bukan ID RS dan bukan override. Nama kemoterapi saja tidak cukup untuk mengarang mapping: ruangan tanpa mapping tetap memerlukan sumber master. Tidak mengubah master database atau alokasi SK, dan belum memverifikasi hasil live.

<!-- Jhon | 2026-11-29 11:54 WITA | TAMBAH: keputusan kategori eksplisit rawat inap kemoterapi. -->
Pasek menegaskan RAWAT INAP KEMOTERAPI masuk Umum. Khusus RL3.2, nama ruangan tersebut dicocokkan utuh (normalisasi spasi/huruf) dari master ruangan terverifikasi query, bukan substring semua kemoterapi atau diagnosis. ID aktual belum tersedia sehingga tidak dikarang. Keputusan eksplisit ini menggantikan pembatasan sebelumnya yang meminta mapping umum untuk ruang bernama persis itu. Master Umum harus tersedia; poli kemo/ruang lain tidak ikut override; mapping DB tidak diubah.

<!-- Jhon | 2026-11-29 12:10 WITA | TAMBAH: keputusan eksplisit kategori Intensif Jepun. -->
## Intensif Jepun
Pasek menetapkan INTENSIF JEPUN masuk Umum khusus RL3.2. Pencocokan nama utuh setelah normalisasi spasi/huruf, sebelum resolusi konflik mapping intensif. ID aktual tidak dikarang. Master Umum wajib tersedia; ruang intensif lain, mapping database dan snapshot bed tidak diubah. Fixture memakai ID dummy99003 dan memeriksa agregat sekali. Hasil live belum diverifikasi. Cadangan: `/tmp/rl32-jepun-backup/`.

<!-- Jhon | 2026-11-29 12:13 WITA | TAMBAH: diagnosis episode terminal tidak menggantikan perbaikan sumber. -->
## Diagnosis episode terminal
RL32_TERMINAL_EPISODE_INCOMPLETE tetap memblokir laporan ketika episode terakhir tertutup sebelum cutoff tanpa tanggal keluar atau berakhir sebelum tanggal keluar. API sekarang menyertakan RL-D4 serta source_issue terbatas ke ID/nama master ruangan dan enum kondisi. Monitoring menampilkan arahan pemeriksaan episode lanjutan, status aktif dan cakupan departemen. Tidak menyertakan ID pasien, registrasi, episode atau timestamp pasien. Tidak mengubah data, tanggal atau filter query. Penyebab aktual perlu pemeriksaan sumber RS; patch ini diagnosis, bukan penyelesaian inkonsistensi data. 73 assertion kalkulator/diagnosis dummy dan parser PHP7.3 lolos; live belum diuji. Cadangan kode sebelum edit: /tmp/rl32-source-diagnostic-backup/.
