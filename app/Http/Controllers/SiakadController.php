<?php

namespace App\Http\Controllers;

use App\Models\Identitas;
use App\Models\Mahasiswa;
use App\Models\Pegawai;
use App\Models\ProgramStudi;
use App\Models\User;
use App\Models\UserRole;
use App\Services\SevimaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Throwable;

class SiakadController extends Controller
{
    public function __construct(protected SevimaService $sevima)
    {
    }

    /*
    |--------------------------------------------------------------------------
    | LOGIN GOOGLE
    |--------------------------------------------------------------------------
    */

    public function cekMahasiswa($nim="")
    {

        $response = $this->sevima->get('/siakadcloud/v1/mahasiswa', [
            'f-nim' => $nim
        ]);

        // dd($response);

        // if (!$response['success']) {
        //     return response()->json([
        //         'status' => true,
        //         'message' => "Nim {$nim} tidak ditemukan",
        //         'data' => [],
        //     ]);
        // }

        // $attributes = $response['data']['attributes'] ?? null;

        return response()->json([
            'status' => true,
            'message' => 'Login successful',
            'data' => $response,
        ]);
    }

}
