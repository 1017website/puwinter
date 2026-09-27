<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\UserTryoutAttempt;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TryoutHistoryController extends Controller
{
    /**
     * Daftar riwayat pengerjaan tryout milik user (yang sudah disubmit).
     * Akun kolektif: semua peserta tampil dan bisa dicari per nama peserta.
     */
    public function index(Request $request): View
    {
        $isCollective = $request->user()->isCollective();
        $participant  = $isCollective ? trim((string) $request->get('peserta', '')) : '';

        $base = UserTryoutAttempt::where('user_id', $request->user()->id)
            ->whereNotNull('submitted_at')
            ->when($participant !== '', fn ($q) => $q->where('participant_name', 'like', "%{$participant}%"));

        $attempts = (clone $base)
            ->with(['tryout:id,title,slug,subject_id,total_questions', 'tryout.subject:id,name'])
            ->latest('submitted_at')
            ->paginate(15)
            ->withQueryString();

        // Statistik ringkas

        $stats = [
            'total_attempt' => (clone $base)->count(),
            'avg_score'     => round((float) (clone $base)->avg('score'), 1),
            'best_score'    => (float) (clone $base)->max('score'),
            'best_rank'     => (clone $base)->whereNotNull('rank_at_submit')->min('rank_at_submit'),
        ];

        return view('student.tryout-history.index', compact('attempts', 'stats', 'isCollective', 'participant'));
    }
}
