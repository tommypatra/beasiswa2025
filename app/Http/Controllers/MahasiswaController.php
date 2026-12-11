<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\Rumah;
use App\Models\OrangTua;
use App\Models\UserRole;
use App\Models\Identitas;
use App\Models\Mahasiswa;
use App\Models\ProgramStudi;
use Illuminate\Http\Request;
use App\Models\PendidikanAkhir;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use App\Http\Controllers\Controller;
// use Illuminate\Support\Facades\Redis;
use App\Services\SevimaService;
use App\Http\Requests\MahasiswaRequest;
use Illuminate\Support\Facades\Storage;
use App\Http\Resources\MahasiswaResource;
use App\Http\Requests\PendaftaranMahasiswaRequest;
use RuntimeException;
class MahasiswaController extends Controller
{
    public function __construct(protected SevimaService $sevima)
    {
    }

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $dataQuery = Mahasiswa::with(['programstudi.fakultas', 'user', 'user.identitas', 'user.penerima'])->orderBy('program_studi_id', 'asc')->orderBy('nim', 'asc');

        if ($request->filled('search')) {
            $search = $request->search;
            $dataQuery->where(function ($query) use ($search) {
                $query->where('nim', 'like', "%$search%")
                    ->orWhereHas('user', function ($q) use ($search) {
                        $q->where('name', 'like', "%$search%");
                    });
            });
        }

        if ($request->filled('user_id')) {
            $user_id = $request->user_id;
            $dataQuery->where('user_id', $user_id);
        }

        if ($request->filled('mahasiswa_id')) {
            $mahasiswa_id = $request->mahasiswa_id;
            $dataQuery->where('id', $mahasiswa_id);
        }

        $default_limit = env('DEFAULT_LIMIT', 30);
        $limit = $request->filled('limit') ? $request->limit : $default_limit;
        $data = $dataQuery->paginate($limit);
        $resourceCollection = $data->getCollection()->map(function ($item) {
            return new MahasiswaResource($item);
        });
        $data->setCollection($resourceCollection);

        $dataRespon = [
            'status' => true,
            'message' => 'Pengambilan data dilakukan',
            'data' => $data,
        ];
        return response()->json($dataRespon);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(MahasiswaRequest $request)
    {
        try {
            DB::beginTransaction();
            $data_save = $request->validated();
            $data_save['user_id'] = auth()->user()->id;
            $data_save['kartu_mahasiswa'] = upload($request->file('kartu_mahasiswa'), 'kartu_mahasiswa');
            if (!$data_save['kartu_mahasiswa']) {
                throw new \Exception('Gagal mengunggah kartu mahasiswa');
            }

            $data = Mahasiswa::create($data_save);
            DB::commit();
            return response()->json(['status' => true, 'message' => 'data baru berhasil dibuat', 'data' => $data], 201);
        } catch (\Exception $e) {
            DB::rollBack();
            if ($data_save['kartu_mahasiswa'] && Storage::disk('public')->exists($data_save['kartu_mahasiswa'])) {
                Storage::disk('public')->delete($data_save['kartu_mahasiswa']);
            }
            return response()->json(['status' => false, 'message' => 'terjadi kesalahan saat membuat data baru: ' . $e->getMessage()], 500);
        }
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        try {
            $dataQuery = Mahasiswa::with(['programstudi.fakultas', 'user', 'user.identitas'])->where('id', $id)->firstOrFail();
            return response()->json([
                'status' => true,
                'message' => 'Data ditemukan',
                'data' => new MahasiswaResource($dataQuery),
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'status' => false,
                'message' => $e->getMessage(),
                'data' => null,
            ], 404);
        }
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(MahasiswaRequest $request, string $id)
    {
        try {
            DB::beginTransaction();
            $data = Mahasiswa::where('id', $id)->firstOrFail();
            //validasi kepemilikan user
            if (!izinkanAkses("Admin") &&  $data->user_id !== auth()->user()->id) {
                return response()->json(['status' => false, 'message' => 'akses anda ditolak'], 403);
            }

            $data_save = $request->validated();

            if ($request->hasFile('kartu_mahasiswa')) {
                // Hapus file lama jika ada
                if ($data->kartu_mahasiswa && Storage::disk('public')->exists($data->kartu_mahasiswa)) {
                    Storage::disk('public')->delete($data->kartu_mahasiswa);
                }
                $data_save['kartu_mahasiswa'] = upload($request->file('kartu_mahasiswa'), 'kartu_mahasiswa');
                if (!$data_save['kartu_mahasiswa']) {
                    throw new \Exception('Gagal mengunggah kartu mahasiswa');
                }
            }

            $data->update($data_save);
            DB::commit();
            return response()->json(['status' => true, 'message' => 'berhasil diperbarui', 'data' => $data], 200);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['status' => false, 'message' => 'terjadi kesalahan saat memperbarui : ' . $e->getMessage(), 'data' => null], 500);
        }
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        try {
            DB::beginTransaction();
            $data = Mahasiswa::where('id', $id)->firstOrFail();
            //validasi kepemilikan user

            if (!izinkanAkses("Admin") && $data->user_id !== auth()->user()->id) {
                return response()->json(['status' => false, 'message' => 'akses anda ditolak'], 403);
            }

            $data->delete();
            DB::commit();
            return response()->json(null, 204);
            // return response()->json(['status' => true, 'message' => 'hapus data berhasil dilakukan'], 200);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['status' => false, 'message' => 'terjadi kesalahan saat menghapus : ' . $e->getMessage(), 'data' => null], 500);
        }
    }


    public function simpanPendaftaranMahasiswa(PendaftaranMahasiswaRequest $request)
    {
        try {
            DB::beginTransaction();
            $data_save = $request->validated();

            //user
            $respon['user'] = User::create($data_save);
            $data_save['user_id'] = $respon['user']->id;

            //user role
            $data_user_role = [
                'user_id' => $respon['user']->id,
                'role_id' => 2,
            ];
            $respon['user_role'] = UserRole::create($data_user_role);

            //sekolah
            $respon['sekolah'] = PendidikanAkhir::create($data_save);

            //sekolah
            $respon['rumah'] = Rumah::create($data_save);

            //sekolah
            $respon['orang_tua'] = OrangTua::create($data_save);

            //identitas
            $data_save['foto'] = upload($request->file('foto'), 'foto');
            if (!$data_save['foto']) {
                throw new \Exception('Gagal mengunggah foto identitas');
            }

            //cari wilayah identitas
            $data_wilayah = dataWilayah($request->wilayah_desa_id);
            $data_save['desa'] = $data_wilayah['desa'];
            $data_save['kecamatan'] = $data_wilayah['kecamatan'];
            $data_save['kabupaten'] = $data_wilayah['kabupaten'];
            $data_save['provinsi'] = $data_wilayah['provinsi'];
            $respon['identitas'] = Identitas::create($data_save);

            //mahasiswa
            $data_save['kartu_mahasiswa'] = upload($request->file('kartu_mahasiswa'), 'kartu_mahasiswa');
            if (!$data_save['kartu_mahasiswa']) {
                throw new \Exception('Gagal mengunggah kartu mahasiswa');
            }

            $respon['mahasiswa'] = Mahasiswa::create($data_save);

            DB::commit();
            return response()->json(['status' => true, 'message' => 'data baru berhasil dibuat', 'data' => $respon], 201);
        } catch (\Exception $e) {
            DB::rollBack();
            if ($data_save['kartu_mahasiswa'] && Storage::disk('public')->exists($data_save['kartu_mahasiswa'])) {
                Storage::disk('public')->delete($data_save['kartu_mahasiswa']);
            }
            if ($data_save['foto'] && Storage::disk('public')->exists($data_save['foto'])) {
                Storage::disk('public')->delete($data_save['foto']);
            }
            return response()->json(['status' => false, 'message' => 'terjadi kesalahan saat membuat data baru: ' . $e->getMessage()], 500);
        }
    }

    private function sinkronMahasiswaScan(array $data): Mahasiswa
    {
        return DB::transaction(function () use ($data) {

            $nim = trim($data['nim'] ?? '');
            $nama = trim($data['nama'] ?? '');
            $email = strtolower(trim($data['email'] ?? ''));

            // 1. Validasi data SIAKAD
            if (
                !$nim ||
                !$nama ||
                !$email ||
                !filter_var($email, FILTER_VALIDATE_EMAIL) ||
                empty($data['id_program_studi'])
            ) {
                throw new RuntimeException(
                    'Data mahasiswa SIAKAD tidak lengkap atau tidak valid.'
                );
            }

            // 2. Cek mahasiswa di IOSS
            $mahasiswa = Mahasiswa::where('nim', $nim)
                ->lockForUpdate()
                ->first();

            // Jika sudah memiliki user, tidak perlu sinkronisasi ulang
            if ($mahasiswa && $mahasiswa->user_id) {
                return $mahasiswa;
            }

            // 3. Cocokkan program studi SIAKAD dengan IOSS
            $prodi = ProgramStudi::where(
                'sevima_prodi_id',
                $data['id_program_studi']
            )->first();

            if (!$prodi) {
                throw new RuntimeException(
                    'Program studi mahasiswa belum terdaftar di IOSS.'
                );
            }

            // 4. Cari atau buat USER terlebih dahulu
            $user = User::firstOrCreate(
                ['email' => $email],
                [
                    'name' => $nama,
                    'password' => Hash::make(Str::random(64)),
                ]
            );

            // 5. Buat identitas jika belum tersedia
            Identitas::firstOrCreate(
                ['user_id' => $user->id],
                [
                    'tempat_lahir' => null,
                    'inisial' => null,
                    'tanggal_lahir' => null,
                    'jenis_kelamin' => null,
                    'no_hp' => null,
                    'foto' => 'images/user-avatar.png',
                    'alamat' => null,
                    'desa' => null,
                    'kecamatan' => null,
                    'kabupaten' => null,
                    'provinsi' => null,
                    'wilayah_desa_id' => null,
                ]
            );

            // 6. Siapkan data mahasiswa
            $tahunMasuk = !empty($data['id_periode'])
                ? (int) substr($data['id_periode'], 0, 4)
                : null;

            if ($mahasiswa) {

                // Mahasiswa sudah ada tetapi belum memiliki user
                $mahasiswa->update([
                    'user_id' => $user->id,
                    'program_studi_id' => $prodi->id,
                    'tahun_masuk' => $mahasiswa->tahun_masuk
                        ?: $tahunMasuk,
                    'kartu_mahasiswa' => $mahasiswa->kartu_mahasiswa
                        ?: 'images/kartumhs.png',
                ]);

            } else {

                // Mahasiswa benar-benar belum ada
                $mahasiswa = Mahasiswa::create([
                    'nim' => $nim,
                    'user_id' => $user->id,
                    'program_studi_id' => $prodi->id,
                    'kartu_mahasiswa' => 'images/kartumhs.png',
                    'tahun_masuk' => $tahunMasuk,
                ]);
            }

            return $mahasiswa->fresh();
        });
    }


    public function cekNim(Request $request)
    {
        try {

            /*
            |--------------------------------------------------------------------------
            | 1. VALIDASI INPUT
            |--------------------------------------------------------------------------
            */

            $nim = trim($request->input('nim', ''));

            if (empty($nim)) {
                return response()->json([
                    'data' => null,
                    'status' => false,
                    'message' => 'NIM tidak boleh kosong'
                ], 200);
            }


            /*
            |--------------------------------------------------------------------------
            | 2. CEK DATA MAHASISWA DI IOSS
            |--------------------------------------------------------------------------
            */

            $mahasiswa = mahasiswaByNim($request, $nim)->first();


            /*
            |--------------------------------------------------------------------------
            | 3. JIKA TIDAK ADA, CARI DATA DI SIAKAD
            |--------------------------------------------------------------------------
            */

            if (!$mahasiswa) {

                $response = $this->sevima->get(
                    '/siakadcloud/v1/mahasiswa',
                    ['f-nim' => $nim]
                );

                // Ambil atribut mahasiswa dari respons SIAKAD
                $attributes = $response['data']['data'][0]['attributes'] ?? [];

                // Validasi hasil pencarian SIAKAD
                if (
                    empty($attributes['nim']) ||
                    (string) $attributes['nim'] !== $nim
                ) {
                    return response()->json([
                        'data' => null,
                        'status' => false,
                        'message' => 'NIM tidak ditemukan'
                    ], 200);
                }


                /*
                |--------------------------------------------------------------------------
                | 4. SINKRONISASI DATA KE IOSS
                |--------------------------------------------------------------------------
                */

                $this->sinkronMahasiswaScan($attributes);


                /*
                |--------------------------------------------------------------------------
                | 5. AMBIL ULANG DATA MAHASISWA DARI IOSS
                |--------------------------------------------------------------------------
                */

                $mahasiswa = mahasiswaByNim($request, $nim)->first();

                if (!$mahasiswa) {
                    throw new \RuntimeException(
                        'Data mahasiswa gagal disinkronkan ke IOSS.'
                    );
                }
            }


            /*
            |--------------------------------------------------------------------------
            | 6. RESPONSE MAHASISWA
            |--------------------------------------------------------------------------
            */

            return response()->json([
                'data' => new MahasiswaResource($mahasiswa),
                'status' => true,
                'message' => 'Ditemukan untuk ' .
                    ($mahasiswa->user?->email ?? '-') .
                    ' atas nama ' .
                    ($mahasiswa->user?->name ?? '-')
            ], 200);


        } catch (\Throwable $e) {

            report($e);

            return response()->json([
                'data' => null,
                'status' => false,
                'message' => 'Terjadi kesalahan: ' . $e->getMessage()
            ], 500);
        }
    }


}
