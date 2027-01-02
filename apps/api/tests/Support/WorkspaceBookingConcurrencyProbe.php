<?php

namespace Tests\Support;

use App\Domain\Learning\SessionAttendanceController;
use App\Domain\Workspace\WorkspaceBookingService;
use App\Exceptions\DomainConflictException;
use App\Models\User;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
use Throwable;

class WorkspaceBookingConcurrencyProbe
{
    public static function completeMentorSession(int $mentorUserId, int $sessionId, array $connection): Closure
    {
        return static function () use ($mentorUserId, $sessionId, $connection): array {
            try {
                self::connect($connection);
                $request = Request::create(
                    "/api/v1/mentor/sessions/{$sessionId}/complete-and-log",
                    'POST',
                    ['topic' => 'Concurrent completion'],
                );
                $request->setUserResolver(fn () => User::query()->findOrFail($mentorUserId));
                $response = app(SessionAttendanceController::class)->completeAndLog($request, $sessionId);

                return ['status' => $response->getStatusCode()];
            } catch (Throwable $exception) {
                return ['status' => 500, 'exception' => $exception::class, 'message' => $exception->getMessage()];
            }
        };
    }

    public static function createBooking(int $studentId, array $payload, array $connection): Closure
    {
        return static function () use ($studentId, $payload, $connection): array {
            try {
                self::connect($connection);
                $booking = app(WorkspaceBookingService::class)->create(
                    User::query()->findOrFail($studentId),
                    $payload,
                );

                return ['ok' => true, 'booking_id' => $booking->id];
            } catch (DomainConflictException $exception) {
                return ['ok' => false, 'code' => $exception->errorCode];
            } catch (Throwable $exception) {
                return ['ok' => false, 'exception' => $exception::class, 'message' => $exception->getMessage()];
            }
        };
    }

    public static function reviewBooking(int $adminId, int $bookingId, int $mentorUserId, array $connection): Closure
    {
        return static function () use ($adminId, $bookingId, $mentorUserId, $connection): array {
            try {
                self::connect($connection);
                $booking = app(WorkspaceBookingService::class)->review(
                    User::query()->findOrFail($adminId),
                    $bookingId,
                    [
                        'decision' => 'approve',
                        'mentor_id' => $mentorUserId,
                        'student_fee' => 125000,
                        'mentor_fee' => 100000,
                        'admin_note' => 'Concurrent review test',
                    ],
                );

                return ['ok' => true, 'status' => $booking->status];
            } catch (DomainConflictException $exception) {
                return ['ok' => false, 'code' => $exception->errorCode];
            } catch (Throwable $exception) {
                return ['ok' => false, 'exception' => $exception::class, 'message' => $exception->getMessage()];
            }
        };
    }

    private static function connect(array $connection): void
    {
        config([
            'database.default' => 'pgsql',
            'database.connections.pgsql' => $connection,
        ]);
        DB::purge('pgsql');
        DB::setDefaultConnection('pgsql');
    }
}
