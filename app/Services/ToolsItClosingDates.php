<?php
namespace App\Services;
use Carbon\Carbon;
// Jhon | 2026-12-04 11:33 WITA | TAMBAH: tanggal WITA berurutan, bukan sebelum registrasi atau di masa depan.
class ToolsItClosingDates
{
    public static function validate(string $registration, string $discharge, string $closing): void
    {
        $reg = Carbon::parse($registration,'Asia/Makassar');
        $out = Carbon::parse($discharge,'Asia/Makassar');
        $close = Carbon::parse($closing,'Asia/Makassar');
        if ($out->lt($reg) || $close->lt($out) || $close->gt(Carbon::now('Asia/Makassar'))) throw new \DomainException('INVALID_DATES',422);
    }
}
