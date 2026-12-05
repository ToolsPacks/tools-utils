<?php
declare(strict_types=1);

namespace app\utils\Lark\Exception;

/**
 * tenant_access_token 获取或刷新失败。
 *
 * 与 LarkApiException 分开是因为处理策略不同：token 失败通常意味着凭据失效，
 * 需要人工介入（重置 secret），不是重试能解决的。
 */
class LarkTokenException extends \RuntimeException
{
    private string $appId;

    public function __construct(string $message, string $appId = '', ?\Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
        $this->appId = $appId;
    }

    public function getAppId(): string
    {
        return $this->appId;
    }
}
