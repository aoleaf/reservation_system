<?php

namespace Tests\Feature\Admin;

use App\Enums\UserRole;
use App\Models\Member;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** スタッフの管理画面からの、生徒さんの登録と編集 */
class MemberFormTest extends TestCase
{
    use RefreshDatabase;

    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();
        $this->staff = User::factory()->create(['role' => UserRole::Staff]);
    }

    public function test_登録の画面は次の会員番号を出す(): void
    {
        Member::factory()->create(['member_no' => 'T042', 'active' => false]); // 退会した人の番号も使い回さない
        $this->actingAs($this->staff)->get('/admin/members/new')->assertInertia(fn (Assert $page) => $page
            ->component('admin/member-form')
            ->where('member', null)
            ->where('nextMemberNo', 'T043')
        );
    }

    public function test_登録すると番号を振り_入力をそろえて_詳細へ(): void
    {
        Member::factory()->create(['member_no' => 'T005']);
        $res = $this->actingAs($this->staff)->post('/admin/members', ['name' => '佐藤 陽子', 'phone' => '０９０ー１１１１ー２２２２', 'email' => ' Yoko@Example.JP ']);

        $m = Member::query()->where('member_no', 'T006')->firstOrFail();
        $this->assertSame(['佐藤 陽子', '090-1111-2222', 'yoko@example.jp', true], [$m->name, $m->phone, $m->email, $m->active]);
        $res->assertRedirect("/admin/members/{$m->id}");
        $this->actingAs($this->staff)->get("/admin/members/{$m->id}")->assertInertia(fn (Assert $page) => $page
            ->where('member.memberNo', 'T006')
            ->where('notice', 'T006 佐藤 陽子 さんを登録しました')
        );
    }

    public function test_メールが空なら_null_で登録する(): void
    {
        $this->actingAs($this->staff)->post('/admin/members', ['name' => '鈴木 美咲', 'phone' => '090-3333-4444', 'email' => ''])->assertSessionHasNoErrors();
        $this->assertNull(Member::query()->sole()->email);
    }

    public function test_入力の誤りは項目ごとのエラーで_何も入れない(): void
    {
        $this->actingAs($this->staff)->post('/admin/members', ['name' => '', 'phone' => '090-1111', 'email' => 'not-an-email'])
            ->assertSessionHasErrors(['name', 'phone', 'email']);
        $this->actingAs($this->staff)->post('/admin/members', ['name' => 'a', 'phone' => '', 'email' => ''])
            ->assertSessionHasErrors(['phone' => '電話番号を入力してください']);
        $this->assertSame(0, Member::query()->count());
    }

    public function test_ほかの生徒さんのメール_同じ名前と電話番号はエラー(): void
    {
        Member::factory()->create(['member_no' => 'T001', 'name' => '佐藤 陽子', 'phone' => '090-1111-2222', 'email' => 'yoko@example.jp']);
        $this->actingAs($this->staff)->post('/admin/members', ['name' => '別の人', 'phone' => '090-9999-9999', 'email' => 'YOKO@example.jp'])
            ->assertSessionHasErrors(['email' => 'このメールアドレスは、ほかの生徒さんが使っています']);
        // 電話番号は数字だけで比べる（ハイフンの有無では別の人にしない）
        foreach (['090-1111-2222', '09011112222', '090(1111)2222'] as $phone) {
            $this->actingAs($this->staff)->post('/admin/members', ['name' => '佐藤 陽子', 'phone' => $phone, 'email' => ''])
                ->assertSessionHasErrors(['name' => '同じ名前と電話番号の生徒さん（T001）がもう登録されています']);
        }
        // 名前が違えば、同じ電話番号でも登録できる（家族で同じ番号のとき）
        $this->actingAs($this->staff)->post('/admin/members', ['name' => '佐藤 花子', 'phone' => '09011112222', 'email' => ''])->assertSessionHasNoErrors();
        $this->assertSame(2, Member::query()->count());
    }

    public function test_編集の画面と保存_会員番号は変わらない(): void
    {
        $m = Member::factory()->create(['member_no' => 'T007', 'name' => '佐藤 陽子', 'phone' => '090-1111-2222', 'email' => null]);
        $this->actingAs($this->staff)->get("/admin/members/{$m->id}/edit")->assertInertia(fn (Assert $page) => $page
            ->component('admin/member-form')
            ->where('member', ['id' => (string) $m->id, 'memberNo' => 'T007', 'name' => '佐藤 陽子', 'phone' => '090-1111-2222', 'email' => null])
            ->where('nextMemberNo', null)
        );

        $this->actingAs($this->staff)->patch("/admin/members/{$m->id}", ['name' => '佐藤 ようこ', 'phone' => '03-1234-5678', 'email' => 'yoko@example.jp', 'member_no' => 'T999'])
            ->assertRedirect("/admin/members/{$m->id}");
        $m->refresh();
        $this->assertSame(['T007', '佐藤 ようこ', '03-1234-5678', 'yoko@example.jp'], [$m->member_no, $m->name, $m->phone, $m->email]);

        // 自分のメールアドレスのままでも保存できる（ほかの人と重なったことにしない）
        $this->actingAs($this->staff)->patch("/admin/members/{$m->id}", ['name' => '佐藤 ようこ', 'phone' => '03-1234-5678', 'email' => 'yoko@example.jp'])
            ->assertSessionHasNoErrors();
    }

    public function test_ログインしたことのある生徒さんは_users_のメールも合わせる(): void
    {
        $user = User::factory()->create(['role' => UserRole::Member, 'email' => 'old@example.jp']);
        $m = Member::factory()->create(['email' => 'old@example.jp', 'user_id' => $user->id]);
        $this->actingAs($this->staff)->patch("/admin/members/{$m->id}", ['name' => '新しい 名前', 'phone' => '090-1111-2222', 'email' => 'new@example.jp']);
        $this->assertSame(['新しい 名前', 'new@example.jp'], [$user->fresh()->name, $user->fresh()->email]);

        // メールを消したときは users を触らない（users のメールは空にできない）
        $this->actingAs($this->staff)->patch("/admin/members/{$m->id}", ['name' => '新しい 名前', 'phone' => '090-1111-2222', 'email' => '']);
        $this->assertNull($m->fresh()->email);
        $this->assertSame('new@example.jp', $user->fresh()->email);
    }

    public function test_スタッフでない人は登録も編集もできない(): void
    {
        $m = Member::factory()->create();
        $other = User::factory()->create(['role' => UserRole::Member]);
        $this->actingAs($other)->get('/admin/members/new')->assertForbidden();
        $this->actingAs($other)->post('/admin/members', ['name' => 'a', 'phone' => '090-1111-2222'])->assertForbidden();
        $this->actingAs($other)->patch("/admin/members/{$m->id}", ['name' => 'a', 'phone' => '090-1111-2222'])->assertForbidden();
        $this->assertSame(1, Member::query()->count());
    }
}
