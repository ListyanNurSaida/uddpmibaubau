import { formatNumber } from '@/lib/format';
import { Link } from '@inertiajs/react';
import { ArrowUpRight } from 'lucide-react';

export interface SimplePoint {
    label: string;
    value: number;
}

export interface ComparisonPoint {
    label: string;
    target: number;
    actual: number;
    pct: number;
}

export interface ChartCardData {
    key: string;
    title: string;
    kind: 'bar' | 'horizontal' | 'comparison';
    period_label: string;
    definition: string;
    drilldown: { label: string; href: string } | null;
    points: Array<SimplePoint | ComparisonPoint>;
}

function VerticalBars({ points }: { points: SimplePoint[] }) {
    const max = Math.max(1, ...points.map((p) => p.value));

    return (
        <div className="flex h-40 items-end gap-2 pt-4">
            {points.map((point) => (
                <div key={point.label} className="flex h-full min-w-0 flex-1 flex-col items-center justify-end gap-1">
                    <span className="text-[11px] font-medium tabular-nums">{formatNumber(point.value, point.value % 1 !== 0 ? 1 : 0)}</span>
                    <div
                        className="bg-primary/85 hover:bg-primary w-full max-w-10 rounded-t transition-all"
                        style={{ height: `${Math.max(4, (point.value / max) * 105)}px` }}
                        title={`${point.label}: ${point.value}`}
                    />
                    <span className="text-muted-foreground w-full truncate text-center text-[10px]" title={point.label}>
                        {point.label}
                    </span>
                </div>
            ))}
        </div>
    );
}

function HorizontalBars({ points }: { points: SimplePoint[] }) {
    const max = Math.max(1, ...points.map((p) => p.value));

    return (
        <div className="grid gap-2.5 pt-1">
            {points.map((point) => (
                <div key={point.label} className="grid gap-1">
                    <div className="flex items-center justify-between gap-2 text-xs">
                        <span className="truncate font-medium" title={point.label}>
                            {point.label}
                        </span>
                        <span className="shrink-0 tabular-nums">{formatNumber(point.value, point.value % 1 !== 0 ? 1 : 0)}</span>
                    </div>
                    <div className="bg-muted h-2 overflow-hidden rounded-full">
                        <div className="bg-primary h-full rounded-full" style={{ width: `${Math.min(100, (point.value / max) * 100)}%` }} />
                    </div>
                </div>
            ))}
        </div>
    );
}

function ComparisonBars({ points }: { points: ComparisonPoint[] }) {
    return (
        <div className="grid gap-2.5 pt-1">
            {points.map((point) => (
                <div key={point.label} className="grid gap-1 text-xs">
                    <div className="flex items-center justify-between gap-2">
                        <span className="truncate font-medium" title={point.label}>
                            {point.label}
                        </span>
                        <span className="text-muted-foreground shrink-0 tabular-nums">
                            {formatNumber(point.actual, 1)} / {formatNumber(point.target, 1)} ({formatNumber(point.pct, 1)}%)
                        </span>
                    </div>
                    <div className="bg-muted h-2.5 overflow-hidden rounded-full">
                        <div className="h-full rounded-full bg-emerald-600" style={{ width: `${Math.min(100, point.pct)}%` }} />
                    </div>
                </div>
            ))}
        </div>
    );
}

export default function ChartCard({ chart }: { chart: ChartCardData }) {
    return (
        <section className="flex break-inside-avoid flex-col justify-between gap-3 rounded-xl border p-4">
            <div className="grid gap-1">
                <div className="flex items-start justify-between gap-2">
                    <h3 className="text-sm font-semibold">{chart.title}</h3>
                    <span className="text-muted-foreground shrink-0 text-[11px]">{chart.period_label}</span>
                </div>
                <p className="text-muted-foreground text-xs">{chart.definition}</p>
            </div>

            {chart.points.length === 0 ? (
                <p className="text-muted-foreground py-8 text-center text-xs">Tidak ada data pada periode/filter ini.</p>
            ) : chart.kind === 'comparison' ? (
                <ComparisonBars points={chart.points as ComparisonPoint[]} />
            ) : chart.kind === 'horizontal' ? (
                <HorizontalBars points={chart.points as SimplePoint[]} />
            ) : (
                <VerticalBars points={chart.points as SimplePoint[]} />
            )}

            {chart.drilldown && (
                <div className="border-t pt-2 print:hidden">
                    <Link href={chart.drilldown.href} className="text-primary inline-flex items-center gap-1 text-xs font-medium hover:underline">
                        {chart.drilldown.label} <ArrowUpRight className="size-3.5" />
                    </Link>
                </div>
            )}
        </section>
    );
}
