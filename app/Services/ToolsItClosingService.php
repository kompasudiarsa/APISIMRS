<?php
namespace App\Services;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
// Jhon | 2026-12-04 11:23 WITA | TAMBAH: pemeriksaan registrasi belum closing berdasarkan RM persis; hanya baca, profil1, tanpa batas rawat inap tambahan.
class ToolsItClosingService
{
    public function search(string $nocm, int $page = 1): array
    {
        $today = Carbon::now('Asia/Makassar')->toDateString();
        $query = DB::connection('pgsql')->table('pasien_m as ps')
            ->join('pasiendaftar_t as pd', 'pd.nocmfk', '=', 'ps.id')
            // Jhon | 2026-12-04 11:38 WITA | TAMBAH: jenis pelayanan dari departemen ruangan terakhir, tanpa menyimpulkan seluruh non-ranap sebagai rajal.
            ->leftJoin('ruangan_m as ru', 'ru.id', '=', 'pd.objectruanganlastfk')
            ->leftJoin('departemen_m as dp', 'dp.id', '=', 'ru.objectdepartemenfk')
            ->where('pd.kdprofile', 1)
            ->whereNull('pd.tglclosing')->where('ps.nocm', $nocm)
            ->where('pd.statusenabled', true)->whereDate('pd.tglregistrasi', '<=', $today);
        $total = (clone $query)->count();
        $rows = $query->select('pd.norec', 'ps.nocm', 'ps.namapasien', 'pd.noregistrasi', 'pd.tglregistrasi', 'pd.tglpulang', 'pd.tglclosing', 'ru.namaruangan', 'dp.namadepartemen as jenis_pelayanan')
            ->orderBy('pd.tglregistrasi', 'desc')->orderBy('pd.norec')->skip(($page-1)*50)->take(50)->get();
        return ['data'=>$rows->toArray(), 'total'=>$total, 'page'=>$page, 'per_page'=>50, 'tanggal_acuan'=>$today];
    }
    // Jhon | 2026-12-04 11:33 WITA | TAMBAH: update dua tanggal saja, row lock dan snapshot optimistic; audit ditangani monitoring.
    public function update(array $input): array
    {
        $db = DB::connection('pgsql');
        return $db->transaction(function () use ($db, $input) {
            $row = $db->table('pasiendaftar_t')->where('kdprofile',1)->where('norec',$input['norec'])->where('statusenabled',true)->lockForUpdate()->first();
            if (!$row || $row->tglclosing !== null || (string)$row->tglregistrasi !== (string)$input['expected_tglregistrasi']
                || (string)$row->tglpulang !== (string)($input['expected_tglpulang'] ?? '')) throw new \DomainException('STALE_REGISTRATION',409);
            ToolsItClosingDates::validate($row->tglregistrasi, $input['tglpulang'], $input['tglclosing']);
            // Jhon | 2026-12-04 12:16 WITA | PINDAH: audit berada di monitoring; API hanya transaksi tanggal SIMRS.
            $affected = $db->table('pasiendaftar_t')->where('kdprofile',1)->where('norec',$row->norec)->where('statusenabled',true)->whereNull('tglclosing')
                ->update(['tglpulang'=>$input['tglpulang'],'tglclosing'=>$input['tglclosing']]);
            if ($affected !== 1) throw new \DomainException('STALE_REGISTRATION',409);
            return ['updated'=>true];
        });
    }
}
