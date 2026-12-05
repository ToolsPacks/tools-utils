<?php
declare(strict_types=1);

namespace app\utils\Lark;

use app\utils\Lark\Dto\LarkChat;
use app\utils\Lark\Dto\LarkUser;
use app\utils\Lark\Exception\LarkApiException;
use app\utils\Network\HttpHelper;

/**
 * 飞书开放平台 HTTP 客户端。
 *
 * 只封装本项目实际用到的接口，不做 OpenAPI 全量映射：每多包一个接口就多一份
 * 需要跟着官方变更维护的代码，未封装的接口走 get()/post() 直接调用即可。
 */
class Client
{
    private string $appId;
    private string $appSecret;
    private string $baseUrl;
    private int $timeout;
    private ?string $caBundle;
    private TokenProvider $tokens;

    public function __construct(
        string $appId,
        string $appSecret,
        ?TokenProvider $tokens = null,
        string $baseUrl = 'https://open.feishu.cn',
        int $timeout = 20,
        ?string $caBundle = null
    ) {
        $this->appId = $appId;
        $this->appSecret = $appSecret;
        $this->tokens = $tokens ?? new TokenProvider();
        $this->baseUrl = rtrim($baseUrl, '/');
        $this->timeout = max(3, $timeout);
        // 宿主 php.ini 未配置 curl.cainfo 时，由调用方指定 CA 包；绝不以关闭校验兜底
        $this->caBundle = $caBundle;
    }

    public function appId(): string
    {
        return $this->appId;
    }

    public function tokenProvider(): TokenProvider
    {
        return $this->tokens;
    }

    /**
     * 换取 token 并返回有效期等信息，用于后台"测试连通性"。
     *
     * @return array{token:string, expire:int}
     */
    public function verify(): array
    {
        return $this->fetchTenantToken();
    }

    public function getToken(bool $force = false): string
    {
        if ($force) {
            $this->tokens->forget($this->appId);
        }

        return $this->tokens->get($this->appId, fn(): array => $this->fetchTenantToken());
    }

    public function forgetToken(): void
    {
        $this->tokens->forget($this->appId);
    }

    public function remainingTokenTtl(): int
    {
        return $this->tokens->remainingTtl($this->appId);
    }

    public function get(string $path, array $query = []): array
    {
        return $this->request('GET', $path, $query);
    }

    public function post(string $path, array $body = [], array $query = []): array
    {
        return $this->request('POST', $path, $query, $body);
    }

    /**
     * 机器人所在群列表（分页）。
     *
     * @return array{items:array<int,array>, has_more:bool, page_token:string}
     */
    public function listChats(int $pageSize = 50, ?string $pageToken = null): array
    {
        $query = ['page_size' => max(1, min(100, $pageSize))];
        if ($pageToken !== null && $pageToken !== '') {
            $query['page_token'] = $pageToken;
        }

        return $this->normalizePage($this->get('/open-apis/im/v1/chats', $query));
    }

    /**
     * 群详情（比列表多 user_count / bot_count）。
     */
    public function getChat(string $chatId): LarkChat
    {
        $data = $this->get('/open-apis/im/v1/chats/' . rawurlencode($chatId));

        // 群详情响应里没有 chat_id 字段，必须用入参补回去，
        // 否则调用方合并列表数据时会把 chat_id 覆盖成空串
        $chat = LarkChat::fromArray($data);
        if ($chat->chatId === '') {
            $chat->chatId = $chatId;
        }

        return $chat;
    }

    /**
     * 群消息列表（分页）。
     *
     * start/end 传毫秒（与库内 create_time_ms 对齐），内部转秒，因为官方接口按秒接收。
     *
     * @param array{start_time_ms?:int, end_time_ms?:int, page_size?:int, page_token?:string, sort_type?:string} $options
     * @return array{items:array<int,array>, has_more:bool, page_token:string}
     */
    public function listMessages(string $chatId, array $options = []): array
    {
        $query = [
            'container_id_type' => 'chat',
            'container_id' => $chatId,
            'sort_type' => $options['sort_type'] ?? 'ByCreateTimeAsc',
            'page_size' => max(1, min(50, (int)($options['page_size'] ?? 20))),
        ];

        if (!empty($options['start_time_ms'])) {
            $query['start_time'] = (string)intdiv((int)$options['start_time_ms'], 1000);
        }
        if (!empty($options['end_time_ms'])) {
            $query['end_time'] = (string)intdiv((int)$options['end_time_ms'], 1000);
        }
        if (!empty($options['page_token'])) {
            $query['page_token'] = (string)$options['page_token'];
        }

        return $this->normalizePage($this->get('/open-apis/im/v1/messages', $query));
    }

    /**
     * 单条消息详情，事件体只有 message_id 时用它补齐正文。
     */
    public function getMessage(string $messageId): array
    {
        return $this->get('/open-apis/im/v1/messages/' . rawurlencode($messageId));
    }

    /**
     * 群成员（用于把 open_id 还原成姓名）。
     *
     * @return array{items:array<int,array>, has_more:bool, page_token:string}
     */
    public function listChatMembers(string $chatId, int $pageSize = 100, ?string $pageToken = null): array
    {
        $query = [
            'member_id_type' => 'open_id',
            'page_size' => max(1, min(100, $pageSize)),
        ];
        if ($pageToken !== null && $pageToken !== '') {
            $query['page_token'] = $pageToken;
        }

        return $this->normalizePage(
            $this->get('/open-apis/im/v1/chats/' . rawurlencode($chatId) . '/members', $query)
        );
    }

    /**
     * 查用户资料。通讯录权限通常比 IM 权限更难拿，取不到时返回 null 而不是抛异常，
     * 让"显示姓名"退化为"显示 open_id"，不阻塞采集主链路。
     */
    public function tryGetUser(string $openId): ?LarkUser
    {
        try {
            $data = $this->get('/open-apis/contact/v3/users/' . rawurlencode($openId), [
                'user_id_type' => 'open_id',
            ]);
        } catch (LarkApiException $e) {
            return null;
        }

        $user = $data['user'] ?? null;
        if (!is_array($user)) {
            return null;
        }

        return LarkUser::fromArray($user);
    }

    /**
     * @return array{token:string, expire:int}
     */
    private function fetchTenantToken(): array
    {
        $url = $this->baseUrl . '/open-apis/auth/v3/tenant_access_token/internal';
        // 传数组而不是已编码的字符串：HttpHelper 只在数组/对象时补 Content-Type: application/json，
        // 传字符串会导致飞书返回 10003 invalid param
        $payload = [
            'app_id' => $this->appId,
            'app_secret' => $this->appSecret,
        ];

        try {
            $res = HttpHelper::request('POST', $url, $payload, $this->timeout, [], true, $this->caBundle);
        } catch (\Throwable $e) {
            throw new LarkApiException(
                '请求飞书鉴权接口失败: ' . $e->getMessage() . $this->tlsHint($e->getMessage()),
                -1,
                $e->getMessage()
            );
        }

        $decoded = json_decode((string)$res['body'], true);
        if (!is_array($decoded)) {
            throw new LarkApiException('飞书鉴权接口返回非 JSON', -1, '', (int)$res['status'], $this->logId($res));
        }

        $code = (int)($decoded['code'] ?? -1);
        if ($code !== 0) {
            throw new LarkApiException(
                sprintf('飞书鉴权失败 code=%d msg=%s', $code, (string)($decoded['msg'] ?? '')),
                $code,
                (string)($decoded['msg'] ?? ''),
                (int)$res['status'],
                $this->logId($res),
                '/open-apis/auth/v3/tenant_access_token/internal'
            );
        }

        return [
            'token' => (string)($decoded['tenant_access_token'] ?? ''),
            'expire' => (int)($decoded['expire'] ?? 7200),
        ];
    }

    private function request(string $method, string $path, array $query = [], ?array $body = null): array
    {
        $url = $this->baseUrl . $path;
        if ($query !== []) {
            $url .= '?' . http_build_query($query);
        }

        $headers = [
            'Authorization: Bearer ' . $this->getToken(),
        ];

        try {
            $res = HttpHelper::request($method, $url, $body, $this->timeout, $headers, true, $this->caBundle);
        } catch (\Throwable $e) {
            throw new LarkApiException(
                '请求飞书接口失败: ' . $e->getMessage() . $this->tlsHint($e->getMessage()),
                -1,
                $e->getMessage(),
                0,
                '',
                $path
            );
        }

        $decoded = json_decode((string)$res['body'], true);
        if (!is_array($decoded)) {
            throw new LarkApiException(
                '飞书接口返回非 JSON: ' . mb_substr((string)$res['body'], 0, 200),
                -1,
                '',
                (int)$res['status'],
                $this->logId($res),
                $path
            );
        }

        $code = (int)($decoded['code'] ?? -1);
        if ($code !== 0) {
            throw new LarkApiException(
                sprintf('飞书接口错误 code=%d msg=%s path=%s', $code, (string)($decoded['msg'] ?? ''), $path),
                $code,
                (string)($decoded['msg'] ?? ''),
                (int)$res['status'],
                $this->logId($res),
                $path
            );
        }

        return is_array($decoded['data'] ?? null) ? $decoded['data'] : [];
    }

    /**
     * @return array{items:array<int,array>, has_more:bool, page_token:string}
     */
    private function normalizePage(array $data): array
    {
        $items = $data['items'] ?? [];

        return [
            'items' => is_array($items) ? array_values($items) : [],
            'has_more' => (bool)($data['has_more'] ?? false),
            'page_token' => (string)($data['page_token'] ?? ''),
        ];
    }

    /**
     * TLS 校验失败时补一句可执行的指引。这类错误在现场最常见的原因就是
     * 宿主没配 CA 包，直接抛原始 cURL 文案会让人误以为是飞书侧问题。
     */
    private function tlsHint(string $rawMessage): string
    {
        if (stripos($rawMessage, 'SSL certificate') === false) {
            return '';
        }

        return '（本机 PHP 未配置可信 CA：请在 php.ini 设置 curl.cainfo，或给 Client 传入 caBundle 参数）';
    }

    private function logId(array $res): string
    {
        $headers = $res['headers'] ?? [];
        if (!is_array($headers)) {
            return '';
        }

        return (string)($headers['x-tt-logid'] ?? $headers['X-Tt-Logid'] ?? '');
    }
}
