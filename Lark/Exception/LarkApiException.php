<?php
declare(strict_types=1);

namespace app\utils\Lark\Exception;

/**
 * 飞书 OpenAPI 业务错误。
 *
 * 飞书在 HTTP 200 的情况下也可能返回非 0 的 code，必须按 code 判断成败，
 * 因此这里同时保留 http 状态码、业务 code、错误信息与 log_id（排查时官方要求提供）。
 */
class LarkApiException extends \RuntimeException
{
    private int $httpStatus;
    private int $bizCode;
    private string $bizMessage;
    private string $logId;
    private string $endpoint;

    public function __construct(
        string $message,
        int $bizCode = -1,
        string $bizMessage = '',
        int $httpStatus = 0,
        string $logId = '',
        string $endpoint = '',
        ?\Throwable $previous = null
    ) {
        parent::__construct($message, $bizCode, $previous);
        $this->bizCode = $bizCode;
        $this->bizMessage = $bizMessage;
        $this->httpStatus = $httpStatus;
        $this->logId = $logId;
        $this->endpoint = $endpoint;
    }

    public function getHttpStatus(): int
    {
        return $this->httpStatus;
    }

    public function getBizCode(): int
    {
        return $this->bizCode;
    }

    public function getBizMessage(): string
    {
        return $this->bizMessage;
    }

    public function getLogId(): string
    {
        return $this->logId;
    }

    public function getEndpoint(): string
    {
        return $this->endpoint;
    }

    /**
     * 权限类错误的判定。飞书对缺失 scope 的返回码集中在 99991672 / 99991679 等区段，
     * 调用方据此决定是"重试"还是"去后台补权限"。
     */
    public function isPermissionDenied(): bool
    {
        return in_array($this->bizCode, [99991672, 99991679, 99991663, 99991668, 230027, 230002], true);
    }
}
