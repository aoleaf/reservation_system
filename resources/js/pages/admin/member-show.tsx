import AdminShell from '@/components/admin-shell';
import NotFound from '@/components/not-found';
import StatusBadge from '@/components/status-badge';
import type { AdminMemberShowProps } from '@/types/pages';
import { Link } from '@inertiajs/react';

/** 生徒の詳細。日程を移すときは、予約一覧でキャンセルしてからここで入れ直す（管理画面からの変更は回数に数えない） */
export default function AdminMemberShow({ member, months, notice }: AdminMemberShowProps) {
    return (
        <AdminShell title="生徒の詳細" current="members" back={route('admin.members')}>
            {!member ? (
                <NotFound message="生徒さんが見つかりません" backHref={route('admin.members')} backLabel="生徒一覧へ戻る" />
            ) : (
                <>
                    {notice && (
                        <p role="status" className="text-paid mb-3 text-sm font-bold">
                            {notice}
                        </p>
                    )}
                    <section className="border-line mb-4 rounded-lg border bg-white p-3 text-sm">
                        <div className="flex items-start gap-2">
                            <p className="flex-1 text-lg font-bold">{member.name}</p>
                            <Link href={route('admin.members.edit', member.id)} className="border-line shrink-0 rounded-md border px-3 py-1 text-xs">
                                編集する
                            </Link>
                        </div>
                        <p className="text-ink-soft mt-1">
                            {member.memberNo}・{member.phone}
                            {member.email && `・${member.email}`}
                        </p>
                        {!member.email && (
                            <p className="text-ink-soft mt-1 text-xs">
                                メールアドレスが無いので、ログインのメールは届きません。予約はここから入れてください。
                            </p>
                        )}
                    </section>
                    <div className="md:grid md:grid-cols-2 md:gap-4">
                        {months.map((m) => (
                            <section key={m.month} className="border-line mb-3 rounded-lg border bg-white p-3 text-sm">
                                <div className="mb-2 flex items-center gap-2">
                                    <h2 className="font-bold">{m.label}</h2>
                                    <StatusBadge kind={m.submitted ? 'submitted' : 'unsubmitted'} />
                                    {m.submitted && <span className="text-ink-soft ml-auto text-xs">日程変更 残り{m.changeRemaining}回</span>}
                                </div>
                                {m.sessions.length === 0 ? (
                                    <p className="text-ink-soft">日程はまだありません</p>
                                ) : (
                                    <ol className="list-decimal space-y-0.5 pl-5">
                                        {m.sessions.map((x) => (
                                            <li key={x}>{x}</li>
                                        ))}
                                    </ol>
                                )}
                            </section>
                        ))}
                    </div>
                    <Link
                        href={route('admin.reservations.new', { kind: 'monthly', member: member.id })}
                        className="bg-brand mb-3 block rounded-lg px-6 py-2.5 text-center text-sm font-bold text-white md:inline-block"
                    >
                        この生徒さんの予約を入れる
                    </Link>
                    <p className="text-ink-soft text-xs">
                        日程を移すときは、予約一覧でもとの予約をキャンセルしてから、ここで入れ直してください（管理画面からの変更は、生徒さんの変更の回数に数えません）。
                    </p>
                </>
            )}
        </AdminShell>
    );
}
