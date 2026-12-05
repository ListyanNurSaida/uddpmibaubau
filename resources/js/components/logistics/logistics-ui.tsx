import StatusBadge, { type StatusTone } from '@/components/shared/status-badge';
import { formatDateTime, formatNumber } from '@/lib/format';
import { FileText } from 'lucide-react';

export type Option = { id: number; name: string; code?: string };

export type ItemOption = {
    id: number;
    code: string;
    name: string;
    unit: string | null;
    track_batch: boolean;
    track_expiry: boolean;
    track_serial: boolean;
    default_warehouse_id: number | null;
};

export type LotOption = { id: number; item_id: number; label: string; quantity: number; expiry_date: string | null; expired: boolean };

export type DocumentOptions = {
    items: ItemOption[];
    warehouses: Option[];
    vendors: Option[];
    work_units: Option[];
    categories: Option[];
    types: Array<{ key: string; label: string; short: string }>;
    statuses: Record<string, string>;
    writeoff_reasons: Record<string, string>;
    conditions: Record<string, string>;
    file_kinds: Record<string, string>;
    default_work_unit_id: number | null;
};

export type DocumentRow = {
    id: number;
    type: string;
    type_label: string;
    number: string;
    document_date: string;
    status: string;
    status_label: string;
    status_tone: StatusTone;
    emergency: boolean;
    emergency_pending: boolean;
    warehouse: string | null;
    target_warehouse: string | null;
    vendor: string | null;
    work_unit: string | null;
    requester: string | null;
    creator: string | null;
    purpose: string | null;
    total_amount: string | null;
    lines_count: number | null;
    receipt_result: string | null;
    receipt_result_label: string | null;
} & Record<string, unknown>;

export type DocumentLine = {
    id: number;
    item_id: number;
    item_code: string;
    item_name: string;
    unit: string | null;
    track_batch: boolean;
    track_expiry: boolean;
    track_serial: boolean;
    source_line_id: number | null;
    quantity: number;
    approved_quantity: number | null;
    accepted_quantity: number | null;
    rejected_quantity: number | null;
    system_quantity: number | null;
    reject_reason: string | null;
    unit_price: number | null;
    tax_percent: number | null;
    line_total: number | null;
    batch_no: string;
    expiry_date: string | null;
    serial_no: string;
    condition: string | null;
    condition_label: string | null;
    note: string | null;
    remaining: number | null;
    difference?: number | null;
};

export type Movement = {
    id: number;
    type: string;
    type_label: string;
    item_name: string;
    item_code: string;
    unit: string | null;
    warehouse: string;
    lot: string;
    batch_no: string;
    expiry_date: string | null;
    serial_no: string;
    quantity: number;
    unit_cost: number | null;
    is_reversal: boolean;
    note: string | null;
    user: string | null;
    occurred_at: string;
};

export type DocEvent = { id: number; event: string; label: string; note: string | null; user: string | null; created_at: string | null };
export type DocFile = {
    id: number;
    kind: string;
    kind_label: string;
    name: string;
    size: number;
    user: string | null;
    created_at: string | null;
    url: string;
};

export function DocumentStatusBadge({ label, tone, emergencyPending }: { label: string; tone: StatusTone; emergencyPending?: boolean }) {
    return (
        <span className="inline-flex flex-wrap items-center gap-1">
            <StatusBadge label={label} tone={tone} />
            {emergencyPending && <StatusBadge label="Darurat · belum disahkan" tone="danger" />}
        </span>
    );
}

export function qty(value: number | null | undefined): string {
    return value === null || value === undefined ? '—' : formatNumber(value, 3);
}

export function lotLabel(line: { batch_no: string; expiry_date: string | null; serial_no: string }): string {
    const parts = [
        line.batch_no ? `Batch ${line.batch_no}` : null,
        line.expiry_date ? `ED ${new Date(line.expiry_date).toLocaleDateString('id-ID')}` : null,
        line.serial_no ? `SN ${line.serial_no}` : null,
    ].filter(Boolean);

    return parts.length ? parts.join(' · ') : '';
}

export function DocumentTimeline({ events }: { events: DocEvent[] }) {
    if (events.length === 0) {
        return <p className="text-muted-foreground text-sm">Belum ada riwayat.</p>;
    }

    return (
        <ol className="relative grid gap-3 border-l pl-5">
            {events.map((event) => (
                <li key={event.id} className="relative grid gap-0.5 text-sm">
                    <span
                        className="bg-primary absolute top-1.5 -left-[25px] size-2.5 rounded-full ring-4 ring-white dark:ring-neutral-950"
                        aria-hidden="true"
                    />
                    <span className="font-medium">{event.label}</span>
                    <span className="text-muted-foreground text-xs">
                        {formatDateTime(event.created_at)}
                        {event.user && ` · ${event.user}`}
                    </span>
                    {event.note && <span className="text-muted-foreground whitespace-pre-line">{event.note}</span>}
                </li>
            ))}
        </ol>
    );
}

export function DocumentFiles({ files }: { files: DocFile[] }) {
    if (files.length === 0) {
        return <p className="text-muted-foreground text-sm">Belum ada bukti.</p>;
    }

    return (
        <ul className="grid gap-2">
            {files.map((file) => (
                <li key={file.id} className="flex items-start gap-2 text-sm">
                    <FileText className="text-muted-foreground mt-0.5 size-4 shrink-0" />
                    <div className="grid">
                        <a href={file.url} className="text-primary font-medium hover:underline">
                            {file.name}
                        </a>
                        <span className="text-muted-foreground text-xs">
                            {file.kind_label} · {formatNumber(file.size / 1024, 0)} KB · {file.user} · {formatDateTime(file.created_at)}
                        </span>
                    </div>
                </li>
            ))}
        </ul>
    );
}

/** Pemilih barang berbasis &lt;select&gt; native (aksesibel, ringan untuk ratusan barang). */
export function ItemSelect({
    id,
    items,
    value,
    onChange,
    disabled,
}: {
    id?: string;
    items: ItemOption[];
    value: number | '';
    onChange: (value: number | '') => void;
    disabled?: boolean;
}) {
    return (
        <select
            id={id}
            value={value}
            disabled={disabled}
            onChange={(event) => onChange(event.target.value === '' ? '' : Number(event.target.value))}
            className="border-input bg-background focus-visible:ring-ring h-9 w-full min-w-0 rounded-md border px-2 text-sm shadow-xs focus-visible:ring-2 focus-visible:outline-none disabled:opacity-60"
            aria-label="Barang"
        >
            <option value="">Pilih barang…</option>
            {items.map((item) => (
                <option key={item.id} value={item.id}>
                    {item.code} — {item.name}
                    {item.unit ? ` (${item.unit})` : ''}
                </option>
            ))}
        </select>
    );
}

export function LotSelect({
    lots,
    itemId,
    value,
    onChange,
}: {
    lots: LotOption[];
    itemId: number | '';
    value: number | '';
    onChange: (value: number | '') => void;
}) {
    const options = lots.filter((lot) => lot.item_id === itemId);
    const total = options.filter((lot) => !lot.expired).reduce((sum, lot) => sum + lot.quantity, 0);

    return (
        <select
            value={value}
            onChange={(event) => onChange(event.target.value === '' ? '' : Number(event.target.value))}
            className="border-input bg-background h-9 w-full min-w-0 rounded-md border px-2 text-sm shadow-xs"
            aria-label="Batch"
        >
            <option value="">Otomatis FEFO (tersedia {qty(total)})</option>
            {options.map((lot) => (
                <option key={lot.id} value={lot.id}>
                    {lot.label} — {qty(lot.quantity)}
                    {lot.expired ? ' (KEDALUWARSA)' : ''}
                </option>
            ))}
        </select>
    );
}
