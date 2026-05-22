<?php

namespace App\Service;

use Redis;

class IdempotencyService
{
    private Redis $redis;

    public function __construct(string $redisUrl)
    {
        $urlParts = parse_url($redisUrl);
        $this->redis = new Redis();
        $this->redis->connect($urlParts['host'], $urlParts['port'] ?? 6379);
    }

    /**
     * Tries to reserve the key. Returns true if this is a fresh, unique request.
     */
    public function lockRequest(string $key, int $ttlSeconds = 86400): bool
    {
        return $this->redis->set("idempotency:$key", "PENDING", ['NX', 'EX' => $ttlSeconds]);
    }

    public function isPending(string $key): bool
    {
        return $this->redis->get("idempotency:$key") === "PENDING";
    }

    public function getCachedResponse(string $key): ?array
    {
        $value = $this->redis->get("idempotency:$key");
        if ($value && $value !== "PENDING") {
            return json_decode($value, true);
        }

        return null;
    }

    public function saveResponse(string $key, array $responsePayload, int $ttlSeconds = 86400): void
    {
        $this->redis->set("idempotency:$key", json_encode($responsePayload), ['EX' => $ttlSeconds]);
    }

    public function removeLock(string $key): void
    {
        $this->redis->del("idempotency:$key");
    }
}
