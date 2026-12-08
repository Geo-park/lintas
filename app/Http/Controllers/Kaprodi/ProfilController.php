<?php

namespace App\Http\Controllers\Kaprodi;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ProfilController extends Controller
{
    public function edit(Request $request)
    {
        $user = $request->user();
        $prodi = $user->kaprodiProdi()->firstOrFail();

        return view('kaprodi.profil', compact('user', 'prodi'));
    }

    public function update(Request $request)
    {
        $user = $request->user();
        abort_unless($user->kaprodiProdi()->exists(), 404);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'nip' => ['required', 'regex:/^\d{18}$/'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users')->ignore($user->id)],
            'password' => ['nullable', 'string', 'min:8', 'confirmed'],
            'current_password' => ['nullable', 'string'],
        ], ['nip.regex' => 'NIP harus terdiri dari 18 digit.']);

        $gantiPassword = filled($data['password'] ?? null);
        if (($gantiPassword || $data['email'] !== $user->email)
            && !Hash::check($data['current_password'] ?? '', $user->password)) {
            throw ValidationException::withMessages(['current_password' => 'Masukkan kata sandi saat ini untuk mengubah email atau kata sandi.']);
        }

        DB::transaction(function () use ($user, $data, $gantiPassword) {
            $prodi = $user->kaprodiProdi()->lockForUpdate()->firstOrFail();
            $user->fill(['name' => $data['name'], 'email' => $data['email']]);
            if ($gantiPassword) {
                $user->password = Hash::make($data['password']);
            }
            $user->save();
            $prodi->update(['kaprodi_nama' => $data['name'], 'kaprodi_nip' => $data['nip']]);
        });

        return redirect()->route('kaprodi.profil.edit')->with('success', 'Profil Kaprodi berhasil diperbarui.');
    }
}
