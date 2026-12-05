<?php
declare(strict_types=1);

namespace app\utils\Lark\Token;

/**
 * token 存储抽象。
 *
 * 共享包不绑定具体缓存实现：宿主项目可以用 Redis，单机脚本可以用文件，
 * 这样同一份 TokenProvider 逻辑在三种项目里都能复用。
 */
interface TokenStoreInterface
{
    /**
     * @return array{token:string, expires_at:int}|null
     */
    public function get(string $key): ?array;

    /**
     * @param array{token:string, expires_at:int} $value
     */
    public function set(string $key, array $value, int $ttlSeconds): void;

    public function delete(string $key): void;

    /**
     * 剩余有效期（秒），不存在返回 0。
     */
    public function ttl(string $key): int;
}
