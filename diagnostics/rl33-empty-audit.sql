-- Jhon | 2026-12-02 15:00 WITA | TAMBAH: audit baca-saja RL3.3; hanya agregat, tanpa identitas pasien.
-- Periode screenshot: Desember 2026. Ubah dua tanggal bila mengaudit bulan lain.
WITH period AS (
 SELECT timestamp '2026-12-01 00:00:00' AS awal,
        timestamp '2027-01-01 00:00:00' AS akhir
), setting AS (
 SELECT nilaifield::text AS nilai FROM settingdatafixed_m
 WHERE kdprofile=1 AND statusenabled=true AND namafield='kdLaporanGawatDarurat'
), ids AS (
 SELECT DISTINCT trim(token) AS id
 FROM setting CROSS JOIN LATERAL regexp_split_to_table(nilai, ',') token
 WHERE trim(token) ~ '^[0-9]+$'
), classified AS (
 SELECT k.* FROM kelompoklaporanrl_t k
 WHERE k.statusenabled=true
 AND EXISTS(SELECT 1 FROM ids WHERE ids.id=k.idjenislaporan::text)
), stages AS (
 SELECT k.id,
 EXISTS(SELECT 1 FROM pasiendaftar_t p WHERE p.norec=k.norecpd) AS punya_registrasi,
 EXISTS(SELECT 1 FROM kelompoklaporan_m c WHERE c.id=k.idkonten) AS punya_konten,
 EXISTS(SELECT 1 FROM pasiendaftar_t p JOIN pasien_m m ON m.id=p.nocmfk WHERE p.norec=k.norecpd) AS punya_pasien,
 EXISTS(SELECT 1 FROM pasiendaftar_t p, period t WHERE p.norec=k.norecpd AND p.tglregistrasi>=t.awal AND p.tglregistrasi<t.akhir) AS tanggal_registrasi_dalam_bulan,
 EXISTS(SELECT 1 FROM antrianpasiendiperiksa_t a WHERE a.noregistrasifk=k.norecpd AND a.objectruanganfk=k.idruangan) AS punya_episode_ruangan,
 EXISTS(SELECT 1 FROM antrianpasiendiperiksa_t a, period t WHERE a.noregistrasifk=k.norecpd AND a.objectruanganfk=k.idruangan AND a.tglregistrasi>=t.awal AND a.tglregistrasi<t.akhir) AS tanggal_episode_dalam_bulan,
 EXISTS(SELECT 1 FROM antrianpasiendiperiksa_t a, period t WHERE a.noregistrasifk=k.norecpd AND a.objectruanganfk=k.idruangan AND a.tglmasuk>=t.awal AND a.tglmasuk<t.akhir) AS tanggal_masuk_dalam_bulan
 FROM classified k
)
SELECT
 (SELECT count(*) FROM setting) AS jumlah_setting_aktif_harus_satu,
 (SELECT count(*) FROM ids) AS jumlah_id_laporan_valid,
 count(*) AS klasifikasi_aktif_semua_periode,
 count(*) FILTER(WHERE tanggal_registrasi_dalam_bulan) AS klasifikasi_registrasi_bulan_ini,
 count(*) FILTER(WHERE tanggal_episode_dalam_bulan) AS klasifikasi_episode_bulan_ini,
 count(*) FILTER(WHERE tanggal_masuk_dalam_bulan) AS klasifikasi_tglmasuk_bulan_ini,
 count(*) FILTER(WHERE tanggal_registrasi_dalam_bulan AND NOT punya_episode_ruangan) AS registrasi_bulan_ini_tanpa_episode_ruangan_cocok,
 count(*) FILTER(WHERE tanggal_episode_dalam_bulan AND NOT punya_registrasi) AS episode_bulan_ini_registrasi_tidak_cocok,
 count(*) FILTER(WHERE tanggal_episode_dalam_bulan AND NOT punya_konten) AS episode_bulan_ini_konten_tidak_cocok,
 count(*) FILTER(WHERE tanggal_episode_dalam_bulan AND NOT punya_pasien) AS episode_bulan_ini_pasien_tidak_cocok,
 count(*) FILTER(WHERE tanggal_episode_dalam_bulan AND punya_registrasi AND punya_konten AND punya_pasien) AS klasifikasi_lolos_syarat_laporan
FROM stages;
