-- Jhon | 2026-11-29 12:16 WITA | TAMBAH: audit agregat baca-saja untuk episode terminal JEPUN305.
-- Jalankan di PostgreSQL dengan binding :tahun, :bulan, :kdprofile sesuai laporan.
-- Hanya SELECT; tidak mengubah data. Tidak menghasilkan identitas/tanggal pasien.
-- Hasil hanya kandidat diagnosis, bukan pembenaran mengubah tanggal atau membuang pasien.
WITH periode AS (
    SELECT make_date(CAST(:tahun AS integer), CAST(:bulan AS integer), 1)::timestamp AS awal,
           (make_date(CAST(:tahun AS integer), CAST(:bulan AS integer), 1) + interval '1 month')::timestamp AS akhir,
           CAST(:kdprofile AS integer) AS profil
), departemen AS (
    SELECT trim(d.id) AS id
    FROM settingdatafixed_m s CROSS JOIN periode p
    CROSS JOIN LATERAL unnest(string_to_array(s.nilaifield::text, ',')) AS d(id)
    WHERE s.kdprofile=p.profil AND s.statusenabled=TRUE AND s.namafield='KdListDepartemen'
), sumber AS (
    SELECT a.norec, a.noregistrasifk, a.tglmasuk, a.tglkeluar, a.objectruanganfk,
           COALESCE(pd.tglmeninggal,pd.tglpulang) AS keluar_rs,
           p.profil,
           LEAST(p.akhir, (CURRENT_TIMESTAMP AT TIME ZONE 'Asia/Makassar')) AS cutoff,
           row_number() OVER (PARTITION BY a.noregistrasifk ORDER BY a.tglmasuk DESC, a.norec) AS urutan
    FROM antrianpasiendiperiksa_t a
    JOIN pasiendaftar_t pd ON pd.norec=a.noregistrasifk
    JOIN ruangan_m r ON r.id=a.objectruanganfk
    CROSS JOIN periode p
    WHERE a.kdprofile=p.profil AND pd.kdprofile=p.profil
      AND a.statusenabled=TRUE AND pd.statusenabled=TRUE
      AND r.objectdepartemenfk::text IN (SELECT id FROM departemen)
      AND a.tglmasuk<p.akhir
      AND (COALESCE(pd.tglmeninggal,pd.tglpulang) IS NULL OR COALESCE(pd.tglmeninggal,pd.tglpulang)>=p.awal)
), masalah AS (
    SELECT * FROM sumber
    WHERE urutan=1 AND objectruanganfk=305
      AND tglkeluar IS NOT NULL AND tglkeluar<cutoff
      AND keluar_rs IS NOT NULL AND tglkeluar<keluar_rs
), audit AS (
    SELECT m.*,
        EXISTS (SELECT 1 FROM antrianpasiendiperiksa_t n
                WHERE n.noregistrasifk=m.noregistrasifk AND n.norec<>m.norec
                  AND n.tglmasuk>=m.tglkeluar AND n.tglmasuk<=m.keluar_rs) AS ada_lanjutan,
        EXISTS (SELECT 1 FROM antrianpasiendiperiksa_t n
                LEFT JOIN ruangan_m r ON r.id=n.objectruanganfk
                WHERE n.noregistrasifk=m.noregistrasifk AND n.norec<>m.norec
                  AND n.tglmasuk>=m.tglkeluar AND n.tglmasuk<=m.keluar_rs
                  AND n.kdprofile=m.profil AND n.statusenabled=TRUE
                  AND r.id IS NOT NULL
                  AND r.objectdepartemenfk::text IN (SELECT id FROM departemen)) AS lanjutan_aktif_dalam_cakupan,
        EXISTS (SELECT 1 FROM antrianpasiendiperiksa_t n
                JOIN ruangan_m r ON r.id=n.objectruanganfk
                WHERE n.noregistrasifk=m.noregistrasifk AND n.norec<>m.norec
                  AND n.tglmasuk>=m.tglkeluar AND n.tglmasuk<=m.keluar_rs
                  AND n.kdprofile=m.profil AND n.statusenabled=TRUE
                  AND (r.objectdepartemenfk IS NULL OR r.objectdepartemenfk::text NOT IN (SELECT id FROM departemen))) AS lanjutan_di_luar_departemen
    FROM masalah m
), kategori AS (
    SELECT CASE
        WHEN lanjutan_aktif_dalam_cakupan THEN 'ADA_LANJUTAN_AKTIF_PERIKSA_BATAS_BULAN_URUTAN'
        WHEN lanjutan_di_luar_departemen THEN 'ADA_LANJUTAN_DI_LUAR_DEPARTEMEN'
        WHEN ada_lanjutan THEN 'ADA_LANJUTAN_PERIKSA_STATUS_PROFIL_MASTER_RUANGAN'
        ELSE 'TIDAK_ADA_LANJUTAN_PERIKSA_TANGGAL_KELUAR_DAN_RIWAYAT'
        END AS alasan
    FROM audit
)
SELECT alasan, COUNT(*) AS jumlah_registrasi
FROM kategori GROUP BY alasan ORDER BY alasan;
