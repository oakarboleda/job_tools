type Props = {
    score: number;
    max: number;
};

export default function BulletScore({ score, max }: Props) {
    const position = max > 0 ? Math.max(0, Math.min(100, (score / max) * 100)) : 0;

    return (
        <span className="inline-flex shrink-0 items-center gap-2 whitespace-nowrap align-middle"
            title="The gradient shows the score relative to the highest bullet score in this list.">
            <span className="text-xs tabular-nums text-slate-600">
                {score.toFixed(2)}<span className="sr-only"> points</span>
            </span>
            <span aria-hidden="true" className="relative h-2 w-14 shrink-0 rounded-full [background:linear-gradient(90deg,#e8877a_0%,#f0b07a_34%,#efe08a_62%,#9ed9b0_100%)]">
                <span className="absolute top-1/2 h-3.5 w-[7px] -translate-x-1/2 -translate-y-1/2 rounded-sm border-2 border-white bg-slate-700 shadow-sm"
                    style={{ left: `${position}%` }} />
            </span>
        </span>
    );
}
