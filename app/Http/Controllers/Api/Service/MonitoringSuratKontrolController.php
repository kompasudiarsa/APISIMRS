<?php
namespace App\Http\Controllers\Api\Service;
use App\Http\Controllers\Controller;
use App\Services\MonitoringSuratKontrolService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
// Jhon | 2026-11-30 11:39 WITA | TAMBAH: endpoint hanya baca, whitelist input dan JSON gagal aman; mewarisi api.signature.
class MonitoringSuratKontrolController extends Controller
{
    public function show(Request $r,string $resource,MonitoringSuratKontrolService $s)
    {
        $rules=[
            'registrasi-gap'=>['dari'=>'required|date_format:Y-m-d','sampai'=>'required|date_format:Y-m-d|after_or_equal:dari|before_or_equal:'.date('Y-m-d',strtotime((string)$r->input('dari').' +30 days')),'mode'=>'required|in:TANPA_RESERVASI,TANPA_SURAT','page'=>'nullable|integer|min:1|max:100000'],
            'riwayat'=>['dari'=>'required|date_format:Y-m-d','sampai'=>'required|date_format:Y-m-d|after_or_equal:dari','kategori'=>'required|in:tglentri,tglreservasi','isAllPeriode'=>'nullable|in:undefined,false,0'],
            'poli'=>['query'=>'nullable|string|max:120','semua'=>'nullable|boolean'],
            'dokter'=>['name'=>'nullable|string|max:120','limit'=>'nullable|integer|min:1|max:1000'],
            'jadwal'=>['objectruanganfk'=>'required|integer|min:1','objectpegawaifk'=>'nullable|integer|min:1','tglAwal'=>'required|date_format:Y-m-d','tglAkhir'=>'required|date_format:Y-m-d|after_or_equal:tglAwal'],
        ];
        if (!isset($rules[$resource])) return response()->json(['metaData'=>['code'=>404,'message'=>'Layanan tidak ditemukan.']],404);
        $validator=Validator::make($r->all(),$rules[$resource]);
        if ($validator->fails()) return response()->json(['metaData'=>['code'=>422,'message'=>'Parameter surat kontrol tidak valid.'],'errors'=>$validator->errors()],422);
        $methods=['registrasi-gap'=>'registrationGaps','riwayat'=>'history','poli'=>'rooms','dokter'=>'doctors','jadwal'=>'schedules'];
        try {return response()->json(['metaData'=>['code'=>200,'message'=>'Success'],'response'=>$s->{$methods[$resource]}($validator->validated())])->header('Cache-Control','private, no-store');}
        catch (\Throwable $e) {
            // Jangan mencatat exception SQL, binding, identitas pasien atau kredensial.
            \Illuminate\Support\Facades\Log::warning('Surat kontrol API read failed',['resource'=>$resource,'type'=>class_basename($e)]);
            return response()->json(['metaData'=>['code'=>503,'message'=>'Sumber SIMRS untuk surat kontrol belum dapat dibaca.'],'error_code'=>'SURKON_SOURCE_UNAVAILABLE'],503)->header('Cache-Control','private, no-store');
        }
    }
}
