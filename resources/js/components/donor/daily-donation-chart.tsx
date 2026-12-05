import { formatDate, formatNumber } from '@/lib/format';
import { cn } from '@/lib/utils';
import { useState } from 'react';

export interface DailyPoint {
    date: string;
    voluntary: number;
    replacement: number;
    total: number;
}

/** Warna kategorikal tervalidasi (slot 1 & 2, mode terang/gelap; lihat ADR-0005). */
const series = [
    { key: 'voluntary', className: 'bg-[#257de0] dark:bg-[#338ced]' },
    { key: 'replacement', className: 'bg-[#f47230] dark:bg-[#e76624]' },
] as const;

/**
 * Batang bertumpuk per hari: donor sukarela (bawah) dan pengganti (atas).
 * Identitas seri tidak hanya warna: legenda selalu tampil dan tooltip menyebut nama seri;
 * tabel harian tersedia di halaman laporan.
 */
export default function DailyDonationChart({ data, labels }: { data: DailyPoint[]; labels: Record<string, string> }) {
    const [active, setActive] = useState<number | null>(null);
    const max = Math.max(1, ...data.map((point) => point.total));
    const ticks = [max, Math.round(max / 2), 0].filter((value, index, list) => list.indexOf(value) === index);
    const point = active !== null ? data[active] : null;
    const labelEvery = Math.ceil(data.length / 8);

    return (
        <figure className="grid gap-3">
            <div className="flex flex-wrap items-center gap-4 text-xs">
                {series.map((item) => (
                    <span key={item.key} className="text-muted-foreground flex items-center gap-1.5">
                        <span className={cn('size-2.5 rounded-sm', item.className)} />
                        {labels[item.key]}
                    </span>
                ))}
            </div>
            <div className="relative grid grid-cols-[auto_1fr] gap-2">
                <div className="text-muted-foreground flex h-48 flex-col justify-between text-right text-[11px] tabular-nums">
                    {ticks.map((tick) => (
                        <span key={tick}>{formatNumber(tick)}</span>
                    ))}
                </div>
                <div className="relative h-48 border-b" onMouseLeave={() => setActive(null)}>
                    {ticks.slice(0, -1).map((tick) => (
                        <div
                            key={tick}
                            className="border-border/60 absolute inset-x-0 border-t border-dashed"
                            style={{ bottom: `${(tick / max) * 100}%` }}
                        />
                    ))}
                    <div className="absolute inset-0 flex items-end gap-px">
                        {data.map((day, index) => (
                            <button
                                key={day.date}
                                type="button"
                                className="group flex h-full min-w-0 flex-1 flex-col justify-end focus:outline-none"
                                onMouseEnter={() => setActive(index)}
                                onFocus={() => setActive(index)}
                                aria-label={`${formatDate(day.date)}: ${labels.voluntary} ${day.voluntary}, ${labels.replacement} ${day.replacement}`}
                            >
                                <span
                                    className={cn('mx-auto flex w-full max-w-6 flex-col-reverse gap-[2px] px-px', active === index && 'opacity-80')}
                                >
                                    {series.map((item, seriesIndex) => {
                                        const value = day[item.key];

                                        if (value === 0) {
                                            return null;
                                        }

                                        const isTop = seriesIndex === series.length - 1 || day.replacement === 0;

                                        return (
                                            <span
                                                key={item.key}
                                                className={cn(item.className, isTop && 'rounded-t-[4px]')}
                                                style={{ height: `${(value / max) * 176}px` }}
                                            />
                                        );
                                    })}
                                </span>
                            </button>
                        ))}
                    </div>
                    {point && (
                        <div
                            className="bg-popover text-popover-foreground pointer-events-none absolute top-0 z-10 grid gap-1 rounded-md border px-3 py-2 text-xs shadow-md"
                            style={{
                                left: `${((active! + 0.5) / data.length) * 100}%`,
                                transform: `translateX(${active! > data.length / 2 ? '-105%' : '5%'})`,
                            }}
                        >
                            <span className="font-medium">{formatDate(point.date)}</span>
                            {series.map((item) => (
                                <span key={item.key} className="flex items-center gap-1.5">
                                    <span className={cn('size-2 rounded-sm', item.className)} />
                                    {labels[item.key]}: <strong className="tabular-nums">{point[item.key]}</strong>
                                </span>
                            ))}
                            <span className="text-muted-foreground">Total {point.total}</span>
                        </div>
                    )}
                </div>
                <div />
                <div className="text-muted-foreground flex text-[11px]">
                    {data.map((day, index) => (
                        <span key={day.date} className="min-w-0 flex-1 text-center whitespace-nowrap">
                            {index % labelEvery === 0 ? formatDate(day.date).replace(/\s\d{4}$/, '') : ''}
                        </span>
                    ))}
                </div>
            </div>
        </figure>
    );
}
