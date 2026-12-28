<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\TrustedContact;
use App\Models\User;
use App\Services\PlanLimits;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class TrustedContactController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'phone' => ['nullable', 'string', 'max:20'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        /** @var User $actor */
        $actor = Auth::user();
        $family = $actor->family;

        abort_unless($family, 403, 'Data keluarga tidak ditemukan.');

        if ($error = PlanLimits::limitError($family, 'trusted_contacts')) {
            return back()->withErrors(['name' => $error])->withInput();
        }

        $contact = TrustedContact::create($data + [
            'family_id' => $family->id,
            'created_by' => $actor->id,
        ]);

        ActivityLog::record('create_trusted_contact', $actor, $contact);

        return back()->with('success', 'Kontak tepercaya ditambahkan.');
    }

    public function destroy(TrustedContact $trustedContact): RedirectResponse
    {
        /** @var User $actor */
        $actor = Auth::user();

        abort_unless(
            $actor->isAdmin()
                || (int) $trustedContact->family_id === (int) $actor->family_id,
            403,
            'Anda tidak berhak menghapus kontak ini.'
        );

        $trustedContact->delete();

        return back()->with('success', 'Kontak tepercaya dihapus.');
    }
}
