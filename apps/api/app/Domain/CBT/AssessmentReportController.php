<?php

namespace App\Domain\CBT;

use App\Http\Controllers\Controller;
use App\Models\ExamAttempt;
use App\Models\ExamPackage;
use App\Models\ExamRoomParticipant;
use App\Models\ExamRoomSession;
use Illuminate\Http\Response;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\StreamedResponse;

#[OA\Tag(
    name: 'Assessment Reports & Exports',
    description: 'Dual Format CBT Reporting: CSV Spreadsheet Streaming & Clean Printable HTML for Berita Acara & Kartu Peserta'
)]
class AssessmentReportController extends Controller
{
    /**
     * Export all exam results as a downloadable CSV stream.
     */
    #[OA\Get(
        path: '/api/v1/assessment/results/{packageId}/export-csv',
        summary: 'Stream exam package results to CSV file',
        tags: ['Assessment Reports & Exports'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'packageId', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'CSV stream returned'),
            new OA\Response(response: 404, description: 'Package not found'),
        ]
    )]
    public function exportResultsCsv(int $packageId): StreamedResponse
    {
        $package = ExamPackage::findOrFail($packageId);
        $fileName = sprintf('Rekap_Nilai_%s_%s.csv', StrSlug($package->name), now()->format('Ymd_His'));

        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$fileName}\"",
            'Pragma' => 'no-cache',
            'Cache-Control' => 'must-revalidate, post-check=0, pre-check=0',
            'Expires' => '0',
        ];

        $callback = function () use ($packageId) {
            $handle = fopen('php://output', 'w');
            // Write UTF-8 BOM for Excel compatibility
            fprintf($handle, chr(0xEF).chr(0xBB).chr(0xBF));

            // Header row
            fputcsv($handle, [
                'Rank',
                'ID Siswa',
                'Nama Siswa',
                'Email',
                'Program',
                'Paket Ujian',
                'Mode Penskoran',
                'Skor Total',
                'Jawaban Benar',
                'Jawaban Salah',
                'Jawaban Kosong',
                'Durasi (Menit)',
                'Status Ujian',
                'Tanggal Submit',
            ]);

            $query = ExamAttempt::with(['session.user', 'session.programAccess.program', 'session.package'])
                ->whereHas('session', fn ($q) => $q->where('package_id', $packageId))
                ->where('row_status', 1)
                ->orderByDesc('score_total');

            $rank = 1;
            $query->chunk(100, function ($attempts) use ($handle, &$rank) {
                foreach ($attempts as $attempt) {
                    $user = $attempt->session?->user;
                    $program = $attempt->session?->programAccess?->program;
                    $package = $attempt->session?->package;

                    $durationMinutes = 0;
                    if ($attempt->started_at && $attempt->submitted_at) {
                        $durationMinutes = round($attempt->started_at->diffInMinutes($attempt->submitted_at), 1);
                    }

                    fputcsv($handle, [
                        $rank++,
                        $user?->id ?? '-',
                        $user?->name ?? 'Anonim',
                        $user?->email ?? '-',
                        $program?->name ?? 'A-Plus Course',
                        $package?->name ?? '-',
                        strtoupper($package?->scoring_mode ?? 'SAME_WEIGHT'),
                        number_format((float) $attempt->score_total, 2, '.', ''),
                        $attempt->correct_count ?? 0,
                        $attempt->wrong_count ?? 0,
                        $attempt->unanswered_count ?? 0,
                        $durationMinutes,
                        strtoupper($attempt->proctor_status ?? 'COMPLETED'),
                        $attempt->submitted_at ? $attempt->submitted_at->format('Y-m-d H:i:s') : '-',
                    ]);
                }
            });

            fclose($handle);
        };

        return response()->stream($callback, 200, $headers);
    }

    /**
     * Render a clean, printable HTML document for Berita Acara Ujian.
     */
    #[OA\Get(
        path: '/api/v1/assessment/sessions/{sessionId}/berita-acara',
        summary: 'Printable HTML Berita Acara Pelaksanaan Ujian CBT',
        tags: ['Assessment Reports & Exports'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'sessionId', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Printable HTML returned'),
            new OA\Response(response: 404, description: 'Session not found'),
        ]
    )]
    public function beritaAcara(int $sessionId): Response
    {
        $session = ExamRoomSession::with([
            'package',
            'program',
            'branch',
            'physicalRoom',
        ])->findOrFail($sessionId);

        $session->setRelation('participants', $session->participants()
            ->active()
            ->forSessionBranch($session->branch_id)
            ->with('user')
            ->get());
        $session->setRelation('proctorAssignments', $session->proctorAssignments()
            ->active()
            ->forSessionBranch($session->branch_id)
            ->with('user')
            ->get());

        $totalRostered = $session->participants->count();
        $totalPresent = $session->participants->whereIn('attendance_status', ['checked_in', 'in_progress', 'completed'])->count();
        $totalAbsent = $totalRostered - $totalPresent;

        $proctors = $session->proctorAssignments->map(fn ($p) => [
            'name' => $p->user?->name ?? 'Pengawas',
            'role' => strtoupper(str_replace('_', ' ', $p->role)),
            'email' => $p->user?->email,
        ]);

        $html = $this->renderBeritaAcaraHtml($session, $totalRostered, $totalPresent, $totalAbsent, $proctors);

        return response($html, 200, ['Content-Type' => 'text/html; charset=UTF-8']);
    }

    /**
     * Render a clean, printable HTML Kartu Peserta Ujian.
     */
    #[OA\Get(
        path: '/api/v1/assessment/sessions/{sessionId}/kartu-peserta/{userId}',
        summary: 'Printable HTML Kartu Peserta Ujian',
        tags: ['Assessment Reports & Exports'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'sessionId', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'userId', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Printable Kartu Peserta HTML returned'),
            new OA\Response(response: 404, description: 'Participant or session not found'),
        ]
    )]
    public function kartuPeserta(int $sessionId, int $userId): Response
    {
        $session = ExamRoomSession::with(['package', 'program', 'branch', 'physicalRoom'])->findOrFail($sessionId);
        $participant = ExamRoomParticipant::query()
            ->active()
            ->forSessionBranch($session->branch_id)
            ->with('user')
            ->where('exam_room_session_id', $sessionId)
            ->where('user_id', $userId)
            ->firstOrFail();

        $html = $this->renderKartuPesertaHtml($session, $participant->user, $participant->seat_number ?? 'DARING-ONLINE');

        return response($html, 200, ['Content-Type' => 'text/html; charset=UTF-8']);
    }

    private function renderBeritaAcaraHtml($session, $totalRostered, $totalPresent, $totalAbsent, $proctors): string
    {
        $dateFormatted = $session->session_date->translatedFormat('l, d F Y');
        $branchName = $session->branch?->name ?? 'Pusat / Online';
        $roomName = $session->physicalRoom ? "{$session->physicalRoom->room_name} (No: {$session->physicalRoom->room_number})" : 'Virtual Exam Room';

        $proctorRows = '';
        foreach ($proctors as $i => $proc) {
            $proctorRows .= sprintf(
                '<tr><td style="padding: 6px; border: 1px solid #cbd5e1; text-align: center;">%d</td>
                <td style="padding: 6px; border: 1px solid #cbd5e1; font-weight: 600;">%s</td>
                <td style="padding: 6px; border: 1px solid #cbd5e1;">%s</td>
                <td style="padding: 6px; border: 1px solid #cbd5e1; width: 140px; height: 35px;"></td></tr>',
                $i + 1,
                htmlspecialchars($proc['name']),
                htmlspecialchars($proc['role'])
            );
        }

        return <<<HTML
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Berita Acara - {$session->title}</title>
    <style>
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; font-size: 13px; color: #1e293b; margin: 30px; line-height: 1.5; }
        .header { text-align: center; border-bottom: 2px solid #0f172a; padding-bottom: 12px; margin-bottom: 20px; }
        .header h1 { margin: 0; font-size: 18px; text-transform: uppercase; letter-spacing: 0.5px; }
        .header p { margin: 3px 0 0; color: #64748b; font-size: 12px; }
        .grid-info { width: 100%; border-collapse: collapse; margin-bottom: 16px; }
        .grid-info td { padding: 4px 8px; vertical-align: top; }
        .table-data { width: 100%; border-collapse: collapse; margin: 12px 0; }
        .table-data th { background: #f1f5f9; padding: 8px; border: 1px solid #cbd5e1; font-weight: 600; text-align: left; }
        .box-stats { display: flex; gap: 12px; margin: 16px 0; }
        .stat-card { flex: 1; border: 1px solid #e2e8f0; border-radius: 6px; padding: 10px; text-align: center; background: #f8fafc; }
        .stat-val { font-size: 20px; font-weight: 700; color: #0f172a; }
        .signatures { margin-top: 35px; width: 100%; border-collapse: collapse; }
        .signatures td { width: 50%; text-align: center; vertical-align: top; padding: 10px; }
        .sig-space { height: 75px; }
        @media print {
            body { margin: 0; padding: 15mm; }
            .no-print { display: none; }
        }
    </style>
</head>
<body>
    <div class="no-print" style="margin-bottom: 20px; text-align: right;">
        <button onclick="window.print()" style="background: #0284c7; color: #fff; padding: 8px 16px; border: none; border-radius: 4px; font-weight: 600; cursor: pointer;">
            🖨️ Cetak / Simpan PDF
        </button>
    </div>

    <div class="header">
        <h1>BERITA ACARA PELAKSANAAN UJIAN CBT</h1>
        <p>ARKANIN MANAGEMENT SYSTEM (AMS) - SISTEM ASESMEN TERPADU</p>
    </div>

    <p>Pada hari ini, <strong>{$dateFormatted}</strong>, telah diselenggarakan Ujian Berbasis Komputer (CBT) dengan rincian kegiatan sebagai berikut:</p>

    <table class="grid-info">
        <tr>
            <td style="width: 22%; font-weight: 600;">Nama Sesi Ujian</td>
            <td style="width: 2%;">:</td>
            <td>{$session->title}</td>
        </tr>
        <tr>
            <td style="font-weight: 600;">Paket Soal CBT</td>
            <td>:</td>
            <td>{$session->package?->name} ({$session->package?->visual_mode})</td>
        </tr>
        <tr>
            <td style="font-weight: 600;">Cabang / Lokasi</td>
            <td>:</td>
            <td>{$branchName} - {$roomName}</td>
        </tr>
        <tr>
            <td style="font-weight: 600;">Waktu Pelaksanaan</td>
            <td>:</td>
            <td>Pukul {$session->start_time} s/d {$session->end_time} WIB (Durasi: {$session->duration_minutes} Menit)</td>
        </tr>
        <tr>
            <td style="font-weight: 600;">Token Sesi</td>
            <td>:</td>
            <td><code style="background: #e2e8f0; padding: 2px 6px; font-size: 14px; font-weight: bold;">{$session->session_token}</code></td>
        </tr>
    </table>

    <div style="font-weight: 600; margin-top: 14px;">I. Rekapitulasi Kehadiran Peserta:</div>
    <table class="grid-info" style="margin-top: 6px;">
        <tr>
            <td style="width: 22%;">Total Kuota Sesi</td>
            <td style="width: 2%;">:</td>
            <td><strong>{$session->max_capacity}</strong> Peserta</td>
            <td style="width: 22%;">Jumlah Hadir</td>
            <td style="width: 2%;">:</td>
            <td style="color: #16a34a; font-weight: 700;">{$totalPresent} Peserta</td>
        </tr>
        <tr>
            <td>Total Terdaftar (Roster)</td>
            <td>:</td>
            <td><strong>{$totalRostered}</strong> Peserta</td>
            <td>Tidak Hadir (Absen)</td>
            <td>:</td>
            <td style="color: #dc2626; font-weight: 700;">{$totalAbsent} Peserta</td>
        </tr>
    </table>

    <div style="font-weight: 600; margin-top: 14px;">II. Tim Pengawas Ujian (Proctors):</div>
    <table class="table-data">
        <thead>
            <tr>
                <th style="width: 30px; text-align: center;">No</th>
                <th>Nama Pengawas</th>
                <th>Tugas / Peran</th>
                <th style="text-align: center;">Tanda Tangan</th>
            </tr>
        </thead>
        <tbody>
            {$proctorRows}
        </tbody>
    </table>

    <div style="font-weight: 600; margin-top: 14px;">III. Catatan Khusus & Kejadian Selama Ujian:</div>
    <div style="border: 1px dashed #94a3b8; border-radius: 4px; padding: 12px; min-height: 50px; color: #475569; margin-top: 6px;">
        Pelaksanaan ujian berlangsung tertib sesuai SOP. Seluruh token divalidasi dan timer otomatis disinkronkan ke server CBT Arkanin.
    </div>

    <table class="signatures">
        <tr>
            <td>
                Mengetahui,<br>
                <strong>Penanggung Jawab Akademik Cabang</strong>
                <div class="sig-space"></div>
                ( .................................................... )
            </td>
            <td>
                Dibuat oleh,<br>
                <strong>Pengawas Utama (Chief Proctor)</strong>
                <div class="sig-space"></div>
                ( .................................................... )
            </td>
        </tr>
    </table>
</body>
</html>
HTML;
    }

    private function renderKartuPesertaHtml($session, $user, $seatNumber): string
    {
        $sessionDate = $session->session_date->translatedFormat('l, d F Y');
        $branchName = $session->branch?->name ?? 'Daring / Online';

        return <<<HTML
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Kartu Peserta Ujian - {$user->name}</title>
    <style>
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; font-size: 13px; color: #1e293b; margin: 30px; }
        .card-container { max-width: 650px; margin: 0 auto; border: 2px solid #0f172a; border-radius: 8px; padding: 24px; background: #fff; }
        .card-header { display: flex; justify-content: space-between; align-items: center; border-bottom: 2px solid #e2e8f0; padding-bottom: 12px; margin-bottom: 16px; }
        .logo-title h2 { margin: 0; font-size: 16px; font-weight: 800; color: #0f172a; text-transform: uppercase; }
        .logo-title p { margin: 2px 0 0; color: #64748b; font-size: 11px; }
        .badge-seat { background: #0f172a; color: #fff; padding: 6px 14px; border-radius: 6px; font-weight: 700; font-size: 14px; }
        .info-table { width: 100%; border-collapse: collapse; margin-bottom: 16px; }
        .info-table td { padding: 5px 8px; vertical-align: top; }
        .rules-box { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 6px; padding: 12px; font-size: 11px; color: #334155; margin-top: 14px; }
        .rules-box ol { margin: 4px 0 0; padding-left: 18px; }
        @media print {
            body { margin: 0; padding: 10mm; }
            .no-print { display: none; }
        }
    </style>
</head>
<body>
    <div class="no-print" style="margin-bottom: 16px; text-align: center;">
        <button onclick="window.print()" style="background: #0284c7; color: #fff; padding: 8px 18px; border: none; border-radius: 4px; font-weight: 600; cursor: pointer;">
            🖨️ Cetak Kartu Peserta
        </button>
    </div>

    <div class="card-container">
        <div class="card-header">
            <div class="logo-title">
                <h2>KARTU TANDA PESERTA UJIAN CBT</h2>
                <p>ARKANIN MANAGEMENT SYSTEM - ASSESSMENT ENGINE</p>
            </div>
            <div class="badge-seat">
                MEJA: {$seatNumber}
            </div>
        </div>

        <table class="info-table">
            <tr>
                <td style="width: 25%; font-weight: 600;">Nomor Peserta</td>
                <td style="width: 3%;">:</td>
                <td style="font-weight: 700; color: #0284c7;">ARK-{$user->id}-{$session->id}</td>
            </tr>
            <tr>
                <td style="font-weight: 600;">Nama Lengkap</td>
                <td>:</td>
                <td style="font-weight: 700;">{$user->name}</td>
            </tr>
            <tr>
                <td style="font-weight: 600;">Email Akun</td>
                <td>:</td>
                <td>{$user->email}</td>
            </tr>
            <tr>
                <td style="font-weight: 600;">Program Belajar</td>
                <td>:</td>
                <td>{$session->program?->name}</td>
            </tr>
            <tr>
                <td style="font-weight: 600;">Nama Sesi Ujian</td>
                <td>:</td>
                <td>{$session->title}</td>
            </tr>
            <tr>
                <td style="font-weight: 600;">Jadwal Pelaksanaan</td>
                <td>:</td>
                <td><strong>{$sessionDate}</strong>, Pukul {$session->start_time} - {$session->end_time} WIB</td>
            </tr>
            <tr>
                <td style="font-weight: 600;">Lokasi / Cabang</td>
                <td>:</td>
                <td>{$branchName}</td>
            </tr>
        </table>

        <div class="rules-box">
            <strong>TATA TERTIB PESERTA UJIAN CBT:</strong>
            <ol>
                <li>Peserta wajib hadir / standby di ruang tunggu (waiting room) 15 menit sebelum ujian dimulai.</li>
                <li>Ujian hanya dapat dibuka menggunakan Token Dinamis yang diberikan oleh Pengawas pada jam ujian.</li>
                <li>Dilarang berpindah tab browser (switch tab) atau mematikan mode layar penuh selama ujian berlangsung. Pelanggaran tercatat otomatis di proctor server.</li>
                <li>Koneksi internet terputus akan di-buffer lokal secara aman dan tersinkronisasi otomatis saat online kembali.</li>
                <li>Jawaban wajib di-submit sebelum hitung mundur durasi berakhir.</li>
            </ol>
        </div>
    </div>
</body>
</html>
HTML;
    }
}

function StrSlug(string $title): string
{
    return \Illuminate\Support\Str::slug($title);
}
