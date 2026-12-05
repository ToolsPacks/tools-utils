<?php
declare(strict_types=1);

namespace app\utils\Lark\Dto;

/**
 * 归一化后的飞书消息。
 *
 * content 是给抽取用的纯文本，contentJson 保留原始载荷用于回溯与重新解析；
 * 两者都保留是为了在归一化规则调整后不必重新拉取消息。
 */
class LarkMessage
{
    public string $messageId = '';
    public string $chatId = '';
    public string $msgType = '';
    public string $content = '';
    /** @var array<int, array{open_id:string, name:string, key:string}> */
    public array $mentions = [];
    public ?string $threadId = null;
    public ?string $rootId = null;
    public ?string $parentId = null;
    public int $createTimeMs = 0;
    public int $updateTimeMs = 0;
    public string $senderOpenId = '';
    public string $senderType = '';
    public string $senderId = '';
    public bool $isRecalled = false;
    public bool $isSystem = false;
    public string $contentJson = '';

    public static function fromArray(array $data): self
    {
        $dto = new self();
        $dto->messageId = (string)($data['messageId'] ?? '');
        $dto->chatId = (string)($data['chatId'] ?? '');
        $dto->msgType = (string)($data['msgType'] ?? '');
        $dto->content = (string)($data['content'] ?? '');
        $dto->mentions = is_array($data['mentions'] ?? null) ? $data['mentions'] : [];
        $dto->threadId = isset($data['threadId']) ? (string)$data['threadId'] : null;
        $dto->rootId = isset($data['rootId']) ? (string)$data['rootId'] : null;
        $dto->parentId = isset($data['parentId']) ? (string)$data['parentId'] : null;
        $dto->createTimeMs = (int)($data['createTimeMs'] ?? 0);
        $dto->updateTimeMs = (int)($data['updateTimeMs'] ?? 0);
        $dto->senderOpenId = (string)($data['senderOpenId'] ?? '');
        $dto->senderType = (string)($data['senderType'] ?? '');
        $dto->senderId = (string)($data['senderId'] ?? '');
        $dto->isRecalled = (bool)($data['isRecalled'] ?? false);
        $dto->isSystem = (bool)($data['isSystem'] ?? false);
        $dto->contentJson = (string)($data['contentJson'] ?? '');

        return $dto;
    }

    public function toArray(): array
    {
        return [
            'messageId' => $this->messageId,
            'chatId' => $this->chatId,
            'msgType' => $this->msgType,
            'content' => $this->content,
            'mentions' => $this->mentions,
            'threadId' => $this->threadId,
            'rootId' => $this->rootId,
            'parentId' => $this->parentId,
            'createTimeMs' => $this->createTimeMs,
            'updateTimeMs' => $this->updateTimeMs,
            'senderOpenId' => $this->senderOpenId,
            'senderType' => $this->senderType,
            'senderId' => $this->senderId,
            'isRecalled' => $this->isRecalled,
            'isSystem' => $this->isSystem,
            'contentJson' => $this->contentJson,
        ];
    }

    public function mentionNames(): array
    {
        $names = [];
        foreach ($this->mentions as $mention) {
            if (($mention['name'] ?? '') !== '') {
                $names[] = $mention['name'];
            }
        }

        return $names;
    }
}
