<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Presenters\BookingPresenter;
use App\Models\Member;
use App\Models\MemberMonth;
use App\Models\Reservation;
use App\Rules\EmailAddress;
use App\Rules\PhoneNumber;
use App\Services\Members\MemberService;
use App\Support\ContactFormat;
use App\Support\JaDate;
use App\Support\MemberNumber;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** 生徒一覧（AdminMembersProps）・生徒の詳細（AdminMemberShowProps）・登録と編集（AdminMemberFormProps） */
class MemberController extends Controller
{
    public function index(Request $request): Response
    {
        $p = BookingPresenter::make();
        $month = JaDate::shiftMonth(JaDate::monthOf($p->today()), 1);
        $filter = $request->query('filter') === 'unsubmitted' ? 'unsubmitted' : 'all';
        $submitted = MemberMonth::query()->where('month', $month)->whereNotNull('submitted_at')->pluck('member_id')->flip();

        $all = Member::query()->where('active', true)->get()
            ->sortBy(fn (Member $m) => MemberNumber::value($m->member_no))->values() // T999 の次の T1000 も順番どおりに
            ->map(fn (Member $m) => ['id' => (string) $m->id, 'memberNo' => $m->member_no, 'name' => $m->name, 'phone' => $m->phone, 'submitted' => $submitted->has($m->id)]);
        $unsubmitted = $all->reject(fn ($m) => $m['submitted'])->values();

        return Inertia::render('admin/members', [
            'month' => $month,
            'monthLabel' => JaDate::monthLabel($month),
            'filter' => $filter,
            'counts' => ['all' => $all->count(), 'unsubmitted' => $unsubmitted->count()],
            'members' => $filter === 'unsubmitted' ? $unsubmitted->all() : $all->all(),
        ]);
    }

    public function show(string $id): Response
    {
        $p = BookingPresenter::make();
        $m = ctype_digit($id) ? Member::query()->find($id) : null;
        $thisMonth = JaDate::monthOf($p->today());

        return Inertia::render('admin/member-show', [
            'member' => $m ? $this->memberView($m) : null,
            'notice' => session('member_notice'),
            'months' => ! $m ? [] : array_map(function (string $month) use ($m, $p) {
                $mm = $m->monthOf($month);

                return [
                    'month' => $month,
                    'label' => JaDate::monthLabel($month),
                    'submitted' => $mm->submitted_at !== null,
                    'changeRemaining' => $mm->changeRemaining(),
                    'sessions' => $m->sessionsIn($month)->map(fn (Reservation $r) => $p->slotLabel($r->slot))->all(),
                ];
            }, [$thisMonth, JaDate::shiftMonth($thisMonth, 1)]),
        ]);
    }

    /** 新しく登録する画面 */
    public function create(): Response
    {
        return Inertia::render('admin/member-form', ['member' => null, 'nextMemberNo' => MemberNumber::next()]);
    }

    public function store(Request $request, MemberService $service): RedirectResponse
    {
        $m = $service->create($this->validated($request, null));

        return redirect()->route('admin.members.show', $m->id)->with('member_notice', "{$m->member_no} {$m->name} さんを登録しました");
    }

    /** 名前・電話番号・メールアドレスを直す画面 */
    public function edit(Member $member): Response
    {
        return Inertia::render('admin/member-form', ['member' => $this->memberView($member), 'nextMemberNo' => null]);
    }

    public function update(Request $request, Member $member, MemberService $service): RedirectResponse
    {
        $service->update($member, $this->validated($request, $member));

        return redirect()->route('admin.members.show', $member->id)->with('member_notice', '保存しました');
    }

    /** @return array{id: string, memberNo: string, name: string, phone: string, email: ?string} */
    private function memberView(Member $m): array
    {
        return ['id' => (string) $m->id, 'memberNo' => $m->member_no, 'name' => $m->name, 'phone' => $m->phone, 'email' => $m->email];
    }

    /**
     * 登録・編集の入力を確かめる（CSV の取り込みと同じ決まり）。全角を半角に、メールは小文字にそろえ、空のメールは null にする
     *
     * @return array{name: string, phone: string, email: ?string}
     */
    private function validated(Request $request, ?Member $member): array
    {
        $request->merge([
            'phone' => ContactFormat::normalizePhone(is_string($request->input('phone')) ? $request->input('phone') : ''),
            'email' => ContactFormat::normalizeEmail(is_string($request->input('email')) ? $request->input('email') : '') ?: null,
        ]);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'phone' => ['required', 'string', 'max:32', new PhoneNumber],
            'email' => ['nullable', 'string', new EmailAddress, Rule::unique('members', 'email')->ignore($member?->id)],
        ], [
            'name.*' => 'お名前を入力してください（100文字まで）',
            'phone.required' => '電話番号を入力してください',
            'email.unique' => 'このメールアドレスは、ほかの生徒さんが使っています',
        ]);

        // 同じ人を2回登録しないように、名前と電話番号が同じ生徒さんがいれば止める
        $twin = Member::sameNameAndPhone($data['name'], $data['phone'], $member?->id)?->member_no;
        if ($twin) {
            throw ValidationException::withMessages(['name' => "同じ名前と電話番号の生徒さん（{$twin}）がもう登録されています"]);
        }

        return ['name' => $data['name'], 'phone' => $data['phone'], 'email' => $data['email'] ?? null];
    }
}
