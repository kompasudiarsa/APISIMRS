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
    // Jhon | 2026-12-04 11:33 WITA | TAMBAH: update dua tanggal saja, row lock, snapshot optimistic dan audit satu transaksi.
    public function update(array $input): array
    {
        $db = DB::connection('pgsql');
        return $db->transaction(function () use ($db, $input) {
            $row = $db->table('pasiendaftar_t')->where('kdprofile',1)->where('norec',$input['norec'])->where('statusenabled',true)->lockForUpdate()->first();
            if (!$row || $row->tglclosing !== null || (string)$row->tglregistrasi !== (string)$input['expected_tglregistrasi']
                || (string)$row->tglpulang !== (string)($input['expected_tglpulang'] ?? '')) throw new \DomainException('STALE_REGISTRATION',409);
            ToolsItClosingDates::validate($row->tglregistrasi, $input['tglpulang'], $input['tglclosing']);
            $auditId = (string) \Illuminate\Support\Str::uuid();
            $db->table('tools_it_closing_audits')->insert([
                'id'=>$auditId, 'registration_norec'=>$row->norec, 'actor_id'=>$input['actor_id'],
                'old_tglpulang'=>$row->tglpulang, 'old_tglclosing'=>$row->tglclosing,
                'new_tglpulang'=>$input['tglpulang'], 'new_tglclosing'=>$input['tglclosing'],
                // Jhon | 2026-12-04 11:38 WITA | UBAH: simpan alasan nyata petugas bersama snapshot dan aktor audit.
                'reason'=>trim($input['reason']), 'created_at'=>Carbon::now('Asia/Makassar')->format('Y-m-d H:i:s'),
            ]);
            $affected = $db->table('pasiendaftar_t')->where('kdprofile',1)->where('norec',$row->norec)->where('statusenabled',true)->whereNull('tglclosing')
                ->update(['tglpulang'=>$input['tglpulang'],'tglclosing'=>$input['tglclosing']]);
            if ($affected !== 1) throw new \DomainException('STALE_REGISTRATION',409);
            return ['updated'=>true, 'audit_id'=>$auditId];
        });
    }
}
