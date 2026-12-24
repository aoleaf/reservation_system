<?php

namespace App\Services\Booking;

use App\Enums\SlotStatus;
use App\Models\Slot;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** 枠の状態（営業・受付停止・お休み）の切替。mocks/actions.ts の setSlotStatus・setDayStatus に当たる */
class SlotService
{
    /** お休みにできるのは、席を使っている予約が無い枠だけ */
    public function setStatus(Slot $slot, SlotStatus $status): void
    {
        DB::transaction(function () use ($slot, $status) {
            $locked = Slot::query()->lockForUpdate()->findOrFail($slot->id);
            if ($status === SlotStatus::Closed && $locked->hasHoldingReservations(CarbonImmutable::now())) {
                throw ValidationException::withMessages(['slotId' => '予約が入っている枠はお休みにできません。受付停止にして、キャンセルを入力してからお休みにしてください']);
            }
            $locked->update(['status' => $status]);
        });
    }

    /** 1日分をまとめて受付停止／再開する。お休みの枠はそのまま */
    public function setDayStatus(string $date, SlotStatus $status): void
    {
        $slots = Slot::query()->where('date', $date);
        if (! $slots->exists()) {
            throw ValidationException::withMessages(['date' => 'この日は枠がありません']);
        }
        Slot::query()->where('date', $date)->where('status', '!=', SlotStatus::Closed)->update(['status' => $status]);
    }

    /**
     * 何日かをまとめてお休みにする／営業に戻す。
     * ・お休み：予約が入っている枠はお休みにできないので、受付停止にする（それ以上予約が入らないように）。その枠を返す
     * ・営業：その日の枠をすべて営業にする（受付停止・お休みの枠も）
     * 予約の受付とぶつからないように、枠を lockForUpdate してから予約を数え直す
     *
     * @param  list<string>  $dates  'YYYY-MM-DD'
     * @return array{days: int, paused: list<array{slot: Slot, count: int}>} days は枠のあった日の数。paused は受付停止にとどめた枠と、その予約の数
     */
    public function setDaysStatus(array $dates, SlotStatus $status): array
    {
        return DB::transaction(function () use ($dates, $status) {
            $now = CarbonImmutable::now();
            $slots = Slot::query()->whereIn('date', $dates)->orderBy('date')->orderBy('start_time')->lockForUpdate()->get();
            if ($slots->isEmpty()) {
                throw ValidationException::withMessages(['dates' => '選んだ日には枠がありません']);
            }
            $paused = [];
            foreach ($slots as $slot) {
                $to = $status;
                if ($status === SlotStatus::Closed && $slot->status !== SlotStatus::Closed) {
                    $count = $slot->holdingReservations($now)->count();
                    if ($count > 0) {
                        $to = SlotStatus::Paused;
                        $paused[] = ['slot' => $slot, 'count' => $count];
                    }
                }
                if ($slot->status !== $to) {
                    $slot->update(['status' => $to]);
                }
            }

            return ['days' => $slots->map(fn (Slot $s) => $s->dateString())->unique()->count(), 'paused' => $paused];
        });
    }
}
