<?php
namespace App\Services;
use Illuminate\Support\Facades\DB;
// Jhon | 2026-11-30 11:39 WITA | TAMBAH: adapter baca-saja kontrak surat kontrol dari backend simrsbm-tm; koneksi pgsql/profil1 seperti API existing.
class MonitoringSuratKontrolService
{
    private function db() { return DB::connection('pgsql'); }
    private function setting(string $key): array
    {
        $value=$this->db()->table('settingdatafixed_m')->where('kdprofile',1)->where('statusenabled',true)->where('namafield',$key)->value('nilaifield');
        if (!is_scalar($value) || trim((string)$value)==='') throw new \RuntimeException('SURKON_SETTING_MISSING');
        return array_values(array_filter(array_map('trim',explode(',',(string)$value)),'strlen'));
    }
    public function history(array $v): array
    {
        // Jhon | 2026-11-30 11:39 WITA | TAMBAH: field diproyeksikan dari kontrak list monitoring, tanpa alamat/telepon/diagnosis/response BPJS mentah.
        $q=$this->db()->table('antrianpasienregistrasi_t as apr')
            ->leftJoin('riwayatkontrol_t as rk',function($j){$j->on('apr.norec','=','rk.antrianpasienregistrasifk')->where('rk.kdprofile','=',1);})
            ->leftJoin('pasien_m as pasien',function($j){$j->on('pasien.id','=','apr.nocmfk')->where('pasien.kdprofile','=',1);})
            ->leftJoin('pegawai_m as dokter','dokter.id','=','apr.objectpegawaifk')
            ->join('ruangan_m as ruang','ruang.id','=','apr.objectruanganfk')
            ->leftJoin('kelompokpasien_m as kp','kp.id','=','apr.objectkelompokpasienfk')
            ->where('apr.kdprofile',1)->where('apr.statusenabled',true)->where('apr.noreservasi','!=','-');
        // Jhon | 2026-11-30 11:39 WITA | TAMBAH: semantik tanggal lama dipertahankan: tglentri=rk.tglentry, tglreservasi=apr.tanggalreservasi; tampilan input tetap apr.tglinput.
        $column=$v['kategori']==='tglentri' ? 'rk.tglentry' : 'apr.tanggalreservasi';
        $q->whereDate($column,'>=',$v['dari'])->whereDate($column,'<=',$v['sampai'])->orderBy('rk.tglentry','desc');
        $rows=$q->select([
            'rk.norec','apr.norec as norec_apr','apr.norec as antrianpasienregistrasifk',
            'apr.nocmfk','apr.objectpegawaifk','apr.objectruanganfk','apr.buatreservasi','apr.buatsurkon',
            // Jhon | 2026-12-03 14:56 WITA | TAMBAH: alasan dari bukti reservasi seperti SIMRS; agregasi agar beberapa bukti tidak menggandakan reservasi.
            DB::raw("(SELECT string_agg(DISTINCT nullif(trim(br.alasan), ''), '; ' ORDER BY nullif(trim(br.alasan), '')) FROM buktireservasi_t br WHERE br.antrianpasienregistrasifk = apr.norec) as alasanreservasi"),
            'rk.nosurat','rk.tglkontrol','rk.tglentry','rk.nosepasal','rk.nokartu',
            'dokter.namalengkap as namadokter','dokter.namalengkap','pasien.nocm','ruang.reportdisplay as poli','ruang.namaruangan',
            'apr.noantrianpoli','apr.noantrian','apr.noreservasi','apr.tanggalreservasi','apr.type','apr.tipepasien','apr.jenis','apr.tglinput','apr.ismobilejkn','kp.kelompokpasien',
            DB::raw('coalesce(apr.namapasien,pasien.namapasien) as namapasien'),
            DB::raw('coalesce(pasien.nobpjs,apr.nobpjs) as nobpjs'),
            DB::raw('coalesce(apr.nosuratkontrol,rk.nosurat) as nosuratkontrol'),
            DB::raw("coalesce(nullif(ruang.kdspesialisbpjs,''),ruang.kdsubspesialisbpjs) as kodepolibpjs")
        ])->distinct()->get();
        // Jhon | 2026-11-30 14:08 WITA | UBAH: enrichment batch nocmfk/tanggal input rawat jalan, tidak menggandakan baris riwayat.
        $rows=$this->withRegistration($rows);
        return ['nobpjs'=>'','riwayat'=>$rows];
    }
    // Jhon | 2026-11-30 13:59 WITA | TAMBAH: status terkini mengikuti acuan antrean SIMRS, bukan snapshot saat input surat.
    public function registrationStatus(?array $registration,array $episodes=[],bool $ambiguous=false): array
    {
        $active=function($v){return in_array($v,[true,1,'1','true','t'],true);};
        if ($ambiguous) return ['code'=>'AMBIGU','label'=>'Registrasi terkait lebih dari satu; perlu diperiksa','isclosing'=>null];
        // Jhon | 2026-12-03 15:13 WITA | UBAH: label BELUM_REGISTRASI menjadi Belum/Tidak Teregistrasi tanpa mengubah kode atau pencocokan.
        if ($registration===null) return ['code'=>'BELUM_REGISTRASI','label'=>'Belum/Tidak Teregistrasi','isclosing'=>null];
        $closed=$active($registration['isclosing'] ?? null) || !empty($registration['tglclosing']);
        if ($closed) return ['code'=>'CLOSING','label'=>'Sudah Closing','isclosing'=>true];
        $done=$active($registration['isasmed'] ?? null);$ongoing=$active($registration['istindakan'] ?? null);
        foreach($episodes as $e){$done=$done || $active($e['iscppt_dokter'] ?? null);$ongoing=$ongoing || $active($e['iskonsul'] ?? null);}
        if ($done) return ['code'=>'SELESAI','label'=>'Selesai diperiksa','isclosing'=>false];
        if ($ongoing) return ['code'=>'SEDANG_DIPERIKSA','label'=>'Sedang diperiksa','isclosing'=>false];
        return ['code'=>'BELUM_DIPERIKSA','label'=>'Belum tercatat diperiksa','isclosing'=>false];
    }

    // Jhon | 2026-11-30 14:05 WITA | UBAH: kunci nocmfk dan tanggal input tampilan (apr.tglinput), tanpa fallback ke tanggal hari ini/tanggal kontrol.
    public function registrationMatchKey($patient,$timestamp): ?string
    {
        if (!is_scalar($patient) || trim((string)$patient)==='' || !is_string($timestamp)) return null;
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})(?:[ T]|$)/',$timestamp,$m) || !checkdate((int)$m[2],(int)$m[3],(int)$m[1])) return null;
        return (string)$patient.'|'.$m[1].'-'.$m[2].'-'.$m[3];
    }

    private function withRegistration($rows)
    {
        $pairs=[];$registrations=collect();$episodes=collect();
        foreach($rows as $row){$key=$this->registrationMatchKey($row->nocmfk ?? null,$row->tglinput ?? null);if($key!==null)$pairs[$key]=[(string)$row->nocmfk,substr($row->tglinput,0,10)];}
        $departments=$pairs ? $this->setting('kdDepartemenRawatJalanFix') : [];
        // Jhon | 2026-11-30 14:05 WITA | UBAH: hanya registrasi aktif di ruangan rawat jalan (setting resmi), rawat inap tidak menjadi kandidat.
        foreach(array_chunk(array_values($pairs),300) as $chunk){
            $query=$this->db()->table('pasiendaftar_t as pd')->join('ruangan_m as rj','rj.id','=','pd.objectruanganlastfk')
                ->where('pd.kdprofile',1)->where('pd.statusenabled',true)->where('rj.kdprofile',1)
                ->whereIn('rj.objectdepartemenfk',$departments)
                ->where(function($q)use($chunk){foreach($chunk as $pair)$q->orWhere(function($same)use($pair){$same->where('pd.nocmfk',$pair[0])->whereDate('pd.tglregistrasi','=',$pair[1]);});});
            $registrations=$registrations->concat($query->get(['pd.norec','pd.nocmfk','pd.noregistrasi','pd.tglregistrasi','pd.isclosing','pd.tglclosing','pd.isasmed','pd.istindakan']));
        }
        foreach(array_chunk($registrations->pluck('norec')->unique()->values()->all(),500) as $chunk){
            $episodes=$episodes->concat($this->db()->table('antrianpasiendiperiksa_t')->where('kdprofile',1)->where('statusenabled',true)
                ->whereIn('noregistrasifk',$chunk)->get(['norec','noregistrasifk','objectruanganfk','iscppt_dokter','iskonsul']));
        }
        $byPatientDate=$registrations->groupBy(function($reg){return $this->registrationMatchKey($reg->nocmfk ?? null,$reg->tglregistrasi ?? null) ?? '__invalid__';});
        $byRegistration=$episodes->groupBy('noregistrasifk');
        return $rows->map(function($row)use($byPatientDate,$byRegistration){
            $key=$this->registrationMatchKey($row->nocmfk ?? null,$row->tglinput ?? null);
            $candidates=$key===null ? collect() : $byPatientDate->get($key,collect())->unique('norec')->values();
            $reg=$candidates->count()===1 ? (array)$candidates->first() : null;
            $apds=$reg ? $byRegistration->get($reg['norec'],collect())->filter(function($e)use($row){return (string)$e->objectruanganfk===(string)$row->objectruanganfk;})->map(function($e){return (array)$e;})->values()->all() : [];
            $status=$key===null ? ['code'=>'DATA_PENCOCOKAN_KOSONG','label'=>'Nocmfk/tanggal input belum lengkap','isclosing'=>null] : $this->registrationStatus($reg,$apds,$candidates->count()>1);
            $row->registrasi_status=$status;$row->registrasi_match_basis='nocmfk+tanggal_input;rawat_jalan';
            $row->jumlah_registrasi_terkait=$candidates->count();
            $row->norec_pd=$reg['norec'] ?? null;$row->noregistrasi=$reg['noregistrasi'] ?? null;
            $row->tglregistrasi=$reg['tglregistrasi'] ?? null;$row->tglclosing=$reg['tglclosing'] ?? null;
            $row->isclosing=$status['isclosing'];
            return $row;
        });
    }

    // Jhon | 2026-11-30 23:30 WITA | TAMBAH: mode terisolasi bersumber registrasi RJ BPJS; NOT EXISTS tidak menggandakan baris.
    public function registrationGaps(array $v): array
    {
        $departments=$this->setting('kdDepartemenRawatJalanFix');
        $q=$this->db()->table('pasiendaftar_t as pd')
            ->join('ruangan_m as ru','ru.id','=','pd.objectruanganlastfk')
            ->join('pasien_m as ps','ps.id','=','pd.nocmfk')
            ->join('kelompokpasien_m as kp','kp.id','=','pd.objectkelompokpasienlastfk')
            ->where('pd.kdprofile',1)->where('pd.statusenabled',true)->where('ru.kdprofile',1)->where('ps.kdprofile',1)->where('kp.kdprofile',1)
            ->whereIn('ru.objectdepartemenfk',$departments)->where('kp.kelompokpasien','ilike','BPJS')
            ->where('pd.tglregistrasi','>=',$v['dari'].' 00:00:00')->where('pd.tglregistrasi','<',date('Y-m-d',strtotime($v['sampai'].' +1 day')).' 00:00:00');
        $mode=$v['mode'];
        $q->whereNotExists(function($sub)use($mode){
            $sub->select(DB::raw('1'))->from('antrianpasienregistrasi_t as gap_apr')
                ->where('gap_apr.kdprofile',1)->where('gap_apr.statusenabled',true)
                ->whereColumn('gap_apr.nocmfk','pd.nocmfk')
                ->whereRaw('CAST(gap_apr.tglinput AS date) = CAST(pd.tglregistrasi AS date)');
            if($mode==='TANPA_RESERVASI')$sub->whereNotNull('gap_apr.noreservasi')->where('gap_apr.noreservasi','!=','-')->whereRaw("trim(gap_apr.noreservasi) <> ''");
            else $sub->where(function($has){
                $has->whereRaw("trim(coalesce(gap_apr.nosuratkontrol,'')) <> ''")
                    ->orWhereExists(function($rk){$rk->select(DB::raw('1'))->from('riwayatkontrol_t as gap_rk')->where('gap_rk.kdprofile',1)->whereColumn('gap_rk.antrianpasienregistrasifk','gap_apr.norec')->whereRaw("trim(coalesce(gap_rk.nosurat,'')) <> ''");});
            });
        });
        $total=(clone $q)->count('pd.norec');$page=(int)($v['page'] ?? 1);$size=50;
        $rows=$q->orderBy('pd.tglregistrasi','desc')->orderBy('pd.norec')->offset(($page-1)*$size)->limit($size)
            ->get(['pd.norec','pd.noregistrasi','pd.tglregistrasi','pd.isclosing','pd.tglclosing','pd.isasmed','pd.istindakan','ps.nocm','ps.namapasien','ru.namaruangan','pd.objectruanganlastfk']);
        $episodes=$rows->isEmpty() ? collect() : $this->db()->table('antrianpasiendiperiksa_t')->where('kdprofile',1)->where('statusenabled',true)->whereIn('noregistrasifk',$rows->pluck('norec')->all())->get(['noregistrasifk','objectruanganfk','iscppt_dokter','iskonsul'])->groupBy('noregistrasifk');
        $rows=$rows->map(function($row)use($episodes){$apds=$episodes->get($row->norec,collect())->filter(function($e)use($row){return (string)$e->objectruanganfk===(string)$row->objectruanganlastfk;})->map(function($e){return (array)$e;})->all();$row->registrasi_status=$this->registrationStatus((array)$row,$apds);return $row;});
        return ['registrasi'=>$rows,'total'=>$total,'page'=>$page,'per_page'=>$size,'mode'=>$mode];
    }

    public function rooms(array $v): array
    {
        $q=$this->db()->table('ruangan_m')->where('kdprofile',1)->where('statusenabled',true);
        if (!empty($v['query'])) $q->where('namaruangan','ilike','%'.$v['query'].'%');
        if (empty($v['semua'])) $q->limit(25);
        return ['idDepartemenRJ'=>$this->setting('kdDepartemenRawatJalanFix'),'ruangan_RJ'=>$q->get(['id','namaruangan','namaruangan as nama','objectdepartemenfk','statusenabled','kdruangan','namaexternal','kdspesialisbpjs','kdsubspesialisbpjs'])];
    }
    public function doctors(array $v): array
    {
        $types=$this->setting('kdPsikologDokter');
        $q=$this->db()->table('pegawai_m')->where('kdprofile',1)->where('statusenabled',true)->whereIn('objectjenispegawaifk',$types);
        if (!empty($v['name'])) $q->where('namalengkap','ilike','%'.$v['name'].'%');
        return ['kdPsikologDokter'=>$types,'dokter'=>$q->limit($v['limit'] ?? 1000)->get(['id','namalengkap','namalengkap as nama','kddokterbpjs'])];
    }
    public function schedules(array $v): array
    {
        $q=$this->db()->table('jadwaldokter_m as jd')->join('ruangan_m as ru','jd.objectruanganfk','=','ru.id')
            ->leftJoin('pegawai_m as pe','jd.objectpegawaifk','=','pe.id')->leftJoin('statuspraktek_m as sp','jd.objectstatuspraktekfk','=','sp.id')
            ->where('jd.kdprofile',1)->where('jd.statusenabled',true)->where('jd.objectruanganfk',$v['objectruanganfk'])
            ->where('jd.tanggal','>=',$v['tglAwal'].' 00:00:00')->where('jd.tanggal','<=',$v['tglAkhir'].' 23:59:59');
        if (!empty($v['objectpegawaifk'])) $q->where('jd.objectpegawaifk',$v['objectpegawaifk']);
        return ['data'=>$q->orderByDesc('jd.id')->get(['jd.id','jd.objectpegawaifk','jd.objectruanganfk','jd.statusenabled','ru.namaruangan','pe.namalengkap','jd.hari','jd.jammulai','jd.jamakhir','jd.keterangan','jd.objectstatuspraktekfk','sp.statuspraktek',DB::raw("to_char(jd.tanggal,'DD-MM-YYYY') as tanggal"),'jd.quota'])];
    }
}
