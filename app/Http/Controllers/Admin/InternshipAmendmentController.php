<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\InternshipAmendment;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;

class InternshipAmendmentController extends Controller
{
    use AuthorizesRequests;

    public function destroy(int|string $id): RedirectResponse
    {
        $amendment = InternshipAmendment::with(['internship' => fn ($query) => $query->withTrashed()])
            ->findOrFail($id);
        $this->authorize('update', $amendment->internship);
        $amendment->delete();

        return back()->with('message', 'Aditivo removido com sucesso!')->with('messageType', 'success');
    }

    public function restore(int|string $id): RedirectResponse
    {
        $amendment = InternshipAmendment::withTrashed()
            ->with(['internship' => fn ($query) => $query->withTrashed()])
            ->findOrFail($id);
        $this->authorize('update', $amendment->internship);
        $amendment->restore();

        return back()->with('message', 'Aditivo restaurado com sucesso!')->with('messageType', 'success');
    }
}
