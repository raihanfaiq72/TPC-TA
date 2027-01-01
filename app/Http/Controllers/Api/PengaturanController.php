<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\AmbangAirService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PengaturanController extends Controller
{
    private const LABEL = [
        'target_bobot_g' => 'Target bobot',
        'do_kritis' => 'Batas kritis oksigen',
        'do_aman' => 'Batas aman oksigen',
        'ph_kritis_min' => 'Batas kritis bawah pH',
        'ph_aman_min' => 'Batas aman bawah pH',
        'ph_aman_maks' => 'Batas aman atas pH',
        'ph_kritis_maks' => 'Batas kritis atas pH',
    ];

    public function __construct(private readonly AmbangAirService $ambang) {}

    public function show(): JsonResponse
    {
        return response()->json([
            'nilai' => $this->ambang->pengaturan(),
            'bawaan' => $this->ambang->bawaan(),
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'target_bobot_g' => ['required', 'numeric', 'between:20,1000'],
            'do_kritis' => ['required', 'numeric', 'between:0.1,14'],
            'do_aman' => ['required', 'numeric', 'max:14', 'gt:do_kritis'],
            'ph_kritis_min' => ['required', 'numeric', 'between:0,14'],
            'ph_aman_min' => ['required', 'numeric', 'max:14', 'gt:ph_kritis_min'],
            'ph_aman_maks' => ['required', 'numeric', 'max:14', 'gt:ph_aman_min'],
            'ph_kritis_maks' => ['required', 'numeric', 'max:14', 'gt:ph_aman_maks'],
        ], [
            'required' => ':attribute wajib diisi.',
            'numeric' => ':attribute harus berupa angka.',
            'between' => ':attribute harus antara :min dan :max.',
            'max' => ':attribute paling besar :max.',
            'do_aman.gt' => 'Batas aman oksigen harus lebih besar dari batas kritisnya (:value mg/L).',
            'gt' => ':attribute harus lebih besar dari :value.',
        ], self::LABEL);

        $data = array_map(floatval(...), $data);
        DB::table('pengaturans')->updateOrInsert(['id' => 1], $data + ['updated_at' => now()]);

        return $this->show();
    }
}
