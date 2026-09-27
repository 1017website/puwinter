<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\LeaderboardScore;
use App\Models\StudyHistory;
use App\Models\Tryout;
use App\Models\UserTryoutAttempt;
use App\Models\Notification;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TryoutController extends Controller
{
    // Akun kolektif: attempt yang sedang dikerjakan per tryout di browser ini
    // (tryout_id => attempt_id) dan nama peserta terakhir untuk prefill form.
    private const COLLECTIVE_SESSION_ACTIVE = 'collective_tryout.active';
    private const COLLECTIVE_SESSION_NAME   = 'collective_tryout.participant_name';

    // Daftar tryout
    public function index(Request $request): View
    {
        $filter = $request->get('filter', '');

        $query = Tryout::published()
            ->forUser($request->user())
            ->with(['subject', 'gradeLevel', 'attempts' => fn($q) => $q->where('user_id', auth()->id())]);

        if ($filter === 'gratis') {
            $query->free();
        } elseif ($filter === 'premium') {
            $query->premium();
        }

        $tryouts = $query->get()
            ->filter(fn (Tryout $tryout) => $tryout->isAccessibleBy($request->user()))
            ->values();

        // Stats real dari DB
        $totalSoal      = \App\Models\TryoutQuestion::count();
        $soalDiselesaikan = \App\Models\UserTryoutAttempt::where('user_id', auth()->id())
            ->whereNotNull('submitted_at')
            ->withSum('tryout', 'total_questions') // tidak bisa langsung, pakai alternatif
            ->count(); // jumlah attempt selesai

        // Hitung total soal yang sudah dijawab user (dari attempts)
        $soalDijawab = \App\Models\UserTryoutAttempt::where('user_id', auth()->id())
            ->whereNotNull('submitted_at')
            ->selectRaw('SUM(correct_count + wrong_count + empty_count) as total')
            ->value('total') ?? 0;

        $totalPeserta = \App\Models\UserTryoutAttempt::whereNotNull('submitted_at')
            ->distinct('user_id')->count('user_id');

        $stats = [
            'total_soal'      => $totalSoal,
            'soal_dijawab'    => $soalDijawab,
            'total_tryout'    => $tryouts->count(),
            'total_peserta'   => $totalPeserta,
        ];

        return view('student.tryout.index', compact('tryouts', 'filter', 'stats'));
    }

    // Mulai tryout — buat attempt record
    public function start(Request $request, int $id): View|RedirectResponse
    {
        $tryout = Tryout::published()->with(['gradeLevel', 'questions.subject', 'questions.passage'])->findOrFail($id);

        // Cek akses kelas dari Master Kelas.
        if (!$request->user()->canAccessGradeId($tryout->grade_id)) {
            $gradeName = $tryout->gradeLabel();
            return redirect()->route('student.tryout.index')
                ->with('error', 'Tryout ini untuk ' . $gradeName . ', tidak tersedia untuk kelasmu.');
        }

        // Cek akses program dan tier (gratis/berbayar) sesuai pengaturan tryout.
        if (!$tryout->isAccessibleBy($request->user())) {
            if (($tryout->access_tier ?? 'both') === 'paid' || $tryout->is_premium) {
                return redirect()->route('upgrade.index')
                    ->with('error', 'Tryout ini hanya tersedia untuk peserta berbayar pada program terkait.');
            }

            return redirect()->route('student.program.index')
                ->with('error', 'Daftar ke program terkait terlebih dahulu untuk membuka tryout ini.');
        }

        // Akun kolektif: tiap peserta punya attempt sendiri (per browser).
        if ($request->user()->isCollective()) {
            $attempt = $this->activeCollectiveAttempt($request, $tryout);

            if ($attempt) {
                return view('student.tryout.exam', compact('tryout', 'attempt'));
            }

            return view('student.tryout.participant', [
                'tryout'          => $tryout,
                'participantName' => $request->session()->get(self::COLLECTIVE_SESSION_NAME),
            ]);
        }

        // Cek apakah ada attempt yang belum selesai
        $existingAttempt = UserTryoutAttempt::where('user_id', $request->user()->id)
            ->where('tryout_id', $tryout->id)
            ->whereNull('submitted_at')
            ->latest()
            ->first();

        if ($existingAttempt) {
            return view('student.tryout.exam', [
                'tryout' => $tryout,
                'attempt' => $existingAttempt,
            ]);
        }

        // Buat attempt baru
        $attempt = UserTryoutAttempt::create([
            'user_id' => $request->user()->id,
            'tryout_id' => $tryout->id,
            'started_at' => now(),
        ]);

        return view('student.tryout.exam', compact('tryout', 'attempt'));
    }

    // Akun kolektif: peserta mengisi nama lalu attempt baru dibuat untuknya
    public function storeParticipant(Request $request, int $id): RedirectResponse
    {
        $user   = $request->user();
        $tryout = Tryout::published()->findOrFail($id);

        abort_unless($user->isCollective(), 404);

        if (!$tryout->isAccessibleBy($user)) {
            return redirect()->route('student.tryout.index')
                ->with('error', 'Tryout ini tidak tersedia untuk akun ini.');
        }

        $data = $request->validate([
            'participant_name' => ['required', 'string', 'max:100'],
        ], [
            'participant_name.required' => 'Nama peserta wajib diisi.',
        ]);

        // Peserta di browser ini masih punya tryout yang belum selesai -> lanjutkan saja.
        if (!$this->activeCollectiveAttempt($request, $tryout)) {
            $name = trim(preg_replace('/\s+/', ' ', $data['participant_name']));

            $attempt = UserTryoutAttempt::create([
                'user_id'          => $user->id,
                'tryout_id'        => $tryout->id,
                'participant_name' => $name,
                'started_at'       => now(),
            ]);

            $request->session()->put(self::COLLECTIVE_SESSION_ACTIVE.'.'.$tryout->id, $attempt->id);
            $request->session()->push(UserTryoutAttempt::COLLECTIVE_SESSION_ATTEMPTS, $attempt->id);
            $request->session()->put(self::COLLECTIVE_SESSION_NAME, $name);
        }

        return redirect()->route('student.tryout.start', $tryout->id);
    }

    private function activeCollectiveAttempt(Request $request, Tryout $tryout): ?UserTryoutAttempt
    {
        $attemptId = $request->session()->get(self::COLLECTIVE_SESSION_ACTIVE.'.'.$tryout->id);

        if (!$attemptId) {
            return null;
        }

        return UserTryoutAttempt::where('id', $attemptId)
            ->where('user_id', $request->user()->id)
            ->where('tryout_id', $tryout->id)
            ->whereNull('submitted_at')
            ->first();
    }

    // Submit jawaban
    public function submit(Request $request, int $attemptId): RedirectResponse
    {
        $attempt = UserTryoutAttempt::where('id', $attemptId)
            ->where('user_id', $request->user()->id)
            ->whereNull('submitted_at')
            ->firstOrFail();

        $tryout = $attempt->tryout()->with('questions')->first();
        $answers = $request->input('answers', []);
        $correct = 0;
        $wrong = 0;
        $empty = 0;
        $partial = 0;

        // Akumulator skor utama regular.
        // Skala per soal mengikuti bobot nilai yang diatur admin.
        // Single: benar = bobot, salah/kosong = 0.
        // Multiple: partial proporsional dari bobot soal.
        $rawScore = 0.0;

        // Akumulator skor berbobot kesulitan (info tambahan).
        $weightedRaw = 0.0;
        $weightedMax = 0.0;

        $penaltyPer = 0.0;

        foreach ($tryout->questions as $question) {
            $fullPoint = $question->scoreWeight();
            $userAnswer = $answers[$question->id] ?? null;

            // bobot kesulitan soal saat ini (sebelum statistik diperbarui)
            $weight       = $question->difficultyWeight();
            $weightedMax += $weight;

            // Penilaian terpadu (single & multiple) lewat model.
            $result = $question->grade($userAnswer, $fullPoint, $penaltyPer);
            $status = $result['status'];   // correct | partial | wrong | empty
            $earned = (float) $result['earned'];

            if ($status === 'empty') {
                $empty++;
            } elseif ($status === 'correct') {
                $correct++;
                $rawScore   += $earned;                     // +bobot soal
                $weightedRaw += $weight;                    // bobot penuh
            } elseif ($status === 'partial') {
                $partial++;
                $rawScore   += $earned;                     // pecahan 0..1
                // bobot proporsional terhadap perolehan poin
                $weightedRaw += $weight * ($earned / $fullPoint);
            } else { // wrong
                $wrong++;
                $rawScore   -= $penaltyPer;                 // 0, tidak ada penalti
            }

            // --- Perbarui statistik global soal (rolling, hanya yang dijawab) ---
            $isAnswered = !($status === 'empty');
            if ($isAnswered) {
                // Untuk correct_rate: soal dihitung "benar" hanya jika status correct penuh.
                $isThisCorrect = ($status === 'correct');

                $prevAnswered = (int) $question->answered_count;
                $prevRate     = (float) ($question->correct_rate ?? 0);
                $prevCorrect  = $prevRate / 100 * $prevAnswered;

                $newAnswered = $prevAnswered + 1;
                $newCorrect  = $prevCorrect + ($isThisCorrect ? 1 : 0);
                $newRate     = round($newCorrect / $newAnswered * 100, 2);

                DB::table('tryout_questions')
                    ->where('id', $question->id)
                    ->update([
                        'answered_count' => $newAnswered,
                        'correct_rate'   => $newRate,
                    ]);
            }
        }

        // Skor regular (penentu ranking mode regular). Skor = total poin per soal.
        $score = max(0, round($rawScore, 2));

        // Skor berbobot kesulitan (skala 0..100). Info saja, tidak untuk ranking.
        $weightedScore = $weightedMax > 0
            ? round($weightedRaw / $weightedMax * 100, 2)
            : 0.0;

        // --- Skor IRT ---
        // Bila tryout mode IRT & sudah dikalibrasi, hitung skor IRT sekarang.
        // Bila belum dikalibrasi, irt_score menyusul saat admin menjalankan
        // kalibrasi (bobot baru valid setelah semua peserta selesai).
        $irtScore = null;

        // Kolom penentu ranking: regular -> `score`, irt(terkalibrasi) -> `irt_score`.
        $rankColumn = 'score';
        $rankValue  = $score;

        if ($tryout->isIrt() && $tryout->irt_calibrated) {
            $irtScore   = app(\App\Services\IrtScoringService::class)->scoreFromAnswers($tryout, $answers);
            $rankColumn = 'irt_score';
            $rankValue  = $irtScore;
        }

        // Hitung rank sementara sesuai mode
        $rank = UserTryoutAttempt::where('tryout_id', $tryout->id)
            ->whereNotNull('submitted_at')
            ->where($rankColumn, '>', $rankValue)
            ->count() + 1;

        $attempt->update([
            'submitted_at' => now(),
            'answers' => $answers,
            'score' => $score,
            'correct_count' => $correct,
            'wrong_count' => $wrong,
            'empty_count' => $empty,
            'rank_at_submit' => $rank,
            'weighted_score' => $weightedScore,
            'irt_score' => $irtScore,
            'tab_switch_count' => (int) $request->input('tab_switch_count', 0),
        ]);

        // Skor yang ditampilkan & dipakai leaderboard mengikuti mode aktif.
        $displayScore = ($tryout->isIrt() && $irtScore !== null) ? $irtScore : $score;

        // Catat ke study history (skor mengikuti mode aktif)
        StudyHistory::create([
            'user_id' => $request->user()->id,
            'activity_type' => 'tryout',
            'reference_id' => $tryout->id,
            'reference_type' => Tryout::class,
            'duration_seconds' => now()->diffInSeconds($attempt->started_at),
            'score' => $displayScore,
        ]);

        // Update leaderboard (skor mengikuti mode aktif).
        // Akun kolektif dipakai banyak orang, jadi tidak ikut leaderboard.
        if ($request->user()->isCollective()) {
            $request->session()->forget(self::COLLECTIVE_SESSION_ACTIVE.'.'.$tryout->id);
        } else {
            $this->updateLeaderboard($request->user()->id, $tryout->subject_id, $displayScore);
        }

        // Notifikasi hasil tryout
        $skorLabel = $tryout->isIrt() ? "Skor IRT kamu {$displayScore}" : "Skor kamu {$displayScore}";
        Notification::notify(
            $request->user()->id,
            'tryout',
            'Tryout selesai: ' . $tryout->title
                . ($attempt->participant_name ? ' - ' . $attempt->participant_name : ''),
            "{$skorLabel} (benar {$correct}" . ($partial > 0 ? ", partial {$partial}" : "") . ", salah {$wrong}). Peringkat #{$rank}.",
            route('student.tryout.result', $attempt->id),
            'fa-clipboard-check'
        );

        return redirect()->route('student.tryout.result', $attempt->id);
    }

    // Hasil tryout
    public function result(Request $request, int $attemptId): View
    {
        $attempt = UserTryoutAttempt::where('id', $attemptId)
            ->where('user_id', $request->user()->id)
            ->whereNotNull('submitted_at')
            ->with(['tryout.questions.subject',
                'tryout.questions.passage'])
            ->firstOrFail();

        $totalParticipants = UserTryoutAttempt::where('tryout_id', $attempt->tryout_id)
            ->whereNotNull('submitted_at')
            ->count();

        // Peringkat versi skor berbobot kesulitan (info tambahan)
        $weightedRank = UserTryoutAttempt::where('tryout_id', $attempt->tryout_id)
            ->whereNotNull('submitted_at')
            ->where('weighted_score', '>', $attempt->weighted_score ?? 0)
            ->count() + 1;

        return view('student.tryout.result', compact('attempt', 'totalParticipants', 'weightedRank'));
    }

    private function updateLeaderboard(int $userId, ?int $subjectId, float $score): void
    {
        // Catatan: tidak memakai updateOrCreate dengan DB::raw karena kolom
        // total_score punya cast 'float' — meneruskan Expression ke atribut
        // ber-cast akan error. Pakai query builder langsung (ambil skor tertinggi).
        $existing = LeaderboardScore::where('user_id', $userId)
            ->where('subject_id', $subjectId)
            ->first();

        if ($existing) {
            // Simpan hanya bila skor baru lebih tinggi (best score)
            if ($score > (float) $existing->total_score) {
                LeaderboardScore::where('id', $existing->id)->update([
                    'total_score' => $score,
                    'updated_at'  => now(),
                ]);
            }
        } else {
            LeaderboardScore::insert([
                'user_id'     => $userId,
                'subject_id'  => $subjectId,
                'total_score' => $score,
                'updated_at'  => now(),
            ]);
        }
    }
}
