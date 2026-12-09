<?php

namespace App\Shared\Http\Middleware;

use App\Shared\Http\Responses\ApiResponse;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class EnsureIdempotency
{
    public const HEADER = 'X-Idempotency-Key';

    private const TTL_DAYS = 7;

    public function handle(Request $request, Closure $next): Response
    {
        $rawKey = trim((string) $request->header(self::HEADER, ''));
        if ($rawKey === '') {
            return $next($request);
        }

        if (strlen($rawKey) > 100) {
            return ApiResponse::error('Header X-Idempotency-Key terlalu panjang (maksimal 100 karakter).', 422);
        }

        $userId = (int) ($request->user()?->id ?? 0);
        if ($userId <= 0) {
            return $next($request);
        }

        $requestHash = $this->computeRequestHash($request);

        $existing = $this->findActiveRecord($userId, $rawKey);
        if ($existing !== null) {
            return $this->replayOrConflict($existing, $requestHash);
        }

        $lock = Cache::lock("idempotency:{$userId}:{$rawKey}", 15);
        if (! $lock->get()) {
            return ApiResponse::error('Permintaan dengan kunci sinkronisasi yang sama sedang diproses. Silakan tunggu sebentar.', 409);
        }

        try {
            $existing = $this->findActiveRecord($userId, $rawKey);
            if ($existing !== null) {
                return $this->replayOrConflict($existing, $requestHash);
            }

            /** @var Response $response */
            $response = $next($request);

            $status = $response->getStatusCode();
            if ($status >= 200 && $status < 300) {
                $this->storeRecord($userId, $rawKey, $request, $requestHash, $status, (string) $response->getContent());
            }

            return $response;
        } finally {
            $lock->release();
        }
    }

    private function findActiveRecord(int $userId, string $key): ?object
    {
        $record = DB::table('idempotency_keys')
            ->where('user_id', $userId)
            ->where('key', $key)
            ->first();

        if (! $record) {
            return null;
        }

        if (now()->greaterThan($record->expires_at)) {
            DB::table('idempotency_keys')->where('id', $record->id)->delete();

            return null;
        }

        return $record;
    }

    private function replayOrConflict(object $record, string $requestHash): Response
    {
        if (! hash_equals((string) $record->request_hash, $requestHash)) {
            return ApiResponse::error(
                message: 'Kunci sinkronisasi (X-Idempotency-Key) sudah digunakan untuk data permintaan yang berbeda.',
                status: 409,
                errors: ['code' => 'IDEMPOTENCY_KEY_CONFLICT']
            );
        }

        return response((string) $record->response_body, (int) $record->status_code, [
            'Content-Type' => 'application/json',
            'X-Idempotency-Replayed' => 'true',
        ]);
    }

    private function storeRecord(
        int $userId,
        string $key,
        Request $request,
        string $requestHash,
        int $statusCode,
        string $responseBody
    ): void {
        try {
            DB::table('idempotency_keys')->insert([
                'user_id' => $userId,
                'key' => $key,
                'method' => strtoupper($request->method()),
                'path' => substr($request->path(), 0, 255),
                'request_hash' => $requestHash,
                'status_code' => $statusCode,
                'response_body' => $responseBody,
                'expires_at' => now()->addDays(self::TTL_DAYS),
                'created_at' => now(),
            ]);
        } catch (QueryException) {
            // Concurrent insert already persisted the same key
        }
    }

    private function computeRequestHash(Request $request): string
    {
        $payload = $request->all();
        $this->sortRecursive($payload);

        return hash('sha256', strtoupper($request->method()).'|'.$request->path().'|'.json_encode($payload));
    }

    private function sortRecursive(array &$data): void
    {
        foreach ($data as &$value) {
            if (is_array($value)) {
                $this->sortRecursive($value);
            }
        }
        if (! array_is_list($data)) {
            ksort($data);
        }
    }
}
