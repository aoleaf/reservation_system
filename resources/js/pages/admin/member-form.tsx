import AdminShell from '@/components/admin-shell';
import { createMember, updateMember } from '@/lib/actions';
import { EMAIL_MESSAGE, PHONE_MESSAGE, isEmail, isPhone, normalizeEmail, normalizePhone } from '@/lib/contact';
import type { AdminMemberFormProps } from '@/types/pages';
import { useState } from 'react';

const input = 'border-line w-full rounded-md border bg-white px-3 py-2.5 text-base focus:border-brand focus:outline-none';

/** 生徒さんの登録と編集。会員番号は登録のときに自動で振る（変えられない） */
export default function AdminMemberForm({ member, nextMemberNo }: AdminMemberFormProps) {
    const editing = member !== null;
    const [name, setName] = useState(member?.name ?? '');
    const [phone, setPhone] = useState(member?.phone ?? '');
    const [email, setEmail] = useState(member?.email ?? '');
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [busy, setBusy] = useState(false);

    // 入れたものをそろえてから形を確かめる（BE でも同じ決まりで確かめる）
    const phoneValue = normalizePhone(phone);
    const emailValue = normalizeEmail(email);
    const phoneError = phoneValue !== '' && !isPhone(phoneValue) ? PHONE_MESSAGE : null;
    const emailError = emailValue !== '' && !isEmail(emailValue) ? EMAIL_MESSAGE : null;

    let blocker: string | null = null;
    if (!name.trim()) blocker = 'お名前を入力してください';
    else if (!phoneValue) blocker = '電話番号を入力してください';
    else if (phoneError) blocker = '電話番号の形を確かめてください';
    else if (emailError) blocker = 'メールアドレスの形を確かめてください';

    const submit = () => {
        setBusy(true);
        setErrors({});
        const values = { name: name.trim(), phone: phoneValue, email: emailValue };
        const cb = { onError: setErrors, onFinish: () => setBusy(false) };
        if (member) updateMember({ memberId: member.id, ...values }, cb);
        else createMember(values, cb);
    };

    const back = member ? route('admin.members.show', member.id) : route('admin.members');

    return (
        <AdminShell title={editing ? '生徒さんの編集' : '生徒さんの登録'} current="members" back={back}>
            <section className="border-line max-w-md space-y-4 rounded-lg border bg-white p-5">
                <div>
                    <p className="mb-1 text-sm">会員番号</p>
                    <p className="font-bold tabular-nums">{member?.memberNo ?? nextMemberNo}</p>
                    {!editing && <p className="text-ink-soft mt-1 text-xs">登録すると、この番号を振ります（変えられません）。</p>}
                </div>
                <label className="block">
                    <span className="mb-1 block text-sm">お名前</span>
                    <input className={input} value={name} onChange={(e) => setName(e.target.value)} autoComplete="off" maxLength={100} />
                    {errors.name && <span className="text-alert mt-1 block text-xs">{errors.name}</span>}
                </label>
                <label className="block">
                    <span className="mb-1 block text-sm">電話番号</span>
                    <input className={input} value={phone} onChange={(e) => setPhone(e.target.value)} inputMode="tel" autoComplete="off" />
                    {(phoneError ?? errors.phone) && <span className="text-alert mt-1 block text-xs">{phoneError ?? errors.phone}</span>}
                </label>
                <label className="block">
                    <span className="mb-1 block text-sm">
                        メールアドレス<span className="text-ink-soft ml-1 text-xs">（無ければ空のまま）</span>
                    </span>
                    <input className={input} value={email} onChange={(e) => setEmail(e.target.value)} inputMode="email" autoComplete="off" />
                    {(emailError ?? errors.email) && <span className="text-alert mt-1 block text-xs">{emailError ?? errors.email}</span>}
                    <span className="text-ink-soft mt-1 block text-xs leading-relaxed">
                        メールアドレスが無い生徒さんは、マイページにログインできません（ログインのリンクをメールで送るため）。予約はスタッフが入れてください。
                    </span>
                </label>
                <button
                    type="button"
                    onClick={submit}
                    disabled={blocker !== null || busy}
                    className="bg-brand disabled:bg-line disabled:text-ink-soft w-full rounded-lg px-6 py-2.5 font-bold text-white"
                >
                    {editing ? '保存する' : '登録する'}
                </button>
                {blocker && <p className="text-ink-soft text-center text-xs">{blocker}</p>}
            </section>
        </AdminShell>
    );
}
