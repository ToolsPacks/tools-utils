<?php
declare(strict_types=1);

namespace app\utils\Lark\Dto;

/**
 * 飞书用户（用于把 open_id 还原成可读姓名）。
 *
 * 消息里只有 open_id，需求池里显示 open_id 对业务方没有意义，
 * 因此需要按 open_id 查一次并缓存姓名。
 */
class LarkUser
{
    public string $openId = '';
    public string $userId = '';
    public string $unionId = '';
    public string $name = '';
    public string $enName = '';
    public string $avatarUrl = '';

    public static function fromArray(array $data): self
    {
        $dto = new self();
        $dto->openId = (string)($data['open_id'] ?? '');
        $dto->userId = (string)($data['user_id'] ?? '');
        $dto->unionId = (string)($data['union_id'] ?? '');
        $dto->name = (string)($data['name'] ?? '');
        $dto->enName = (string)($data['en_name'] ?? '');
        $dto->avatarUrl = (string)($data['avatar_url'] ?? '');

        return $dto;
    }
}
