<?php

namespace Tests\Support;

use App\Domain\Finance\WalletService;
use App\Domain\Sales\OrderController;
use App\Domain\Store\StoreController;
use App\Exceptions\DomainConflictException;
use App\Models\Order;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Throwable;

class StoreFinanceConcurrencyProbe
{
    public static function verifyWrongPin(int $userId, array $connection): Closure
    {
        return static function () use ($userId, $connection): array {
            try {
                self::connect($connection);
                app(WalletService::class)->verifyPin(
                    User::query()->findOrFail($userId),
                    '000000',
                );

                return ['ok' => true];
            } catch (DomainConflictException $exception) {
                return ['ok' => false, 'code' => $exception->errorCode];
            } catch (Throwable $exception) {
                return ['ok' => false, 'exception' => $exception::class, 'message' => $exception->getMessage()];
            }
        };
    }

    public static function payOrderWithWallet(int $userId, int $orderId, array $connection): Closure
    {
        return static function () use ($userId, $orderId, $connection): array {
            try {
                self::connect($connection);
                $order = Order::query()->findOrFail($orderId);
                app(WalletService::class)->payOrderWithWallet(
                    User::query()->findOrFail($userId),
                    $order,
                    '123456',
                );

                return ['ok' => true];
            } catch (DomainConflictException $exception) {
                return ['ok' => false, 'code' => $exception->errorCode];
            } catch (Throwable $exception) {
                return ['ok' => false, 'exception' => $exception::class, 'message' => $exception->getMessage()];
            }
        };
    }

    public static function requestWithdrawal(int $userId, array $connection): Closure
    {
        return static function () use ($userId, $connection): array {
            try {
                self::connect($connection);
                $user = User::query()->findOrFail($userId);
                $withdrawal = app(WalletService::class)->requestWithdrawal(
                    $user,
                    10000,
                    [
                        'bank_name' => 'Test Bank',
                        'bank_account_number' => '123456',
                        'bank_account_name' => 'Test User',
                    ],
                    '123456',
                );

                return ['ok' => true, 'withdrawal_id' => $withdrawal->id];
            } catch (DomainConflictException $exception) {
                return ['ok' => false, 'code' => $exception->errorCode];
            } catch (Throwable $exception) {
                return ['ok' => false, 'exception' => $exception::class, 'message' => $exception->getMessage()];
            }
        };
    }

    public static function refundProgramOrder(int $userId, int $orderId, array $connection): Closure
    {
        return static function () use ($userId, $orderId, $connection): array {
            try {
                self::connect($connection);
                $request = Request::create(
                    "/api/v1/orders/{$orderId}/refund",
                    'POST',
                    ['reason' => 'Concurrent refund test'],
                );
                $request->setUserResolver(fn () => User::query()->findOrFail($userId));
                $response = app(OrderController::class)->refund($request, Order::query()->findOrFail($orderId));

                return ['status' => $response->getStatusCode()];
            } catch (Throwable $exception) {
                return ['status' => 500, 'exception' => $exception::class, 'message' => $exception->getMessage()];
            }
        };
    }

    public static function refundStoreOrder(int $userId, int $orderId, array $connection): Closure
    {
        return static function () use ($userId, $orderId, $connection): array {
            try {
                self::connect($connection);
                $request = Request::create(
                    "/api/v1/store/orders/{$orderId}/refund",
                    'POST',
                    ['reason' => 'Concurrent refund test'],
                );
                $request->setUserResolver(fn () => User::query()->findOrFail($userId));
                $response = app(StoreController::class)->refundOrder($request, $orderId);

                return ['status' => $response->getStatusCode()];
            } catch (Throwable $exception) {
                return ['status' => 500, 'exception' => $exception::class, 'message' => $exception->getMessage()];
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
