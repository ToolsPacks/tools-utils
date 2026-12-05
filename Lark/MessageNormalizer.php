<?php
declare(strict_types=1);

namespace app\utils\Lark;

use app\utils\Lark\Dto\LarkMessage;

/**
 * 把飞书原始消息转成统一结构。
 *
 * 归一化规则改动只影响解析，不影响已入库的原始 content_json，
 * 因此规则迭代后可以离线重放，不需要重新调飞书接口。
 */
class MessageNormalizer
{
    /**
     * 各消息类型在纯文本里的占位描述。抽取时这些占位不参与语义判断，
     * 但保留下来可以让人看出"这里原本有个附件"。
     */
    private const TYPE_PLACEHOLDERS = [
        'image' => '[图片]',
        'file' => '[文件]',
        'audio' => '[语音]',
        'media' => '[视频]',
        'video' => '[视频]',
        'sticker' => '[表情]',
        'folder' => '[文件夹]',
        'location' => '[位置]',
        'interactive' => '[卡片消息]',
        'share_chat' => '[群名片]',
        'share_user' => '[个人名片]',
        'merge_forward' => '[合并转发]',
        'hongbao' => '[红包]',
        'calendar' => '[日程]',
        'todo' => '[任务]',
        'vote' => '[投票]',
    ];

    public function normalize(array $item): LarkMessage
    {
        $msgType = (string)($item['msg_type'] ?? '');
        $contentJson = (string)($item['body']['content'] ?? '');
        $mentions = $this->parseMentions($item['mentions'] ?? []);

        $dto = LarkMessage::fromArray([
            'messageId' => (string)($item['message_id'] ?? ''),
            'chatId' => (string)($item['chat_id'] ?? ''),
            'msgType' => $msgType,
            'content' => $this->extractText($msgType, $contentJson, $mentions),
            'mentions' => array_values($mentions),
            'threadId' => $this->strOrNull($item['thread_id'] ?? null),
            'rootId' => $this->strOrNull($item['root_id'] ?? null),
            'parentId' => $this->strOrNull($item['parent_id'] ?? null),
            'createTimeMs' => (int)($item['create_time'] ?? 0),
            'updateTimeMs' => (int)($item['update_time'] ?? 0),
            'senderOpenId' => (string)($item['sender']['id'] ?? ''),
            'senderType' => (string)($item['sender']['sender_type'] ?? ''),
            'senderId' => (string)($item['sender']['id'] ?? ''),
            'isRecalled' => (bool)($item['deleted'] ?? false),
            'isSystem' => $msgType === 'system',
            'contentJson' => $contentJson,
        ]);

        return $dto;
    }

    /**
     * 是否值得进入抽取队列。
     *
     * 判定刻意保守：宁可多抽几条噪音，也不要把一句话就能说完的需求丢掉。
     * 真正的降噪交给 LLM 的置信度与人工确认。
     */
    public function looksExtractable(LarkMessage $message, int $minLength = 4): bool
    {
        if ($message->isRecalled || $message->isSystem) {
            return false;
        }

        if (!in_array($message->msgType, ['text', 'post'], true)) {
            return false;
        }

        $text = trim($message->content);
        if ($text === '') {
            return false;
        }

        // 纯链接、纯标点、纯表情一律跳过
        $stripped = preg_replace('/https?:\/\/\S+/u', '', $text) ?? $text;
        $stripped = preg_replace('/[\s\p{P}\p{S}]+/u', '', $stripped) ?? $stripped;

        return mb_strlen($stripped) >= $minLength;
    }

    /**
     * @param array<int, array> $rawMentions
     * @return array<string, array{open_id:string, name:string, key:string}>
     */
    private function parseMentions(array $rawMentions): array
    {
        $result = [];
        foreach ($rawMentions as $mention) {
            if (!is_array($mention)) {
                continue;
            }
            $key = (string)($mention['key'] ?? '');
            if ($key === '') {
                continue;
            }
            $result[$key] = [
                'open_id' => (string)($mention['id']['open_id'] ?? ''),
                'name' => (string)($mention['name'] ?? ''),
                'key' => $key,
            ];
        }

        return $result;
    }

    /**
     * @param array<string, array{open_id:string, name:string, key:string}> $mentions
     */
    private function extractText(string $msgType, string $contentJson, array $mentions): string
    {
        if ($contentJson === '') {
            return '';
        }

        $decoded = json_decode($contentJson, true);
        if (!is_array($decoded)) {
            return '';
        }

        $text = match ($msgType) {
            'text' => $this->replaceMentionKeys((string)($decoded['text'] ?? ''), $mentions),
            'post' => $this->flattenPost($decoded),
            'system' => $this->flattenSystem($decoded),
            'file' => '[文件]' . (isset($decoded['file_name']) ? ' ' . $decoded['file_name'] : ''),
            'share_chat' => '[群名片]' . (isset($decoded['chat_id']) ? ' ' . $decoded['chat_id'] : ''),
            'share_user' => '[个人名片]' . (isset($decoded['user_id']) ? ' ' . $decoded['user_id'] : ''),
            default => self::TYPE_PLACEHOLDERS[$msgType] ?? '',
        };

        return trim($text);
    }

    /**
     * 富文本消息结构是二维数组：外层是段落，内层是片段。
     * 段落之间必须换行，否则多段需求会被拼成一整句，语义会变。
     */
    private function flattenPost(array $decoded): string
    {
        $body = $decoded;
        if (isset($decoded['zh_cn']) && is_array($decoded['zh_cn'])) {
            $body = $decoded['zh_cn'];
        } elseif (isset($decoded['en_us']) && is_array($decoded['en_us'])) {
            $body = $decoded['en_us'];
        }

        $lines = [];
        if (isset($body['title']) && is_string($body['title']) && $body['title'] !== '') {
            $lines[] = $body['title'];
        }

        $paragraphs = $body['content'] ?? [];
        if (!is_array($paragraphs)) {
            return implode("\n", $lines);
        }

        foreach ($paragraphs as $paragraph) {
            if (!is_array($paragraph)) {
                continue;
            }
            $line = '';
            foreach ($paragraph as $node) {
                if (!is_array($node)) {
                    continue;
                }
                $line .= $this->flattenPostNode($node);
            }
            if (trim($line) !== '') {
                $lines[] = $line;
            }
        }

        return implode("\n", $lines);
    }

    private function flattenPostNode(array $node): string
    {
        $tag = (string)($node['tag'] ?? '');

        return match ($tag) {
            'text' => (string)($node['text'] ?? ''),
            'a' => (string)($node['text'] ?? '') . (isset($node['href']) ? ' ' . $node['href'] : ''),
            'at' => '@' . (string)($node['user_name'] ?? $node['user_id'] ?? ''),
            'img' => '[图片]',
            'media' => '[视频]',
            'emotion' => '[表情]',
            'code_block' => (string)($node['text'] ?? ''),
            'hr' => "\n---\n",
            default => '',
        };
    }

    /**
     * 系统消息的 template 是英文模板串，这里只做占位替换，
     * 不追求翻译：它的用途是让人看出"发生了什么"，不参与需求抽取。
     */
    private function flattenSystem(array $decoded): string
    {
        $template = (string)($decoded['template'] ?? '');
        if ($template === '') {
            return '[系统消息]';
        }

        $replacements = [];
        foreach ($decoded as $key => $value) {
            if ($key === 'template' || $key === 'divider_text') {
                continue;
            }
            if (is_array($value)) {
                $names = [];
                foreach ($value as $entry) {
                    if (is_string($entry)) {
                        $names[] = $entry;
                    } elseif (is_array($entry)) {
                        $names[] = (string)($entry['name'] ?? $entry['user_id'] ?? '');
                    }
                }
                $replacements['{' . $key . '}'] = implode('、', array_filter($names));
            } elseif (is_scalar($value)) {
                $replacements['{' . $key . '}'] = (string)$value;
            }
        }

        return strtr($template, $replacements);
    }

    /**
     * 文本消息里的 @ 是 `@_user_1` 这种占位，需要替换成真实姓名，
     * 否则抽取时会把占位符当成正文的一部分。
     */
    private function replaceMentionKeys(string $text, array $mentions): string
    {
        if ($text === '' || $mentions === []) {
            return $text;
        }

        $map = [];
        foreach ($mentions as $key => $mention) {
            $name = $mention['name'] !== '' ? $mention['name'] : $mention['open_id'];
            $map[$key] = '@' . $name;
        }

        return strtr($text, $map);
    }

    private function strOrNull(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return (string)$value;
    }
}
