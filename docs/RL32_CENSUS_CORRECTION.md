> DIBATALKAN 27 November 2026 13:02 WITA: algoritme di bawah mengubah basis laporan v1 dan menyebabkan regresi besar pada angka rekap. Service dipulihkan dari cadangan sebelum perubahan sensus, tanpa mengganti angka menjadi 927. Dokumentasi berikut hanya arsip rancangan yang dibatalkan, bukan perilaku aktif.

# Koreksi sensus RL3.2 — 27 November 2026

<!-- Jhon | 2026-11-27 12:54 WITA | TAMBAH: catatan lingkup dan batas verifikasi koreksi sensus. -->
## Perubahan
- Registrasi yang beririsan periode diambil, termasuk masuk pada bulan sebelumnya.
- Episode memakai antrianpasiendiperiksa_t.tglmasuk/tglkeluar, kelas episode, dan statusenabled.
- Pasien awal berasal dari episode sebelum awal periode yang belum selesai sebelum batas awal.
- Pasien masuk adalah episode rawat pertama; perpindahan antar jenis layanan dicatat berpasangan. Perpindahan antar ruang dalam layanan sama tidak menggandakan mutasi layanan.
- Keluar hidup/mati ditempatkan hanya di episode terakhir saat keluar RS dalam periode.
- HP menggunakan selisih tanggal interval episode yang dipotong periode. Rawat masuk-keluar RS pada tanggal sama mendapat satu HP pada episode terakhir. Konvensi sensus harian ini perlu dicocokkan petugas dengan kebijakan RS.
- Lama dirawat dipisahkan dari HP: dihitung pada pasien keluar, bukan dijumlah ulang setiap perpindahan.
- Saldo akhir memakai awal + masuk + pindahan - dipindahkan - keluar hidup - kematian, termasuk kematian yang belum terpilah.
- Mapping layanan, Perinatologi, dan override ruangan 320 ke NICU dipertahankan.

## Pemeriksaan
Parser PHP 7.4 dan git diff --check dijalankan. Fixture lintas bulan dan mutasi ditambahkan; PHPUnit belum dieksekusi karena PHP runtime tidak tersedia. Tidak ada pembacaan atau perubahan data pasien/database.

## UAT yang diperlukan
Jalankan tests/Feature/SirsRl32CalculationTest.php pada PHP proyek. Bandingkan Januari 2026 baris Umum dan semua layanan, cek kontinuitas akhir Desember/awal Januari, jumlah masuk/keluar serta pasangan transfer. Pastikan HP sama dengan jumlah rincian kelas. Selisih awal 880 vs 927 belum terbukti selesai; angka 927 tidak di-hardcode. Bed masih master aktif saat ini, bukan snapshot historis. Episode bersamaan atau riwayat keluar tidak lengkap dihentikan agar tidak memilih ruang secara acak.
