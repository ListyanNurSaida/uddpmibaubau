import InputError from '@/components/input-error';
import DataTable, { type DataTableColumn } from '@/components/shared/data-table';
import NativeSelect from '@/components/shared/native-select';
import PageHeader from '@/components/shared/page-header';
import StatusBadge, { type StatusTone } from '@/components/shared/status-badge';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { formatDateTime, formatNumber } from '@/lib/format';
import { type BreadcrumbItem } from '@/types';
import { type Paginated, type TableQuery } from '@/types/pagination';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { Archive, Database, Download, FlaskConical, HardDriveDownload, LoaderCircle, Lock, ShieldAlert, Trash2 } from 'lucide-react';
import { type FormEventHandler, useState } from 'react';

type BackupRow = {
    id: number;
    filename: string;
    kind: string;
    format: string;
    trigger_type: string;
    retention_tier: string;
    retention_label: string;
    size_bytes: number;
    checksum_sha256: string | null;
    is_encrypted: boolean;
    has_offsite: boolean;
    offsite_path: string | null;
    status: string;
    status_label: string;
    creator: string;
    expires_at: string | null;
    completed_at: string | null;
    created_at: string | null;
};

type RestoreRow = {
    id: number;
    filename: string;
    environment: string;
    target_label: string;
    status: string;
    duration_ms: number;
    checksum_verified: boolean;
    tables_restored: number;
    approval_reference: string | null;
    notes: string | null;
    initiator: string;
    created_at: string | null;
};

interface Props {
    records: Paginated<BackupRow>;
    query: TableQuery;
    filters: { kind: string; search: string };
    restoreLogs: RestoreRow[];
    policy: {
        auto_enabled: boolean;
        schedule_time: string;
        daily_retention_days: number;
        weekly_retention_weeks: number;
        monthly_retention_months: number;
        offsite_enabled: boolean;
        offsite_label: string;
        allow_web_production_restore: boolean;
    };
    can: {
        create: boolean;
        download: boolean;
        restore: boolean;
        settings: boolean;
    };
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Backup & Pemulihan', href: '/backups' }];

const statusTone: Record<string, StatusTone> = {
    running: 'info',
    completed: 'success',
    failed: 'danger',
    pruned: 'neutral',
};

function formatBytes(bytes: number): string {
    if (bytes < 1024) {
        return `${bytes} B`;
    }
    if (bytes < 1024 * 1024) {
        return `${(bytes / 1024).toFixed(1)} KB`;
    }

    return `${(bytes / (1024 * 1024)).toFixed(2)} MB`;
}

export default function BackupsIndex({ records, query, restoreLogs, policy, can }: Props) {
    const [productionTarget, setProductionTarget] = useState<BackupRow | null>(null);
    const [busyAction, setBusyAction] = useState(false);

    const dbForm = useForm<{
        format: string;
        retention_tier: string;
        includes_schema: boolean;
        includes_data: boolean;
        includes_indexes: boolean;
        includes_foreign_keys: boolean;
        includes_triggers: boolean;
        includes_routines: boolean;
        encrypt: boolean;
        notes: string;
        [key: string]: string | boolean;
    }>({
        format: 'sql.gz',
        retention_tier: 'daily',
        includes_schema: true,
        includes_data: true,
        includes_indexes: true,
        includes_foreign_keys: true,
        includes_triggers: true,
        includes_routines: true,
        encrypt: false,
        notes: '',
    });

    const restoreForm = useForm<{
        current_password: string;
        confirmation_phrase: string;
        approval_reference: string;
        acknowledge_downtime: boolean;
        notes: string;
        [key: string]: string | boolean;
    }>({
        current_password: '',
        confirmation_phrase: '',
        approval_reference: '',
        acknowledge_downtime: false,
        notes: '',
    });

    const runDbBackup: FormEventHandler = (event) => {
        event.preventDefault();
        dbForm.post(route('backups.database.store'), { preserveScroll: true });
    };

    const runMediaBackup = () => {
        router.post(
            route('backups.media.store'),
            { retention_tier: dbForm.data.retention_tier, encrypt: dbForm.data.encrypt },
            {
                preserveScroll: true,
                onStart: () => setBusyAction(true),
                onFinish: () => setBusyAction(false),
            },
        );
    };

    const submitProductionRestore: FormEventHandler = (event) => {
        event.preventDefault();
        if (!productionTarget) {
            return;
        }
        restoreForm.post(route('backups.restore-production', productionTarget.id), {
            preserveScroll: true,
            onSuccess: () => {
                setProductionTarget(null);
                restoreForm.reset();
            },
        });
    };

    const columns: DataTableColumn<BackupRow>[] = [
        {
            key: 'filename',
            header: 'Berkas & Checksum',
            sortable: true,
            cell: (row) => (
                <div className="grid gap-0.5">
                    <span className="font-mono text-xs font-medium">{row.filename}</span>
                    {row.checksum_sha256 && (
                        <span className="text-muted-foreground font-mono text-[11px]" title={row.checksum_sha256}>
                            SHA-256: {row.checksum_sha256.slice(0, 16)}…
                        </span>
                    )}
                    <div className="flex flex-wrap gap-1 pt-0.5">
                        <Badge variant="outline">{row.kind === 'database' ? 'Database' : 'Media ZIP'}</Badge>
                        <Badge variant="secondary">{row.retention_label}</Badge>
                        {row.is_encrypted && (
                            <Badge variant="outline">
                                <Lock className="mr-1 size-3" /> Terenkripsi
                            </Badge>
                        )}
                        {row.has_offsite && <Badge variant="outline">Off-Site</Badge>}
                    </div>
                </div>
            ),
        },
        {
            key: 'size_bytes',
            header: 'Ukuran & Waktu',
            sortable: true,
            cell: (row) => (
                <div className="grid gap-0.5 text-xs">
                    <span className="font-medium tabular-nums">{formatBytes(row.size_bytes)}</span>
                    <span className="text-muted-foreground">{formatDateTime(row.created_at)}</span>
                    <span className="text-muted-foreground">Pembuat: {row.creator}</span>
                </div>
            ),
        },
        {
            key: 'status',
            header: 'Status',
            sortable: true,
            cell: (row) => (
                <div className="grid justify-items-start gap-1">
                    <StatusBadge label={row.status_label} tone={statusTone[row.status] ?? 'neutral'} />
                    {row.expires_at && <span className="text-muted-foreground text-[11px]">Retensi s.d. {formatDateTime(row.expires_at)}</span>}
                </div>
            ),
        },
        {
            key: 'actions',
            header: 'Aksi',
            cell: (row) =>
                row.status === 'completed' ? (
                    <div className="flex flex-wrap gap-1.5">
                        {can.download && (
                            <Button variant="outline" size="sm" asChild>
                                <a href={route('backups.download', row.id)}>
                                    <Download /> Unduh
                                </a>
                            </Button>
                        )}
                        {can.restore && (
                            <Button
                                variant="outline"
                                size="sm"
                                onClick={() => router.post(route('backups.restore-test', row.id), {}, { preserveScroll: true })}
                            >
                                <FlaskConical /> Uji Restore
                            </Button>
                        )}
                        {can.restore && row.kind === 'database' && (
                            <Button
                                variant="outline"
                                size="sm"
                                onClick={() => {
                                    setProductionTarget(row);
                                    restoreForm.reset();
                                }}
                            >
                                <ShieldAlert /> Restore Produksi
                            </Button>
                        )}
                    </div>
                ) : null,
        },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Backup &amp; Pemulihan" />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Backup &amp; Pemulihan Database"
                    description="Ekspor dump SQL MySQL terstruktur, arsip media terpisah, replikasi terenkripsi off-site, uji restore terisolasi, dan audit unduhan."
                    actions={
                        <div className="flex flex-wrap gap-2">
                            {can.settings && (
                                <Button variant="outline" asChild>
                                    <Link href={`${route('settings.platform.index')}#backup`}>Kebijakan Retensi</Link>
                                </Button>
                            )}
                            {can.create && (
                                <Button variant="outline" onClick={() => router.post(route('backups.prune'), {}, { preserveScroll: true })}>
                                    <Trash2 /> Jalankan Retensi
                                </Button>
                            )}
                        </div>
                    }
                />

                <Alert variant="destructive">
                    <ShieldAlert className="size-4" />
                    <AlertTitle>Peringatan Keamanan: Dump SQL Mengandung Data Sensitif</AlertTitle>
                    <AlertDescription>
                        Berkas backup memuat data pribadi donor/pegawai, rekam permintaan darah, dan catatan audit. Simpan berkas unduhan secara
                        terenkripsi, batasi akses hanya kepada administrator berwenang, dan jangan pernah melakukan restore produksi tanpa uji restore
                        terisolasi serta konfirmasi berlapis sesuai dokumentasi{' '}
                        <code className="font-mono text-xs">docs/prosedur-backup-dan-restore.md</code>.
                    </AlertDescription>
                </Alert>

                <div className="grid gap-6 lg:grid-cols-3">
                    {can.create && (
                        <form onSubmit={runDbBackup} className="grid content-start gap-4 rounded-xl border p-5 lg:col-span-2">
                            <div className="flex items-center justify-between gap-2">
                                <h2 className="font-semibold">Buat Backup Manual</h2>
                                <Badge variant="outline">
                                    {policy.auto_enabled ? `Otomatis ${policy.schedule_time}` : 'Manual'} · {policy.offsite_label}
                                </Badge>
                            </div>
                            <div className="grid gap-4 md:grid-cols-2">
                                <div className="grid gap-1.5">
                                    <Label htmlFor="bk-fmt">Format Dump Database</Label>
                                    <NativeSelect id="bk-fmt" value={dbForm.data.format} onChange={(e) => dbForm.setData('format', e.target.value)}>
                                        <option value="sql.gz">SQL Terkompresi (.sql.gz)</option>
                                        <option value="sql">SQL Polos (.sql)</option>
                                    </NativeSelect>
                                </div>
                                <div className="grid gap-1.5">
                                    <Label htmlFor="bk-tier">Kelas Retensi</Label>
                                    <NativeSelect
                                        id="bk-tier"
                                        value={dbForm.data.retention_tier}
                                        onChange={(e) => dbForm.setData('retention_tier', e.target.value)}
                                    >
                                        <option value="daily">Harian ({policy.daily_retention_days} hari)</option>
                                        <option value="weekly">Mingguan ({policy.weekly_retention_weeks} minggu)</option>
                                        <option value="monthly">Bulanan ({policy.monthly_retention_months} bulan)</option>
                                        <option value="manual">Manual (tanpa kedaluwarsa)</option>
                                    </NativeSelect>
                                </div>
                            </div>

                            <div className="grid grid-cols-2 gap-2 text-xs md:grid-cols-3">
                                <label className="flex items-center gap-2">
                                    <Checkbox
                                        checked={dbForm.data.includes_schema}
                                        onCheckedChange={(v) => dbForm.setData('includes_schema', Boolean(v))}
                                    />
                                    Schema &amp; DDL
                                </label>
                                <label className="flex items-center gap-2">
                                    <Checkbox
                                        checked={dbForm.data.includes_data}
                                        onCheckedChange={(v) => dbForm.setData('includes_data', Boolean(v))}
                                    />
                                    Data Tabel
                                </label>
                                <label className="flex items-center gap-2">
                                    <Checkbox
                                        checked={dbForm.data.includes_indexes}
                                        onCheckedChange={(v) => dbForm.setData('includes_indexes', Boolean(v))}
                                    />
                                    Indeks
                                </label>
                                <label className="flex items-center gap-2">
                                    <Checkbox
                                        checked={dbForm.data.includes_foreign_keys}
                                        onCheckedChange={(v) => dbForm.setData('includes_foreign_keys', Boolean(v))}
                                    />
                                    Foreign Keys
                                </label>
                                <label className="flex items-center gap-2">
                                    <Checkbox
                                        checked={dbForm.data.includes_triggers}
                                        onCheckedChange={(v) => dbForm.setData('includes_triggers', Boolean(v))}
                                    />
                                    Triggers &amp; Routines
                                </label>
                                <label className="flex items-center gap-2">
                                    <Checkbox checked={dbForm.data.encrypt} onCheckedChange={(v) => dbForm.setData('encrypt', Boolean(v))} />
                                    Enkripsi Berkas Utama
                                </label>
                            </div>

                            <div className="grid gap-1.5">
                                <Label htmlFor="bk-notes">Catatan (opsional)</Label>
                                <Input
                                    id="bk-notes"
                                    value={dbForm.data.notes}
                                    onChange={(e) => dbForm.setData('notes', e.target.value)}
                                    placeholder="Misal: backup sebelum pembaruan sistem"
                                />
                            </div>

                            <div className="flex flex-wrap gap-2">
                                <Button type="submit" disabled={dbForm.processing}>
                                    {dbForm.processing ? <LoaderCircle className="animate-spin" /> : <Database />}
                                    Backup Database SQL
                                </Button>
                                <Button type="button" variant="outline" disabled={busyAction} onClick={runMediaBackup}>
                                    {busyAction ? <LoaderCircle className="animate-spin" /> : <Archive />}
                                    Backup Media &amp; Dokumen (Terpisah)
                                </Button>
                            </div>
                        </form>
                    )}

                    <section className="grid content-start gap-3 rounded-xl border p-5">
                        <h2 className="font-semibold">Prosedur Pemulihan Aman</h2>
                        <ol className="text-muted-foreground grid list-decimal gap-2 pl-4 text-xs leading-relaxed">
                            <li>Unduh atau pilih berkas backup terbaru dan verifikasi kecocokan checksum SHA-256.</li>
                            <li>
                                Jalankan tombol <strong>Uji Restore</strong> untuk memvalidasi dump pada database uji terisolasi sebelum menyentuh
                                produksi.
                            </li>
                            <li>
                                Pemulihan produksi wajib menyertakan surat/persetujuan pimpinan, frase konfirmasi penuh, dan jendela pemeliharaan
                                terencana.
                            </li>
                        </ol>
                        <div className="bg-muted/50 rounded-md p-3 font-mono text-[11px]">
                            <div>php artisan backup:run --tier=daily --media</div>
                            <div className="mt-1">mysql -u root -p udd_baubau &lt; backup.sql</div>
                        </div>
                    </section>
                </div>

                <DataTable
                    columns={columns}
                    data={records}
                    query={query}
                    emptyTitle="Belum ada riwayat backup"
                    emptyDescription="Jalankan backup manual database atau media untuk mulai mencatat arsip serta checksum SHA-256."
                />

                <section className="grid gap-3 rounded-xl border p-5">
                    <div className="flex items-center gap-2">
                        <HardDriveDownload className="text-primary size-4" />
                        <h2 className="font-semibold">Hasil Uji Restore &amp; Riwayat Pemulihan</h2>
                    </div>
                    {restoreLogs.length === 0 ? (
                        <p className="text-muted-foreground text-sm">Belum ada catatan uji restore maupun pemulihan.</p>
                    ) : (
                        <div className="overflow-x-auto">
                            <table className="w-full text-sm">
                                <thead>
                                    <tr className="text-muted-foreground border-b text-left text-xs">
                                        <th className="py-2 pr-4">Berkas Sumber</th>
                                        <th className="px-2 py-2">Lingkungan</th>
                                        <th className="px-2 py-2">Status &amp; Checksum</th>
                                        <th className="px-2 py-2 text-right">Durasi</th>
                                        <th className="py-2 pl-2">Pelaksana &amp; Waktu</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {restoreLogs.map((log) => (
                                        <tr key={log.id} className="border-b last:border-0">
                                            <td className="py-2 pr-4 font-mono text-xs">{log.filename}</td>
                                            <td className="px-2 py-2 text-xs">{log.target_label}</td>
                                            <td className="px-2 py-2 text-xs">
                                                <Badge variant={log.status === 'completed' ? 'default' : 'destructive'}>{log.status}</Badge>{' '}
                                                {log.checksum_verified ? 'SHA-256 OK' : 'Checksum gagal'} · {formatNumber(log.tables_restored)} objek
                                            </td>
                                            <td className="px-2 py-2 text-right text-xs tabular-nums">{formatNumber(log.duration_ms)} ms</td>
                                            <td className="text-muted-foreground py-2 pl-2 text-xs">
                                                {log.initiator} · {formatDateTime(log.created_at)}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </section>
            </div>

            {productionTarget && (
                <Dialog open onOpenChange={(open) => !open && setProductionTarget(null)}>
                    <DialogContent>
                        <form onSubmit={submitProductionRestore} className="grid gap-4">
                            <DialogHeader>
                                <DialogTitle>Konfirmasi Berlapis Restore Produksi</DialogTitle>
                                <DialogDescription>
                                    Operasi ini dilindungi ketat: berkas sumber wajib lulus uji restore terisolasi terlebih dahulu dan
                                    {policy.allow_web_production_restore
                                        ? ' akan dijalankan sesuai persetujuan.'
                                        : ' restore web dinonaktifkan secara default sesuai kebijakan produksi.'}
                                </DialogDescription>
                            </DialogHeader>
                            <div className="grid gap-1.5">
                                <Label htmlFor="rp-phrase">
                                    Ketik persis: <code className="font-mono text-xs">RESTORE PRODUKSI {productionTarget.filename}</code>
                                </Label>
                                <Input
                                    id="rp-phrase"
                                    value={restoreForm.data.confirmation_phrase}
                                    onChange={(e) => restoreForm.setData('confirmation_phrase', e.target.value)}
                                    required
                                />
                                <InputError message={restoreForm.errors.confirmation_phrase} />
                            </div>
                            <div className="grid gap-1.5">
                                <Label htmlFor="rp-ref">Nomor Surat / Persetujuan Pimpinan *</Label>
                                <Input
                                    id="rp-ref"
                                    value={restoreForm.data.approval_reference}
                                    onChange={(e) => restoreForm.setData('approval_reference', e.target.value)}
                                    required
                                />
                                <InputError message={restoreForm.errors.approval_reference} />
                            </div>
                            <div className="grid gap-1.5">
                                <Label htmlFor="rp-pass">Kata Sandi Administrator Saat Ini *</Label>
                                <Input
                                    id="rp-pass"
                                    type="password"
                                    value={restoreForm.data.current_password}
                                    onChange={(e) => restoreForm.setData('current_password', e.target.value)}
                                    required
                                />
                                <InputError message={restoreForm.errors.current_password} />
                            </div>
                            <label className="flex items-start gap-2 text-xs">
                                <Checkbox
                                    checked={restoreForm.data.acknowledge_downtime}
                                    onCheckedChange={(v) => restoreForm.setData('acknowledge_downtime', Boolean(v))}
                                />
                                <span>
                                    Saya memahami prosedur pemulihan penuh serta risiko penghentian layanan sementara selama proses pemulihan.
                                </span>
                            </label>
                            <InputError message={restoreForm.errors.restore || restoreForm.errors.acknowledge_downtime} />
                            <DialogFooter>
                                <Button type="button" variant="outline" onClick={() => setProductionTarget(null)}>
                                    Batal
                                </Button>
                                <Button type="submit" variant="destructive" disabled={restoreForm.processing}>
                                    {restoreForm.processing && <LoaderCircle className="animate-spin" />}
                                    Ajukan Pemulihan Produksi
                                </Button>
                            </DialogFooter>
                        </form>
                    </DialogContent>
                </Dialog>
            )}
        </AppLayout>
    );
}
