<?php

namespace App\Support;

use Closure;
use Illuminate\Support\Facades\Cache;

class EventCatalogueCache
{
    public const TAG = 'events';

    public const LIST_TTL_SECONDS = 600;

    public const DETAIL_TTL_SECONDS = 30;

    /**
     * @param  array<string, mixed>  $params
     */
    public static function listKey(string $version, array $params): string
    {
        $normalized = self::sortRecursive($params);

        return "events:{$version}:list:".md5((string) json_encode($normalized));
    }

    public static function detailKey(string $version, int $eventId): string
    {
        return "events:{$version}:detail:{$eventId}";
    }

    /**
     * @param  array<string, mixed>  $params
     * @param  Closure(): array<string, mixed>  $resolver
     * @return array<string, mixed>
     */
    public static function rememberList(string $version, array $params, Closure $resolver): array
    {
        /** @var array<string, mixed> $payload */
        $payload = Cache::tags([self::TAG])->remember(
            self::listKey($version, $params),
            now()->addSeconds(self::LIST_TTL_SECONDS),
            $resolver,
        );

        return $payload;
    }

    /**
     * @param  Closure(): array<string, mixed>  $resolver
     * @return array<string, mixed>
     */
    public static function rememberDetail(string $version, int $eventId, Closure $resolver): array
    {
        /** @var array<string, mixed> $payload */
        $payload = Cache::tags([self::TAG])->remember(
            self::detailKey($version, $eventId),
            now()->addSeconds(self::DETAIL_TTL_SECONDS),
            $resolver,
        );

        return $payload;
    }

    public static function flush(): void
    {
        Cache::tags([self::TAG])->flush();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function sortRecursive(array $data): array
    {
        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $data[$key] = self::sortRecursive($value);
            }
        }

        ksort($data);

        return $data;
    }
}
