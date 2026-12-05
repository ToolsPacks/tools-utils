<?php
declare(strict_types=1);

namespace app\utils\Lark;

use app\utils\Lark\Exception\LarkTokenException;
use app\utils\Lark\Token\FileTokenStore;
use app\utils\Lark\Token\TokenStoreInterface;

/**
 * tenant_access_token 的获取与缓存。
 *
 * 飞书 token 有效期 7200 秒，提前 120 秒刷新：临界时刻拿到刚过期的 token 会
 * 触发一次无谓的下游失败，而多刷新的成本几乎为零。
 */
class TokenProvider
{
    private TokenStoreInterface $store;
    private int $refreshAheadSeconds;
    private string $prefix;

    public function __construct(
        ?TokenStoreInterface $store = null,
        int $refreshAheadSeconds = 120,
        string $prefix = 'lark:token:'
    ) {
        $this->store = $store ?? new FileTokenStore();
        $this->refreshAheadSeconds = max(0, $refreshAheadSeconds);
        $this->prefix = $prefix;
    }

    /**
     * 取 token，命中且未临近过期则直接返回缓存。
     *
     * @param callable():array{token:string, expire:int} $fetcher 实际换取 token 的回调
     */
    public function get(string $appId, callable $fetcher): string
    {
        $key = $this->prefix . $appId;
        $cached = $this->store->get($key);
        if ($cached !== null && ($cached['expires_at'] - time()) > $this->refreshAheadSeconds) {
            return $cached['token'];
        }

        try {
            $fresh = $fetcher();
        } catch (\Throwable $e) {
            throw new LarkTokenException('换取 tenant_access_token 失败: ' . $e->getMessage(), $appId, $e);
        }

        $token = (string)($fresh['token'] ?? '');
        if ($token === '') {
            throw new LarkTokenException('换取 tenant_access_token 失败: 返回为空', $appId);
        }

        $expire = (int)($fresh['expire'] ?? 7200);
        if ($expire <= 0) {
            $expire = 7200;
        }

        $this->store->set($key, ['token' => $token, 'expires_at' => time() + $expire], $expire);

        return $token;
    }

    public function forget(string $appId): void
    {
        $this->store->delete($this->prefix . $appId);
    }

    /**
     * 缓存剩余有效期，用于后台展示 token 状态。
     */
    public function remainingTtl(string $appId): int
    {
        return $this->store->ttl($this->prefix . $appId);
    }

    public function peek(string $appId): ?string
    {
        $cached = $this->store->get($this->prefix . $appId);

        return $cached['token'] ?? null;
    }
}
