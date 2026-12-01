/** お店のロゴ：名前のひらがなだけ（明朝）。ログインの画面で使う */
export default function ShopLogo({ className = '' }: { className?: string }) {
    return <span className={'font-mincho block text-center text-3xl font-bold tracking-[0.2em] ' + className}>つちのね</span>;
}
