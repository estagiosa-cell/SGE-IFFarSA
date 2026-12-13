<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\EmailLog;
use App\Models\Internship;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\Request;
use Illuminate\View\View;

class EmailLogController extends Controller
{
    use AuthorizesRequests;

    /**
     * Exibe a listagem dos logs de e-mail.
     *
     * @return View
     */
    public function index(Request $request)
    {
        $this->authorize('is-admin');

        $query = EmailLog::query()
            ->with('internship:id,student_name')
            ->orderBy('created_at', 'desc');

        // Busca pelo nome do aluno usando o scope Searchable em uma única query
        $search = $request->input('search');

        if (filled($search)) {
            $query->whereHas('internship', function ($q) use ($search) {
                $q->search($search, ['student_name'], false);
            });
        }

        $logs = $query->paginate(100)->withQueryString();

        return view('admin.email-logs.index', compact('logs'));
    }
}
