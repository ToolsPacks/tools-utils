<?php
declare(strict_types=1);

namespace app\utils\Lark\Token;

/**
 * 文件版 token 存储，供命令行脚本与本地调试使用。
 *
 * 生产环境请改用 Redis 实现：文件锁在并发进程下虽然安全，但会让等待变慢。
 */
class FileTokenStore implements TokenStoreInterface
{
    private string $dir;

    public function __construct(?string $dir = null)
    {
        $this->dir = $dir ?? (sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'lark-token-cache');
        if (!is_dir($this->dir)) {
            @mkdir($this->dir, 0700, true);
        }
    }

    public function get(string $key): ?array
    {
        $file = $this->path($key);
        if (!is_file($file)) {
            return null;
        }

        $raw = @file_get_contents($file);
        if ($raw === false || $raw === '') {
            return null;
        }

        $data = json_decode($raw, true);
        if (!is_array($data) || empty($data['token']) || empty($data['expires_at'])) {
            return null;
        }

        if ((int)$data['expires_at'] <= time()) {
            return null;
        }

        return ['token' => (string)$data['token'], 'expires_at' => (int)$data['expires_at']];
    }

    public function set(string $key, array $value, int $ttlSeconds): void
    {
        $payload = json_encode([
            'token' => $value['token'],
            'expires_at' => $value['expires_at'],
        ], JSON_UNESCAPED_UNICODE);

        @file_put_contents($this->path($key), $payload, LOCK_EX);
    }

    public function delete(string $key): void
    {
        $file = $this->path($key);
        if (is_file($file)) {
            @unlink($file);
        }
    }

    public function ttl(string $key): int
    {
        $cached = $this->get($key);
        if ($cached === null) {
            return 0;
        }

        return max(0, $cached['expires_at'] - time());
    }

    private function path(string $key): string
    {
        return $this->dir . DIRECTORY_SEPARATOR . sha1($key) . '.json';
    }
}
