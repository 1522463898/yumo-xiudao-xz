<?php

declare(strict_types=1);

namespace Daoyou\Controllers\Api;

use Daoyou\Auth\Auth;
use Daoyou\Http\Request;
use Daoyou\Services\SocialService;

/** 聊天、邮件、好友、师徒、日志。 */
final class SocialController
{
    public function chat(Request $request): array
    {
        Auth::requireUser();
        $c = Auth::maybeCultivator();
        return [
            'list' => (new SocialService())->chat($request->str('channel', 'world'), $request->int('after', 0), $c),
        ];
    }

    public function sendChat(Request $request): array
    {
        $c = Auth::cultivator();
        return (new SocialService())->send($c, $request->str('channel', 'world'), $request->str('content'));
    }

    public function mails(): array
    {
        $c = Auth::cultivator();
        return ['list' => (new SocialService())->mails((int) $c['id'])];
    }

    public function readMail(string $id): array
    {
        $c = Auth::cultivator();
        return (new SocialService())->readMail((int) $c['id'], (int) $id);
    }

    public function sendMail(Request $request): array
    {
        $c = Auth::cultivator();
        return (new SocialService())->sendMail($c, $request->int('receiver_id'), $request->str('title'), $request->str('content'));
    }

    public function friends(): array
    {
        $c = Auth::cultivator();
        return (new SocialService())->friends($c);
    }

    public function addFriend(Request $request): array
    {
        $c = Auth::cultivator();
        return (new SocialService())->addFriend($c, $request->int('friend_id'));
    }

    public function acceptFriend(string $id): array
    {
        $c = Auth::cultivator();
        return (new SocialService())->acceptFriend($c, (int) $id);
    }

    public function mentors(): array
    {
        $c = Auth::cultivator();
        return (new SocialService())->mentorships($c);
    }

    public function bindMentor(Request $request): array
    {
        $c = Auth::cultivator();
        return (new SocialService())->bindMentor($c, $request->int('mentor_id'));
    }

    public function journals(Request $request): array
    {
        $c = Auth::cultivator();
        return (new SocialService())->journals((int) $c['id'], $request->int('page', 1), $request->int('size', 20));
    }

    public function writeJournal(Request $request): array
    {
        $c = Auth::cultivator();
        return (new SocialService())->writeJournal(
            $c,
            $request->str('title'),
            $request->str('content'),
            $request->bool('is_public', true)
        );
    }
}
