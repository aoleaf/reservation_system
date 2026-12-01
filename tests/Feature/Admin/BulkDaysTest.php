<?php

namespace Tests\Feature\Admin;

use App\Enums\ReservationStatus;
use App\Enums\SlotStatus;
use App\Enums\UserRole;
use App\Models\Reservation;
use App\Models\Slot;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** カレンダーで何日かを選んで、まとめてお休み／営業にする */
class BulkDaysTest extends TestCase
{
    use RefreshDatabase;

    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow('2026-12-01 10:00');
        $this->staff = User::factory()->create(['role' => UserRole::Staff]);
        foreach (['2026-11-30', '2026-12-24', '2026-12-25', '2026-12-26'] as $date) {
            foreach ([['10:00', '12:00'], ['13:00', '15:00'], ['15:30', '17:30']] as [$start, $end]) {
                Slot::factory()->create(['date' => $date, 'start_time' => $start, 'end_time' => $end]);
            }
        }
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function slot(string $date, string $start): Slot
    {
        return Slot::query()->where('date', $date)->where('start_time', 'like', $start.'%')->sole();
    }

    /** @return array<string, string> 'YYYY-MM-DD HH:MM' => status */
    private function statuses(string ...$dates): array
    {
        return Slot::query()->whereIn('date', $dates)->orderBy('date')->orderBy('start_time')->get()
            ->mapWithKeys(fn (Slot $s) => [$s->dateString().' '.$s->startHm() => $s->status->value])->all();
    }

    public function test_まとめてお休み_予約がある枠は受付停止にとどめて知らせる(): void
    {
        $busy = $this->slot('2026-12-25', '10:00');
        Reservation::factory()->for($busy)->create();
        Reservation::factory()->for($busy)->create();
        // キャンセル済みの予約は、お休みのじゃまをしない
        Reservation::factory()->for($this->slot('2026-12-25', '13:00'))->create(['status' => ReservationStatus::Canceled]);

        $this->actingAs($this->staff)->from('/admin/slots')
            ->patch('/admin/days', ['dates' => ['2026-12-24', '2026-12-25'], 'status' => 'closed'])
            ->assertRedirect('/admin/slots')->assertSessionHasNoErrors();

        $this->assertSame([
            '2026-12-24 10:00' => 'closed', '2026-12-24 13:00' => 'closed', '2026-12-24 15:30' => 'closed',
            '2026-12-25 10:00' => 'paused', '2026-12-25 13:00' => 'closed', '2026-12-25 15:30' => 'closed',
        ], $this->statuses('2026-12-24', '2026-12-25'));
        $this->assertSame('open', $this->slot('2026-12-26', '10:00')->status->value); // 選んでいない日はそのまま

        $this->actingAs($this->staff)->get('/admin/slots?month=2026-12')->assertInertia(fn (Assert $page) => $page
            ->where('notice', '2日をお休みにしました。予約がある枠は、受付停止にしました（連絡してキャンセルを入力すると、お休みにできます）：12月25日（金） 10:00〜12:00（2件）')
        );
    }

    public function test_まとめて営業に戻す_受付停止もお休みも営業にする(): void
    {
        $this->slot('2026-12-24', '10:00')->update(['status' => SlotStatus::Closed]);
        $this->slot('2026-12-24', '13:00')->update(['status' => SlotStatus::Paused]);

        $this->actingAs($this->staff)->patch('/admin/days', ['dates' => ['2026-12-24'], 'status' => 'open'])->assertSessionHasNoErrors();

        $this->assertSame(['open'], array_values(array_unique($this->statuses('2026-12-24'))));
        $this->actingAs($this->staff)->get('/admin/slots?month=2026-12')->assertInertia(fn (Assert $page) => $page->where('notice', '1日を営業に戻しました。'));
    }

    public function test_過ぎた日_枠の無い日_おかしな入力はエラーで何も変えない(): void
    {
        $this->actingAs($this->staff)->patch('/admin/days', ['dates' => ['2026-11-30', '2026-12-24'], 'status' => 'closed'])
            ->assertSessionHasErrors(['dates.0' => '過ぎた日は変えられません']);
        $this->actingAs($this->staff)->patch('/admin/days', ['dates' => ['2027-03-01'], 'status' => 'closed'])
            ->assertSessionHasErrors(['dates' => '選んだ日には枠がありません']);
        $this->actingAs($this->staff)->patch('/admin/days', ['dates' => [], 'status' => 'closed'])->assertSessionHasErrors(['dates']);
        $this->actingAs($this->staff)->patch('/admin/days', ['dates' => ['2026/12/24'], 'status' => 'closed'])->assertSessionHasErrors(['dates.0']);
        $this->actingAs($this->staff)->patch('/admin/days', ['dates' => ['2026-12-24'], 'status' => 'paused'])->assertSessionHasErrors(['status']);

        $this->assertSame(0, Slot::query()->where('status', '!=', SlotStatus::Open)->count());
    }

    public function test_カレンダーの日に過ぎた日かどうかを渡す(): void
    {
        $this->actingAs($this->staff)->get('/admin/slots?month=2026-11')->assertInertia(fn (Assert $page) => $page
            ->where('months.0.days.29.date', '2026-11-30')
            ->where('months.0.days.29.past', true)
            ->where('months.1.days.0.date', '2026-12-01')
            ->where('months.1.days.0.past', false) // 今日は選べる
        );
    }

    public function test_スタッフでない人は変えられない(): void
    {
        $this->actingAs(User::factory()->create(['role' => UserRole::Member]))
            ->patch('/admin/days', ['dates' => ['2026-12-24'], 'status' => 'closed'])->assertForbidden();
        $this->assertSame(0, Slot::query()->where('status', '!=', SlotStatus::Open)->count());
    }
}
