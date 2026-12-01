<!-- Jhon | 2026-11-30 11:42 WITA | TAMBAH: kontrak migrasi sumber surat kontrol, bukan pemindahan semua backend. -->
# Migrasi sumber surat kontrol ke API-SIMRS

Status: kode dan pemanggil khusus surat kontrol dipindahkan; belum deployment/restart/clear cache atau uji database RS. Backend simrsbm-tm tidak diedit/dihapus. Tidak melakukan transaksi BPJS atau mutasi data pasien.

## Sumber dan tujuan

Backend acuan `/mnt/www/simrsbm-tm/backend`:
- `EMR/ProfilePasienCtrl::getRiyawatKontrol` (`pasien/get-riwayat-kontrol`; beda dari getRiwayatKontrol tanpa tanda hubung).
- `Registrasi/RegistrasiRuanganCtrl::listRuanganRJ`, `listRuanganRJSemua`, `listDokterPagingKontrol`.
- `Sysadmin/MasterJadwalDokterCtrl::masterJadwalDokter`.

API baru `GET /api/service/monitoring/surat-kontrol/{resource}`, resource dibatasi `riwayat|poli|dokter|jadwal`; middleware `api.signature`, throttle60/menit. Controller `MonitoringSuratKontrolController`, query `MonitoringSuratKontrolService`. Koneksi `pgsql`, profil1 mengikuti endpoint API RS existing; bukan profil dari browser. Hanya SELECT; tidak menyimpan dokumen atau reservasi.

| Resource | Parameter | Payload di response |
|---|---|---|
| riwayat | dari,sampai (Y-m-d), kategori=tglentri/tglreservasi; isAllPeriode=undefined/false/0 | riwayat array, nobpjs kosong (lookup registrasi individual tidak diperlukan list) |
| poli | query opsional, semua=0/1 | ruangan_RJ,idDepartemenRJ |
| dokter | name opsional, limit1..1000 | dokter,kdPsikologDokter |
| jadwal | objectruanganfk,tglAwal,tglAkhir,objectpegawaifk opsional | data |

Envelope tetap `metaData.code/message` dan `response`. Semua hasil private/no-store. Validasi422 JSON; sumber gagal503 JSON tanpa SQL/identitas/kredensial. Respons HTML/redirect/struktur list hilang tidak diperlakukan sebagai keberhasilan kosong.

## Kontrak yang dipertahankan

- Flag buatsurkon/buatreservasi dari apr, tidak disimpulkan dari nomor surat. Norec riwayat untuk verifikasi tetap rk.norec; norec_apr tetap terpisah.
- Nomor kartu/nama/nomor surat mengikuti COALESCE backend sumber. Kategori tglentri tetap **rk.tglentry**, kategori tglreservasi tetap **apr.tanggalreservasi**. Kolom input tampilan tetap **apr.tglinput**; label tanggal yang diminta sebelumnya tidak mengubah sumber query.
- Status enabled dan profil reservasi; nomor reservasi bukan '-'. Join rk/pasien juga dibatasi profil1. Riwayat hanya memproyeksikan field list monitoring, bukan alamat/telepon/diagnosis/isi respons BPJS mentah. Join ke pasiendaftar/jender/kebangsaan dan field medis tidak diperlukan oleh list; tidak disalin. DISTINCT pada proyeksi menyatukan duplikasi join yang tidak berbeda pada field yang dipakai monitoring. Cardinality dan schema tetap perlu dicocokkan pada RS.
- Sumber poli lama list-semua memuat semua ruangan aktif (bukan dipaksa hanya departemen RJ); semantik tersebut dipertahankan. Mode biasa limit25, semua tanpa limit25. ID ruangan SIMRS tidak digabung karena kode BPJS sama.
- Dokter memakai setting kdPsikologDokter, aktif/profil1; field id,nama,namalengkap,kddokterbpjs saja. Jadwal mempertahankan tanggal DD-MM-YYYY, kuota, status praktek, ID dokter dan ruangan; query dibatasi aktif dan tanggal/poli.

## Pemanggil dan cakupan

`monitoringbpjs/app/Services/SuratKontrolSimrsClient` memakai konfigurasi existing services.api_simrs.base_url/token/secret (API_BASE_URL/API_TOKEN/API_SECRET). Tidak membaca/menyalin kredensial backend lama. Canonical URI termasuk prefix URL dan query urutan aktual; nonce acak, timeout60, connect_timeout5, redirect nonaktif.

Hanya `BpjsAntreanMonitorController::cekSuratKontrol` dan opsi `SuratKontrolCreateController::options` dialihkan. Client khusus mewarisi normalisasi master existing, bukan mengubah shared SimrsRiwayatKontrolService/SimrsApiService/SimrsJadwalDokterService. Dashboard, antrean, login, halaman jadwal dan pemakai lama lain tetap. BPJS VClaim, transaksi store, penanda Ya/Tidak, filter/count, ekspor dan tombol Buat Surkon yang tersembunyi tidak diubah.

## Verifikasi

`tests/Standalone/surat-kontrol-migration.php`: 23 assertion PHP asli via runtime WebAssembly terisolasi; client HTTP fake, query builder DB fake, controller/validator dan VerifyApiSignature asli. Meliputi4 resource, field flag/tanggal, scope query, dua poli berkode BPJS sama, limit, validasi rentang, HTTP HTML/redirect/forbidden/struktur cacat, sanitasi sumber gagal, autentikasi tanpa header, query tampering, replay, dan route registered dengan middleware. Tidak bootstrap .env dan tidak terhubung database/BPJS. Parser API PHP7.3 dan monitoring PHP7.4 lolos; monitoring existing memakai arrow function sehingga parser7.3 tidak sesuai kode lamanya. Pemeriksaan parser bukan PHP host/database RS.

## UAT live yang masih diperlukan

1. Sajikan route/controller/service API dan client/controller monitoring versi ini secara bersamaan. Pastikan API_BASE_URL benar dari runtime PHP monitoring (127.0.0.1 menunjuk runtime itu sendiri), token/secret cocok dan jam server sinkron. Tidak perlu mengubah endpoint fitur lain.
2. Buka halaman Surat Kontrol: tanggal kontrol serta tanggal input, hasil kosong valid dan hasil berisi. Bandingkan field nomor, flag, jumlah/baris dengan backend lama pada periode sama; jangan bagikan identitas pasien ke grup.
3. Pastikan filter status, hitungan kartu unik, infinite scroll, cetak/Excel dan penanda Ya/Tidak tetap. Buat Surkon tetap tidak muncul. Jangan kirim transaksi BPJS untuk tes ini.
4. Bila API tidak tersedia, tampil kode kegagalan sumber dan ekspor ditolak, bukan menyatakan tidak ada pasien/surat. Bila503 SURKON_SOURCE_UNAVAILABLE, periksa schema/setting di server RS; migrasi ini belum membuktikan penyebab500 sebelumnya.

Cadangan file existing sebelum edit: `/tmp/surkon-api-migration-20261130T033917/`. Rollback terarah: cadangkan keadaan sekarang, pulihkan hanya2 controller monitoring dan routes/api.php dari folder itu; file service/controller baru kemudian tidak terpakai. Jangan git reset dan jangan mengubah data. Endpoint lama tetap tersedia.

<!-- Jhon | 2026-11-30 14:00 WITA | TAMBAH: registrasi terkait surat kontrol, status terkini. -->
## Enrichment registrasi pasien

API history kini menggabungkan `apr.norec -> pasiendaftar_t.antrianpasienregistrasifk`, registrasi aktif profil1. Query batch maksimal500 kunci, bukan query per surat. Episode pemeriksaan aktif/profil1 melalui `antrianpasiendiperiksa_t.noregistrasifk`, dibatasi ID poli reservasi. Tidak join langsung one-to-many ke list surat: jumlah baris riwayat dipertahankan. Lebih dari satu registrasi aktif untuk reservasi sama menghasilkan AMBIGU, tanpa memilih registrasi pertama/terakhir secara acak. Registrasi batal/nonaktif tidak dipilih.

Tambahan field: `registrasi_status` (code,label,isclosing), `jumlah_registrasi_terkait`, `norec_pd`, `noregistrasi`, `tglregistrasi`, `tglclosing`, `isclosing`. Status ini **terkini saat request**, bukan snapshot historis ketika surat diinput; tidak menulis ke database. `tglinput` dan kategori tanggal surat tetap tidak berubah.

Prioritas: AMBIGU bila registrasi ganda; BELUM_REGISTRASI bila tidak ada registrasi aktif; CLOSING jika isclosing true atau tglclosing terisi; SELESAI jika isasmed pada registrasi atau iscppt_dokter pada episode poli; SEDANG_DIPERIKSA jika istindakan pada registrasi/iskonsul pada episode poli; lainnya BELUM_DIPERIKSA berlabel 'Belum tercatat diperiksa'. Acuan klasifikasi adalah alur status antrean existing di ReservasiController/SIMRSController. Flag registrasi isasmed/istindakan memang berlaku pada registrasi, sedangkan CPPT/konsul episode dibatasi poli; status selesai administratif ini bukan pengesahan kelengkapan medis.

Monitoring meneruskan registrasi_status,noregistrasi,isclosing dan menampilkan label Pelayanan terpisah dari status pencocokan surat BPJS. Respons versi lama menampilkan 'Status registrasi belum tersedia', tidak dipaksa belum diperiksa. Tidak mengubah filter/count pencocokan BPJS maupun memaksa registrasi baru.

Verifikasi: 33 assertion migrasi/klasifikasi dummy via PHP WebAssembly (termasuk enrichment melalui client signature), parser dan kompilasi Blade. Database RS dan UAT live belum dilakukan; perlu cocokkan satu sampel setiap status pada SIMRS, uji reservasi dengan registrasi ganda/nonaktif dan poli berbeda. Cadangan sebelum perubahan: `/tmp/surkon-registration-20261130T135954/`.

## Koreksi join registrasi — 30 November 2026
Menggantikan enrichment FK reservasi: kandidat dipilih berdasarkan `pd.nocmfk = apr.nocmfk` dan tanggal kalender `pd.tglregistrasi = apr.tglinput` (jam diabaikan). Filter tanggal daftar tidak diubah. Registrasi aktif profil 1 harus berada pada ruangan terakhir dengan departemen dalam setting `kdDepartemenRawatJalanFix`; registrasi rawat inap tidak menjadi kandidat. Maksimal 300 pasangan per query; episode diambil batch. Nol kandidat tidak diberi status pemeriksaan perkiraan; lebih dari satu kandidat ditandai ambigu tanpa menggandakan baris. Identitas/tanggal input kosong ditandai data pencocokan belum lengkap. Status tetap terkini, bukan historis. 40 assertion integrasi dummy lolos; database RS belum diuji.

## Mode gap registrasi terisolasi — 30 November 2026
GET bertanda tangan `/api/service/monitoring/surat-kontrol/registrasi-gap`: `dari`, `sampai` (maksimal 31 tanggal kalender inklusif), `mode=TANPA_RESERVASI|TANPA_SURAT`, `page` mulai 1. Sumber pd aktif profil1, ruangan terakhir dalam setting RJ, kelompok BPJS; RI tidak masuk. Pasangan `nocmfk` dan tanggal `apr.tglinput = pd.tglregistrasi`. TANPA_RESERVASI: NOT EXISTS APR aktif dengan nomor reservasi bukan kosong/strip. TANPA_SURAT: NOT EXISTS APR aktif yang memiliki nomor surat apr.nosuratkontrol atau rk.nosurat profil1. Tidak mengklaim tidak ada di BPJS. Kelompok bisa tumpang tindih. Riwayatkontrol mengikuti field kontrak lama; tidak menebak kolom status tambahan.
Mode dipilih melalui Mode Data pada layar surat, menampilkan layar registrasi terpisah. Periode berubah makna menjadi tanggal registrasi dan diberi label eksplisit. Semua status pelayanan ditampilkan; filter closing/surat/poli/pengecualian mode lama tidak diterapkan. 50 baris per halaman, total sebelum pagination; tidak ada ekspor atau aksi verifikasi pada mode baru. Kembali melalui link laporan surat. Jalur lama tidak memanggil endpoint baru.
Bukti lokal: 40 assertion integrasi lama lolos; query history dan badan controller rekonsiliasi lama identik dengan backup sebelum patch (tambahan hanya guard opt-in). 17 assertion query/status baru, 3 validasi endpoint, 3 state render (data/kosong/gagal) lolos. SQL dikompilasi dengan koneksi dummy; belum dieksekusi pada DB RS. UAT: gunakan periode pendek, pilih masing-masing mode; cocokkan agregat dengan SIMRS. Kembali ke mode surat dan bandingkan periode/filter sama. Jangan menganggap data kosong sebagai gagal API. Deploy route/controller/service API beserta client/controller/view monitoring, bukan monitoring saja.
