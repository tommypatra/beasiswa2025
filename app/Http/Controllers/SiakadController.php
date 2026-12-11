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

    public function cekNimMahasiswa(Request $request): JsonResponse
    {
        $nim = $request->input('nim');

        if (!$nim) {
            return response()->json([
                'status' => false,
                'message' => 'Nim tidak boleh kosong',
                'data' => [],
            ],201);
        }

        $response = $this->sevima->get('/siakadcloud/v1/mahasiswa', [
            'f-nim' => $nim
        ]);

        $data=($response['data']['data'][0]['attributes'])??[];

        if(!$data){
            return response()->json([
                'status' => false,
                'message' => 'Nim tidak ditemukan',
                'data' => [],
            ],201);
        }

        //simpan data ke ioss
        $hasil=$this->sinkronMahasiswaScan($data);

        if(!$hasil) {
            return response()->json([
                'status' => false,
                'message' => 'Data mahasiswa gagal disinkronkan',
                'data' => [],
            ], 201);
        }

        return response()->json([
            'status' => true,
            'message' => 'Simpan data berhasil',
            'data' => $hasil,
        ]);
    }

    protected function sinkronMahasiswaScan(array $data): ?array
    {
        if (
            empty($data['nim']) ||
            empty($data['nama']) ||
            empty($data['id_program_studi'])
        ) {
            return null;
        }

        // Cek apakah mahasiswa sudah ada di IOSS
        $mahasiswa = Mahasiswa::where('nim', $data['nim'])->first();

        if ($mahasiswa) {
            return [
                'mahasiswa_id' => $mahasiswa->id,
                'nim' => $mahasiswa->nim,
                'status' => 'sudah_terdaftar',
            ];
        }

        // Cocokkan prodi SIAKAD dengan IOSS
        $prodi = ProgramStudi::where(
            'sevima_prodi_id',
            $data['id_program_studi']
        )->first();

        if (!$prodi) {
            return null;
        }

        // Insert mahasiswa
        $mahasiswa = DB::transaction(function () use ($data, $prodi) {

            return Mahasiswa::create([
                'nim' => $data['nim'],
                'program_studi_id' => $prodi->id,
                'kartu_mahasiswa' => 'images/kartumhs.png',
                'tahun_masuk' => !empty($data['id_periode'])
                    ? (int) substr($data['id_periode'], 0, 4)
                    : null,
            ]);
        });

        return [
            'mahasiswa_id' => $mahasiswa->id,
            'nim' => $mahasiswa->nim,
            'status' => 'berhasil_disinkronkan',
        ];
    }
}
