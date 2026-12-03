<?php

declare(strict_types=1);

namespace Daoyou\Services;

use Daoyou\Core\ApiException;
use Daoyou\Core\Database;
use Daoyou\Core\Setting;
use Daoyou\Support\Util;

/** 聊天、邮件、好友、师徒、修行日志。 */
final class SocialService
{
    /** @return array<int, array<string, mixed>> */
    public function chat(string $channel, int $afterId = 0, ?array $c = null): array
    {
        $channel = in_array($channel, ['world', 'sect'], true) ? $channel : 'world';
        $params = [$channel];
        $sql = 'SELECT * FROM `dy_chat_messages` WHERE channel = ?';
        if ($channel === 'sect') {
            if ($c === null || empty($c['sect_id'])) {
                return [];
            }
            $sql .= ' AND sender_id IN (SELECT id FROM `dy_cultivators` WHERE sect_id = ?)';
            $params[] = $c['sect_id'];
        }
        if ($afterId > 0) {
            $sql .= ' AND id > ?';
            $params[] = $afterId;
        }
        $sql .= ' ORDER BY id DESC LIMIT 50';
        $rows = Database::fetchAll($sql, $params);
        return array_reverse($rows);
    }

    public function send(array $c, string $channel, string $content): array
    {
        $channel = in_array($channel, ['world', 'sect'], true) ? $channel : 'world';
        if ($channel === 'sect' && empty($c['sect_id'])) {
            throw new ApiException('你尚未加入宗门');
        }
        $content = Util::cleanText($content, 200);
        if ($content === '') {
            throw new ApiException('说点什么吧');
        }

        $last = Database::fetch(
            'SELECT created_at FROM `dy_chat_messages` WHERE sender_id = ? ORDER BY id DESC LIMIT 1',
            [$c['id']]
        );
        $cooldown = Setting::int('world_chat_cooldown', 3);
        if ($last !== null && time() - strtotime((string) $last['created_at']) < $cooldown) {
            throw new ApiException('发言太快，歇一歇再说');
        }

        $id = Database::insert('dy_chat_messages', [
            'channel'     => $channel,
            'sender_id'   => $c['id'],
            'sender_name' => $c['name'],
            'content'     => $content,
        ]);
        (new ProgressService())->record((int) $c['id'], 'chat', 1, (int) ($c['sect_id'] ?? 0));

        return Database::fetch('SELECT * FROM `dy_chat_messages` WHERE id = ?', [$id]);
    }

    /** @return array<int, array<string, mixed>> */
    public function mails(int $cid): array
    {
        return Database::fetchAll(
            'SELECT * FROM `dy_mails` WHERE receiver_id = ? ORDER BY id DESC LIMIT 50',
            [$cid]
        );
    }

    public function readMail(int $cid, int $mailId): array
    {
        $mail = Database::fetch('SELECT * FROM `dy_mails` WHERE id = ? AND receiver_id = ?', [$mailId, $cid]);
        if ($mail === null) {
            throw new ApiException('邮件不存在');
        }
        Database::execute('UPDATE `dy_mails` SET is_read = 1 WHERE id = ?', [$mailId]);

        $attachments = Util::json($mail['attachments'] ?? null);
        $claimed = [];
        if (!empty($attachments) && empty($mail['is_read'])) {
            foreach ($attachments as $attachment) {
                $itemId = (int) ($attachment['item_id'] ?? 0);
                $quantity = (int) ($attachment['quantity'] ?? 1);
                if ($itemId > 0) {
                    (new CultivatorService())->giveItem($cid, $itemId, $quantity);
                    $claimed[] = ['item_id' => $itemId, 'quantity' => $quantity];
                }
            }
            Database::execute('UPDATE `dy_mails` SET attachments = NULL WHERE id = ?', [$mailId]);
        }

        return [
            'mail'     => $mail,
            'claimed'  => $claimed,
            'message'  => $claimed === [] ? '已读。' : '附件已收入背包。',
        ];
    }

    public function sendMail(array $c, int $receiverId, string $title, string $content): array
    {
        $receiver = Database::fetch('SELECT id FROM `dy_cultivators` WHERE id = ?', [$receiverId]);
        if ($receiver === null) {
            throw new ApiException('收件人不存在');
        }
        Database::insert('dy_mails', [
            'sender_id'   => $c['id'],
            'receiver_id' => $receiverId,
            'title'       => Util::cleanText($title, 60) ?: '无题',
            'content'     => Util::cleanText($content, 1000),
        ]);
        return ['message' => '信已送出。'];
    }

    /** 系统邮件（含附件）。 */
    public static function systemMail(int $receiverId, string $title, string $content, array $attachments = []): void
    {
        Database::insert('dy_mails', [
            'sender_id'   => 0,
            'receiver_id' => $receiverId,
            'title'       => $title,
            'content'     => $content,
            'attachments' => $attachments === [] ? null : json_encode($attachments, JSON_UNESCAPED_UNICODE),
        ]);
    }

    /** @return array<string, mixed> */
    public function friends(array $c): array
    {
        $rows = Database::fetchAll(
            'SELECT f.*, c.name, c.realm, c.stage, c.last_active_at FROM `dy_friends` f
             INNER JOIN `dy_cultivators` c ON c.id = f.friend_id
             WHERE f.user_id = ? ORDER BY f.id DESC',
            [$c['id']]
        );
        return [
            'friends'   => array_values(array_filter($rows, static fn (array $r): bool => $r['status'] === 'accepted')),
            'pending'   => array_values(array_filter($rows, static fn (array $r): bool => $r['status'] === 'pending')),
            'incoming'  => Database::fetchAll(
                'SELECT f.id, f.user_id, c.name, c.realm, c.stage FROM `dy_friends` f
                 INNER JOIN `dy_cultivators` c ON c.id = f.user_id
                 WHERE f.friend_id = ? AND f.status = "pending" ORDER BY f.id DESC',
                [$c['id']]
            ),
        ];
    }

    public function addFriend(array $c, int $friendId): array
    {
        if ($friendId === (int) $c['id']) {
            throw new ApiException('不能添加自己');
        }
        $exists = Database::fetch('SELECT id FROM `dy_cultivators` WHERE id = ?', [$friendId]);
        if ($exists === null) {
            throw new ApiException('找不到这位道友');
        }
        $row = Database::fetch('SELECT * FROM `dy_friends` WHERE user_id = ? AND friend_id = ?', [$c['id'], $friendId]);
        if ($row !== null) {
            throw new ApiException('已经发送过请求了');
        }
        Database::insert('dy_friends', ['user_id' => $c['id'], 'friend_id' => $friendId, 'status' => 'pending']);
        return ['message' => '已发送道友请求。'];
    }

    public function acceptFriend(array $c, int $requestId): array
    {
        $request = Database::fetch('SELECT * FROM `dy_friends` WHERE id = ? AND friend_id = ? AND status = "pending"', [$requestId, $c['id']]);
        if ($request === null) {
            throw new ApiException('没有这条道友请求');
        }
        Database::execute('UPDATE `dy_friends` SET status = "accepted" WHERE id = ?', [$requestId]);
        $reverse = Database::fetch('SELECT id FROM `dy_friends` WHERE user_id = ? AND friend_id = ?', [$c['id'], $request['user_id']]);
        if ($reverse === null) {
            Database::insert('dy_friends', ['user_id' => $c['id'], 'friend_id' => $request['user_id'], 'status' => 'accepted']);
        } else {
            Database::execute('UPDATE `dy_friends` SET status = "accepted" WHERE id = ?', [$reverse['id']]);
        }
        return ['message' => '你们成为了道友。'];
    }

    /** 师徒。 */
    public function mentorships(array $c): array
    {
        return [
            'as_apprentice' => Database::fetch(
                'SELECT m.*, c.name AS mentor_name, c.realm, c.stage FROM `dy_mentorships` m
                 INNER JOIN `dy_cultivators` c ON c.id = m.mentor_id WHERE m.apprentice_id = ? LIMIT 1',
                [$c['id']]
            ),
            'apprentices' => Database::fetchAll(
                'SELECT m.*, c.name AS apprentice_name, c.realm, c.stage FROM `dy_mentorships` m
                 INNER JOIN `dy_cultivators` c ON c.id = m.apprentice_id WHERE m.mentor_id = ? ORDER BY m.id DESC LIMIT 20',
                [$c['id']]
            ),
        ];
    }

    public function bindMentor(array $c, int $mentorId): array
    {
        if ($mentorId === (int) $c['id']) {
            throw new ApiException('不能拜自己为师');
        }
        $mentor = Database::fetch('SELECT * FROM `dy_cultivators` WHERE id = ?', [$mentorId]);
        if ($mentor === null) {
            throw new ApiException('找不到这位前辈');
        }
        if ((int) $mentor['realm'] * 4 + (int) $mentor['stage'] < (int) $c['realm'] * 4 + (int) $c['stage'] + 2) {
            throw new ApiException('对方修为至少要高出你两个层次');
        }
        if (Database::fetch('SELECT id FROM `dy_mentorships` WHERE apprentice_id = ?', [$c['id']]) !== null) {
            throw new ApiException('你已经有师父了');
        }
        Database::insert('dy_mentorships', ['mentor_id' => $mentorId, 'apprentice_id' => $c['id']]);
        return ['message' => '你拜 ' . $mentor['name'] . ' 为师，修行路上多了一盏灯。'];
    }

    public function mentorBonus(int $cid): float
    {
        return Database::fetch('SELECT id FROM `dy_mentorships` WHERE apprentice_id = ?', [$cid]) !== null ? 1.05 : 1.0;
    }

    /** 修行日志。 */
    public function journals(int $cid, int $page = 1, int $size = 20): array
    {
        [$page, $size, $offset] = Util::paging($page, $size);
        $rows = Database::fetchAll(
            'SELECT j.*, c.name FROM `dy_journals` j INNER JOIN `dy_cultivators` c ON c.id = j.cultivator_id
             WHERE j.cultivator_id = ? OR j.is_public = 1 ORDER BY j.id DESC LIMIT ' . $size . ' OFFSET ' . $offset,
            [$cid]
        );
        $total = (int) (Database::value('SELECT COUNT(*) FROM `dy_journals`') ?? 0);
        return ['list' => $rows, 'total' => $total, 'page' => $page, 'size' => $size];
    }

    public function writeJournal(array $c, string $title, string $content, bool $isPublic): array
    {
        $title = Util::cleanText($title, 60);
        $content = Util::cleanText($content, 2000);
        if ($title === '' || $content === '') {
            throw new ApiException('标题与正文都不能为空');
        }
        Database::insert('dy_journals', [
            'cultivator_id' => $c['id'],
            'title'         => $title,
            'content'       => $content,
            'is_public'     => $isPublic ? 1 : 0,
        ]);
        return ['message' => '已记入修行日志。'];
    }
}
