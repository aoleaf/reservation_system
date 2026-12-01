<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ReservationKind;
use App\Enums\SlotStatus;
use App\Http\Controllers\Controller;
use App\Http\Presenters\BookingPresenter;
use App\Models\Slot;
use App\Services\Booking\SlotService;
use App\Support\JaDate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** カレンダー（/admin/slots?month&date）と枠の状態の切替。props は AdminSlotsProps */
class SlotController extends Controller
{
    public function index(Request $request): Response
    {
        $p = BookingPresenter::make();
        $month = JaDate::isMonth($request->query('month')) ? $request->query('month') : JaDate::monthOf($p->today());
        $next = JaDate::shiftMonth($month, 1);
        $nextDates = JaDate::datesInMonth($next);
        $byDate = $p->slots($month.'-01', $nextDates[count($nextDates) - 1])->groupBy(fn (Slot $s) => $s->dateString());

        $months = array_map(function (string $m) use ($p, $byDate) {
            $dates = JaDate::datesInMonth($m);

            return [
                'month' => $m,
                'label' => JaDate::monthLabel($m),
                'leadingBlanks' => JaDate::weekdayIndex($dates[0]),
                'days' => array_map(function (string $date) use ($p, $byDate) {
                    $slots = ($byDate[$date] ?? collect())->map(fn (Slot $s) => $p->adminSlotCell($s))->values();

                    return $p->calendarDay($date) + [
                        'label' => JaDate::dayLabel($date),
                        'past' => $date < $p->today(), // まとめて選ぶときに、過ぎた日は選べない
                        'closed' => $slots->isNotEmpty() && $slots->every(fn ($s) => $s['status'] === SlotStatus::Closed->value),
                        'slots' => $slots->all(),
                    ];
                }, $dates),
            ];
        }, [$month, $next]);

        return Inertia::render('admin/slots', [
            'month' => $month,
            'prevMonth' => JaDate::shiftMonth($month, -1),
            'nextMonth' => $next,
            'months' => $months,
            'selected' => $this->selected($request->query('date'), $p),
            'notice' => session('slots_notice'),
        ]);
    }

    /** パネルに出す日（?date=）。2か月の外の日でも出せるよう、その日だけ読み直す */
    private function selected(mixed $date, BookingPresenter $p): ?array
    {
        if (! JaDate::isDate($date)) {
            return null;
        }
        $slots = $p->slots($date, $date);

        return [
            'date' => $date,
            'label' => JaDate::dayLabel($date),
            'slots' => $slots->map(fn (Slot $s) => $p->adminSlotCell($s) + ['entries' => $p->entries($s)])->all(),
            'dayAction' => $slots->contains(fn (Slot $s) => $s->status === SlotStatus::Open) ? 'pause'
                : ($slots->contains(fn (Slot $s) => $s->status === SlotStatus::Paused) ? 'resume' : null),
        ];
    }

    /** 枠の状態を切り替える（お休みは予約が無い枠だけ） */
    public function update(Request $request, Slot $slot, SlotService $service): RedirectResponse
    {
        $data = $request->validate(
            ['status' => ['required', Rule::enum(SlotStatus::class)]],
            ['status.*' => '枠の状態を選んでください'],
        );
        $service->setStatus($slot, SlotStatus::from($data['status']));

        return back();
    }

    /** 1日分をまとめて受付停止／再開する（お休みの枠はそのまま） */
    public function updateDay(Request $request, string $date, SlotService $service): RedirectResponse
    {
        abort_unless(JaDate::isDate($date), 404);
        $data = $request->validate(
            ['status' => ['required', Rule::in([SlotStatus::Open->value, SlotStatus::Paused->value])]],
            ['status.*' => '「受付停止」か「再開」を選んでください'],
        );
        $service->setDayStatus($date, SlotStatus::from($data['status']));

        return back();
    }

    /** 選んだ何日かを、まとめてお休みにする／営業に戻す（予約がある枠は受付停止にとどめる） */
    public function updateDays(Request $request, SlotService $service): RedirectResponse
    {
        $p = BookingPresenter::make();
        $data = $request->validate([
            'dates' => ['required', 'array', 'min:1', 'max:62'],
            'dates.*' => ['required', 'string', 'date_format:Y-m-d', 'distinct', 'after_or_equal:'.$p->today()],
            'status' => ['required', Rule::in([SlotStatus::Closed->value, SlotStatus::Open->value])],
        ], [
            'dates.required' => '日を選んでください',
            'dates.min' => '日を選んでください',
            'dates.max' => '一度に選べるのは62日までです',
            'dates.*.after_or_equal' => '過ぎた日は変えられません',
            'dates.*' => '日付を確かめてください',
            'status.*' => '「お休み」か「営業」を選んでください',
        ]);
        $status = SlotStatus::from($data['status']);
        $result = $service->setDaysStatus(array_values(array_unique($data['dates'])), $status);

        $notice = $status === SlotStatus::Closed ? "{$result['days']}日をお休みにしました。" : "{$result['days']}日を営業に戻しました。";
        if ($result['paused']) {
            $notice .= '予約がある枠は、受付停止にしました（連絡してキャンセルを入力すると、お休みにできます）：'
                .implode('、', array_map(fn ($x) => $p->slotLabel($x['slot'])."（{$x['count']}件）", $result['paused']));
        }

        return back()->with('slots_notice', $notice);
    }
}
