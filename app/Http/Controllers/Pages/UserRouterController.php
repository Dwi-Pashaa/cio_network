<?php

namespace App\Http\Controllers\Pages;

use App\DataTables\Stock\UserRouterDataTable;
use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Models\Router;
use App\Models\User;
use App\Models\UserRouter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Spatie\Permission\Models\Role;

class UserRouterController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        if ($request->ajax()) {
            return (new UserRouterDataTable)->get();
        }

        $router = Router::where('organization_id', Auth::user()->organization_id)->get();
        $users = User::where('organization_id', Auth::user()->organization_id)->get();
        $transferUsers = User::where('organization_id', Auth::user()->organization_id)
            ->where('id', '!=', Auth::id())
            ->orderBy('name')
            ->get();
        $organizations = Organization::all();

        return view("pages.user-router.index", compact("router", "users", "transferUsers", "organizations"));
    }

    public function store(Request $request)
    {
        $validation = Validator::make($request->all(), [
            "user_id" => "required|integer",
            "router_id" => "required|integer",
            "total" => "required|integer|min:1",
        ]);

        if ($validation->fails()) {
            return response()->json(['code' => 400, 'errors' => $validation->errors()]);
        }

        $user = Auth::user();
        $userRole = strtolower($user->roles->first()->name ?? '');

        DB::beginTransaction();

        try {
            if ($userRole !== 'admin') {
                $pengirimRouter = UserRouter::where('user_id', $user->id)
                    ->where('router_id', $request->router_id)
                    ->lockForUpdate()
                    ->first();

                if (!$pengirimRouter) {
                    DB::rollBack();
                    return response()->json([
                        'code' => 404,
                        'status' => 'error',
                        'message' => 'Router tidak ditemukan untuk user login.'
                    ]);
                }

                if ($pengirimRouter->total < $request->total) {
                    DB::rollBack();
                    return response()->json([
                        'code' => 400,
                        'status' => 'error',
                        'message' => 'Jumlah router kamu tidak mencukupi.'
                    ]);
                }

                $pengirimRouter->total -= $request->total;
                $pengirimRouter->save();
            }

            $penerimaRouter = UserRouter::where('router_id', $request->router_id)
                ->where('user_id', $request->user_id)
                ->first();

            if (!$penerimaRouter) {
                UserRouter::create([
                    'user_id' => $request->user_id,
                    'router_id' => $request->router_id,
                    'total' => $request->total,
                    'organization_id' => Auth::user()->organization_id,
                ]);
            } else {
                $penerimaRouter->total += $request->total;
                $penerimaRouter->save();
            }

            DB::commit();

            return response()->json([
                'code' => 200,
                'status' => 'success',
                'message' => 'Berhasil menambahkan data.'
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'code' => 500,
                'status' => 'error',
                'message' => 'Terjadi kesalahan: ' . $e->getMessage()
            ]);
        }
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        $userRouter = UserRouter::with(['user', 'user.roles'])->find($id);

        if (!$userRouter) {
            return response()->json(['code' => 400, 'status' => 'errors', 'message' => 'Data Not Found.']);
        }

        return response()->json(['code' => 200, 'status' => 'success', 'data' => $userRouter]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        $validation = Validator::make($request->all(), [
            "user_id" => "required",
            "router_id" => "required",
            "total" => "required|string",
        ]);

        if ($validation->fails()) {
            return response()->json(['code' => 400, 'errors' => $validation->errors()]);
        }

        $put = $request->all();
        $put['organization_id'] = Auth::user()->organization_id;

        $roles = UserRouter::find($id);

        $roles->update($put);

        return response()->json(['code' => 200, 'status' => 'success', 'message' => 'Berhasil memperbarui data.']);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        $userRouter = UserRouter::find($id);

        if (!$userRouter) {
            return response()->json(['code' => 400, 'status' => 'errors', 'message' => 'Data Not Found.']);
        }

        $userRouter->delete();

        return response()->json(['code' => 200, 'status' => 'success', 'message' => 'Berhasil menghapus data.']);
    }

    public function selectRole(Request $request)
    {
        $role = $request->role;
        $organizationId = Auth::user()->organization_id;

        if (empty($role)) {
            $user = User::where('organization_id', $organizationId)->get();
        } else {
            $user = User::role($role)->where('organization_id', $organizationId)->get();
        }

        if ($user->isEmpty()) {
            return response()->json([
                'code' => 404,
                'status' => 'error',
                'message' => 'Data tidak ditemukan.'
            ]);
        }

        return response()->json([
            'code' => 200,
            'status' => 'success',
            'data' => $user
        ]);
    }

    public function addStore(Request $request)
    {
        $validation = Validator::make($request->all(), [
            "user_router_id" => "required",
            "total_stock"    => "required|min:1",
        ]);

        if ($validation->fails()) {
            return response()->json([
                'code' => 400,
                'errors' => $validation->errors()
            ]);
        }

        $user = Auth::user();
        $userRole = strtolower($user->roles->first()->name ?? '');

        DB::beginTransaction();

        try {
            $data = UserRouter::find($request->user_router_id);

            $selisih = $request->total_stock;

            if ($userRole !== 'admin') {

                $pengirimRouter = UserRouter::where('user_id', $user->id)
                    ->where('router_id', $data->router_id)
                    ->lockForUpdate()
                    ->first();

                if (!$pengirimRouter) {
                    DB::rollBack();
                    return response()->json([
                        'code' => 404,
                        'status' => 'error',
                        'message' => 'Router pengirim tidak ditemukan.'
                    ]);
                }

                if ($pengirimRouter->total < $selisih) {
                    DB::rollBack();
                    return response()->json([
                        'code' => 400,
                        'status' => 'error',
                        'message' => 'Jumlah router pengirim tidak mencukupi.'
                    ]);
                }

                $pengirimRouter->total -= $selisih;
                $pengirimRouter->save();
            }

            $data->total += $request->total_stock;
            $data->organization_id = Auth::user()->organization_id;
            $data->save();

            DB::commit();

            return response()->json([
                'code' => 200,
                'status' => 'success',
                'message' => 'Berhasil update stock.'
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'code' => 500,
                'status' => 'error',
                'message' => 'Terjadi kesalahan: ' . $e->getMessage()
            ]);
        }
    }

    /**
     * Daftar stok router aktif milik user login (total > 0) untuk modal transfer.
     */
    public function myStock()
    {
        $user = Auth::user();

        if (!$user || !$user->can('kirim stock router')) {
            return response()->json([
                'code' => 403,
                'status' => 'error',
                'message' => 'Anda tidak memiliki izin untuk mengirim stock router.'
            ], 403);
        }

        $stocks = UserRouter::with('router')
            ->where('user_id', $user->id)
            ->where('total', '>', 0)
            ->get()
            ->filter(fn($item) => $item->router !== null)
            ->map(fn($item) => [
                'id' => $item->id,
                'router_id' => $item->router_id,
                'router_code' => $item->router->code ?? '',
                'router_name' => $item->router->name ?? '-',
                'total' => (int) $item->total,
            ])
            ->values();

        return response()->json([
            'code' => 200,
            'status' => 'success',
            'data' => $stocks,
        ]);
    }

    /**
     * Transfer stok router berjalan dari user login ke user lain
     * dengan pengurangan saldo pengirim otomatis.
     */
    public function transfer(Request $request)
    {
        $user = Auth::user();

        if (!$user || !$user->can('kirim stock router')) {
            return response()->json([
                'code' => 403,
                'status' => 'error',
                'message' => 'Anda tidak memiliki izin untuk mengirim stock router.'
            ], 403);
        }

        $validation = Validator::make($request->all(), [
            'router_id'   => 'required|integer|exists:router_networks,id',
            'penerima_id' => 'required|integer|exists:users,id|not_in:' . $user->id,
            'jumlah'      => 'required|integer|min:1',
            'catatan'     => 'nullable|string|max:500',
        ], [
            'router_id.required'   => 'Router wajib dipilih.',
            'router_id.exists'     => 'Router tidak ditemukan.',
            'penerima_id.required' => 'User penerima wajib dipilih.',
            'penerima_id.exists'   => 'User penerima tidak ditemukan.',
            'penerima_id.not_in'   => 'Tidak dapat mengirim stock ke akun sendiri.',
            'jumlah.required'      => 'Jumlah unit wajib diisi.',
            'jumlah.integer'       => 'Jumlah unit harus berupa angka.',
            'jumlah.min'           => 'Jumlah unit minimal 1.',
        ]);

        if ($validation->fails()) {
            return response()->json([
                'code' => 400,
                'status' => 'error',
                'errors' => $validation->errors()
            ]);
        }

        $penerima = User::find($request->penerima_id);
        if (!$penerima) {
            return response()->json([
                'code' => 404,
                'status' => 'error',
                'message' => 'User penerima tidak ditemukan.'
            ]);
        }

        if ($user->organization?->type !== 'internal' && $penerima->organization_id !== $user->organization_id) {
            return response()->json([
                'code' => 403,
                'status' => 'error',
                'message' => 'Tidak dapat mengirim stock router ke user dari organisasi lain.'
            ], 403);
        }

        $jumlah = (int) $request->jumlah;

        DB::beginTransaction();

        try {
            $pengirimRouter = UserRouter::with('router')
                ->where('user_id', $user->id)
                ->where('router_id', $request->router_id)
                ->lockForUpdate()
                ->first();

            if (!$pengirimRouter || (int) $pengirimRouter->total < $jumlah) {
                DB::rollBack();
                $sisa = $pengirimRouter ? (int) $pengirimRouter->total : 0;
                return response()->json([
                    'code' => 400,
                    'status' => 'error',
                    'message' => "Saldo stock router Anda tidak mencukupi. Sisa stock saat ini: {$sisa} Unit."
                ]);
            }

            // Kurangi saldo stok pengirim secara otomatis
            $saldoAwalPengirim = (int) $pengirimRouter->total;
            $pengirimRouter->total = $saldoAwalPengirim - $jumlah;
            $pengirimRouter->save();

            // Tambahkan saldo stok ke penerima
            $penerimaRouter = UserRouter::where('user_id', $penerima->id)
                ->where('router_id', $request->router_id)
                ->lockForUpdate()
                ->first();

            if (!$penerimaRouter) {
                $saldoAwalPenerima = 0;
                $penerimaRouter = UserRouter::create([
                    'user_id' => $penerima->id,
                    'router_id' => $request->router_id,
                    'total' => $jumlah,
                    'organization_id' => $penerima->organization_id ?? $user->organization_id,
                ]);
            } else {
                $saldoAwalPenerima = (int) $penerimaRouter->total;
                $penerimaRouter->total = $saldoAwalPenerima + $jumlah;
                $penerimaRouter->save();
            }

            $routerName = $pengirimRouter->router->name ?? ('Router #' . $request->router_id);

            if (function_exists('activity')) {
                activity('stock_router_transfer')
                    ->performedOn($pengirimRouter)
                    ->causedBy($user)
                    ->withProperties([
                        'pengirim_id'          => $user->id,
                        'pengirim_name'        => $user->name,
                        'penerima_id'          => $penerima->id,
                        'penerima_name'        => $penerima->name,
                        'router_id'            => (int) $request->router_id,
                        'router_name'          => $routerName,
                        'jumlah'               => $jumlah,
                        'saldo_awal_pengirim'  => $saldoAwalPengirim,
                        'saldo_akhir_pengirim' => (int) $pengirimRouter->total,
                        'saldo_awal_penerima'  => $saldoAwalPenerima,
                        'saldo_akhir_penerima' => (int) $penerimaRouter->total,
                        'catatan'              => $request->catatan,
                    ])
                    ->log("Transfer {$jumlah} unit {$routerName} dari {$user->name} ke {$penerima->name}");
            }

            DB::commit();

            return response()->json([
                'code' => 200,
                'status' => 'success',
                'message' => "Berhasil mengirim {$jumlah} unit {$routerName} ke {$penerima->name}. Sisa stock Anda: {$pengirimRouter->total} Unit.",
                'data' => [
                    'saldo_akhir_pengirim' => (int) $pengirimRouter->total,
                    'saldo_akhir_penerima' => (int) $penerimaRouter->total,
                ],
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'code' => 500,
                'status' => 'error',
                'message' => 'Terjadi kesalahan saat transfer stock: ' . $e->getMessage()
            ]);
        }
    }
}
