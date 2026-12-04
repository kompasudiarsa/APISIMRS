<?php
namespace App\Http\Controllers\Api\Service;
use App\Http\Controllers\Controller;
use App\Services\ToolsItClosingService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
// Jhon | 2026-12-04 11:23 WITA | TAMBAH: lookup read-only melalui POST bertanda tangan; RM tidak masuk URL.
class ToolsItClosingController extends Controller
{
    public function search(Request $request, ToolsItClosingService $service)
    {
        // Jhon | 2026-12-04 11:29 WITA | UBAH: format RM bertitik seperti 22.74.49 tetap dicocokkan persis.
        $validator = Validator::make($request->all(), ['nocm'=>'required|string|max:30|regex:/^[0-9]+(?:\.[0-9]+)*$/', 'page'=>'nullable|integer|min:1|max:100000']);
        if ($validator->fails()) return response()->json(['message'=>'No. rekam medis atau halaman tidak valid.'],422);
        $input = $validator->validated();
        try { return response()->json(['metaData'=>['code'=>200], 'response'=>$service->search($input['nocm'], (int)($input['page'] ?? 1))])->header('Cache-Control','private, no-store'); }
        catch (\Throwable $e) { return response()->json(['message'=>'Data registrasi SIMRS belum dapat dibaca.'],503)->header('Cache-Control','private, no-store'); }
    }
    // Jhon | 2026-12-04 11:33 WITA | TAMBAH: input update whitelist, JSON aman, konflik dibedakan dari gagal sumber.
    public function update(Request $request, ToolsItClosingService $service)
    {
        $validator = Validator::make($request->all(), [
            'norec'=>'required|string|max:64|regex:/^[a-zA-Z0-9-]+$/',
            'expected_tglregistrasi'=>'required|date_format:Y-m-d H:i:s',
            'expected_tglpulang'=>'nullable|date_format:Y-m-d H:i:s',
            'tglpulang'=>'required|date_format:Y-m-d H:i:s', 'tglclosing'=>'required|date_format:Y-m-d H:i:s',
            // Jhon | 2026-12-04 11:59 WITA | UBAH: alasan wajib, termasuk menolak teks whitespace saja.
            'reason'=>['required','string','max:1000','regex:/\S/u'],
            'actor_id'=>'required|string|max:100',
        ]);
        if ($validator->fails()) return response()->json(['message'=>'Parameter tanggal tidak valid.'],422);
        try { return response()->json(['metaData'=>['code'=>200], 'response'=>$service->update($validator->validated())])->header('Cache-Control','private, no-store'); }
        catch (\DomainException $e) { $code = $e->getCode() === 409 ? 409 : 422; return response()->json(['message'=>$code === 409 ? 'Data sudah berubah. Cari ulang.' : 'Urutan tanggal tidak valid.'], $code); }
        catch (\Throwable $e) { return response()->json(['message'=>'Perubahan belum tersimpan. Periksa kesiapan sumber dan tabel audit.'],503); }
    }
}
