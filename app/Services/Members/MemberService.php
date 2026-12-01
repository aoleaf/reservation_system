<?php

namespace App\Services\Members;

use App\Models\Member;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/** スタッフの管理画面からの、生徒さんの登録と編集 */
class MemberService
{
    /** 同時に登録して会員番号が重なったときに、振り直す回数 */
    private const TRIES = 3;

    /**
     * 新しく登録する。会員番号は Member が自動で振る（今ある番号の最大 ＋ 1）
     *
     * @param  array{name: string, phone: string, email: ?string}  $data
     */
    public function create(array $data): Member
    {
        for ($try = 1; ; $try++) {
            try {
                return DB::transaction(fn () => Member::query()->create($data + ['active' => true]));
            } catch (UniqueConstraintViolationException $e) {
                // ほかのスタッフが同時に登録して、同じ番号を取った。番号を引き直す（メールの重なりは先に確かめてある）
                if ($try >= self::TRIES) {
                    throw $e;
                }
            }
        }
    }

    /**
     * 名前・電話番号・メールアドレスを直す（会員番号は変えない）。
     * 一度ログインした生徒さんは users にもメールアドレスがあるので、そちらも合わせる
     * （古いアドレスが users に残ると、そのアドレスを別の生徒さんが使ったときにログインできなくなるため）
     *
     * @param  array{name: string, phone: string, email: ?string}  $data
     */
    public function update(Member $member, array $data): Member
    {
        return DB::transaction(function () use ($member, $data) {
            $member->fill($data)->save();
            if ($member->user && $member->email !== null) {
                $member->user->update(['name' => $member->name, 'email' => $member->email]);
            }

            return $member;
        });
    }
}
