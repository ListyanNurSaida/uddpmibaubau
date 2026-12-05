import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

export interface DateRange {
    from?: string;
    to?: string;
}

interface DateRangeFilterProps {
    value: DateRange;
    onChange: (value: DateRange) => void;
    label?: string;
}

/** Filter periode berbasis input tanggal native (format kirim ke server: YYYY-MM-DD). */
export default function DateRangeFilter({ value, onChange, label = 'Periode' }: DateRangeFilterProps) {
    return (
        <fieldset className="grid gap-1.5">
            <legend className="mb-1.5 text-sm font-medium">{label}</legend>
            <div className="flex items-center gap-2">
                <Label htmlFor="date-from" className="sr-only">
                    Dari tanggal
                </Label>
                <Input
                    id="date-from"
                    type="date"
                    value={value.from ?? ''}
                    max={value.to || undefined}
                    onChange={(event) => onChange({ ...value, from: event.target.value || undefined })}
                />
                <span className="text-muted-foreground text-sm">s.d.</span>
                <Label htmlFor="date-to" className="sr-only">
                    Sampai tanggal
                </Label>
                <Input
                    id="date-to"
                    type="date"
                    value={value.to ?? ''}
                    min={value.from || undefined}
                    onChange={(event) => onChange({ ...value, to: event.target.value || undefined })}
                />
            </div>
        </fieldset>
    );
}
