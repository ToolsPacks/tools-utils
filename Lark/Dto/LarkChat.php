<?php
declare(strict_types=1);

namespace app\utils\Lark\Dto;

/**
 * 飞书群档案。
 *
 * 字段全部按"取不到就是 null/0"处理：群列表接口与群详情接口返回的字段并不一致，
 * 详情才有 user_count / bot_count，列表没有，不能假设一定存在。
 */
class LarkChat
{
    public string $chatId = '';
    public string $name = '';
    public string $description = '';
    public string $chatMode = '';
    public string $chatTag = '';
    public string $ownerId = '';
    public string $tenantKey = '';
    public int $userCount = 0;
    public int $botCount = 0;
    public bool $isExternal = false;
    public int $joinTimeMs = 0;

    public static function fromArray(array $data): self
    {
        $dto = new self();
        $dto->chatId = (string)($data['chat_id'] ?? $data['chatId'] ?? '');
        $dto->name = (string)($data['name'] ?? '');
        $dto->description = (string)($data['description'] ?? '');
        $dto->chatMode = (string)($data['chat_mode'] ?? '');
        $dto->chatTag = (string)($data['chat_tag'] ?? '');
        $dto->ownerId = (string)($data['owner_id'] ?? '');
        $dto->tenantKey = (string)($data['tenant_key'] ?? '');
        $dto->userCount = (int)($data['user_count'] ?? 0);
        $dto->botCount = (int)($data['bot_count'] ?? 0);
        $dto->isExternal = (bool)($data['external'] ?? false);
        $dto->joinTimeMs = (int)($data['join_time'] ?? 0);

        return $dto;
    }

    public function toArray(): array
    {
        return [
            'chatId' => $this->chatId,
            'name' => $this->name,
            'description' => $this->description,
            'chatMode' => $this->chatMode,
            'chatTag' => $this->chatTag,
            'ownerId' => $this->ownerId,
            'tenantKey' => $this->tenantKey,
            'userCount' => $this->userCount,
            'botCount' => $this->botCount,
            'isExternal' => $this->isExternal,
            'joinTimeMs' => $this->joinTimeMs,
        ];
    }
}
