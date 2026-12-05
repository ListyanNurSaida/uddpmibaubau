import InputError from '@/components/input-error';
import ConfirmDialog from '@/components/shared/confirm-dialog';
import PageHeader from '@/components/shared/page-header';
import StatusBadge from '@/components/shared/status-badge';
import { LabStatusBadge } from '@/components/stock/stock-badges';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { formatDateTime } from '@/lib/format';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { CheckCircle2, Lock, RotateCcw } from 'lucide-react';
import { useState } from 'react';

interface Detail {
    id: number;
    name: string;
    method: string | null;
    unit: string | null;
    result: string | null;
    result_label: string | null;
    is_pass: boolean | null;
    required: boolean;
    reagent_lot: string | null;
    notes: string | null;
}

interface Props {
    test: {
        id: number;
        blood_group: string;
        status: string;
        outcome: string | null;
        notes: string | null;
        validation_note: string | null;
        tested_at: string;
        validated_at: string | null;
        entered_by: string | null;
        validated_by: string | null;
        details: Detail[];
    };
    unit: { id: number; bag_number: string; lab_status: string; collected_at: string; declared_group: string | null; donor_confirmed: boolean };
    history: Array<{ id: number; status: string; outcome: string | null; tested_at: string; entered_by: string | null; validated_by: string | null }>;
    can: { validate: boolean; selfEntered: boolean; retest: boolean };
}

export default function LabShow({ test, unit, history, can }: Props) {
    const [rejecting, setRejecting] = useState(false);
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Laboratorium', href: '/lab' },
        { title: unit.bag_number, href: `/lab/tests/${test.id}` },
    ];
    const validateForm = useForm({ note: '' });
    const anyFail = test.details.some((detail) => detail.required && detail.is_pass === false);
    const mismatch = unit.declared_group && unit.declared_group !== test.blood_group;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Hasil Lab ${unit.bag_number}`} />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title={`Hasil Laboratorium — ${unit.bag_number}`}
                    description={`Diperiksa ${formatDateTime(test.tested_at)} oleh ${test.entered_by ?? '—'}`}
                    actions={
                        can.retest && (
                            <Button variant="outline" asChild>
                                <Link href={route('lab.tests.create', unit.id)}>
                                    <RotateCcw /> Pemeriksaan ulang
                                </Link>
                            </Button>
                        )
                    }
                />
                <p className="text-muted-foreground flex items-center gap-2 text-xs">
                    <Lock className="size-3.5" /> Data kesehatan pendonor — rahasia.
                </p>

                <div className="grid gap-4 md:grid-cols-3">
                    <div className="grid content-center justify-items-center gap-1 rounded-xl border p-4">
                        <span className="text-primary text-4xl font-bold">{test.blood_group}</span>
                        <span className="text-muted-foreground text-xs">Pengakuan pendonor: {unit.declared_group ?? '—'}</span>
                        {mismatch && <StatusBadge label="Berbeda dari pengakuan" tone="warning" />}
                    </div>
                    <div className="grid content-center gap-2 rounded-xl border p-4">
                        <span className="text-muted-foreground text-xs">Status hasil</span>
                        <LabStatusBadge status={test.status} />
                        {test.outcome && <LabStatusBadge status={test.outcome} />}
                    </div>
                    <div className="grid content-center gap-1 rounded-xl border p-4 text-sm">
                        <span className="text-muted-foreground text-xs">Validasi</span>
                        <span>{test.validated_by ? `${test.validated_by}, ${formatDateTime(test.validated_at)}` : 'Belum divalidasi'}</span>
                        {test.validation_note && <span className="text-muted-foreground">{test.validation_note}</span>}
                    </div>
                </div>

                <div className="overflow-x-auto rounded-xl border">
                    <table className="w-full text-sm">
                        <thead className="bg-muted/50 text-left">
                            <tr>
                                <th className="px-4 py-3 font-medium">Parameter</th>
                                <th className="px-4 py-3 font-medium">Hasil</th>
                                <th className="px-4 py-3 font-medium">Syarat rilis</th>
                                <th className="px-4 py-3 font-medium">Lot reagen</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y">
                            {test.details.map((detail) => (
                                <tr key={detail.id}>
                                    <td className="px-4 py-3">
                                        {detail.name}
                                        {detail.method && <span className="text-muted-foreground block text-xs">{detail.method}</span>}
                                    </td>
                                    <td className="px-4 py-3 font-medium">
                                        {detail.result_label ?? '—'}
                                        {detail.unit && ` ${detail.unit}`}
                                    </td>
                                    <td className="px-4 py-3">
                                        {!detail.required ? (
                                            <span className="text-muted-foreground text-xs">Informasi</span>
                                        ) : detail.is_pass ? (
                                            <StatusBadge label="Memenuhi" tone="success" />
                                        ) : (
                                            <StatusBadge label="Tidak memenuhi" tone="danger" />
                                        )}
                                    </td>
                                    <td className="px-4 py-3 font-mono text-xs">{detail.reagent_lot ?? '—'}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
                {test.notes && <p className="text-sm">Catatan: {test.notes}</p>}

                {test.status === 'submitted' && can.selfEntered && (
                    <p className="text-muted-foreground text-sm">Anda penginput hasil ini; validasi harus dilakukan petugas lain.</p>
                )}

                {can.validate && (
                    <section className="grid gap-3 rounded-xl border p-5">
                        <h2 className="font-semibold">Validasi</h2>
                        {anyFail ? (
                            <p className="text-sm text-red-700 dark:text-red-300">
                                Ada parameter wajib yang tidak memenuhi syarat. Bila divalidasi, semua produk dari kantong ini otomatis dinyatakan
                                tidak layak.
                            </p>
                        ) : (
                            <p className="text-muted-foreground text-sm">
                                Bila divalidasi, golongan darah kantong, produk, dan data pendonor ikut dikonfirmasi.
                            </p>
                        )}
                        <Input
                            value={validateForm.data.note}
                            onChange={(e) => validateForm.setData('note', e.target.value)}
                            placeholder="Catatan validasi (opsional)"
                        />
                        <InputError message={(validateForm.errors as Record<string, string | undefined>).test} />
                        <div className="flex justify-end gap-2">
                            <Button variant="outline" onClick={() => setRejecting(true)}>
                                Kembalikan
                            </Button>
                            <Button
                                onClick={() => validateForm.post(route('lab.tests.validate', test.id), { preserveScroll: true })}
                                disabled={validateForm.processing}
                                variant={anyFail ? 'destructive' : 'default'}
                            >
                                <CheckCircle2 /> Validasi Hasil
                            </Button>
                        </div>
                    </section>
                )}

                {history.length > 1 && (
                    <section className="grid gap-2">
                        <h2 className="text-sm font-semibold">Riwayat pemeriksaan kantong ini</h2>
                        <ul className="divide-y rounded-xl border text-sm">
                            {history.map((item) => (
                                <li key={item.id} className="flex flex-wrap items-center justify-between gap-2 px-4 py-2">
                                    <Link href={route('lab.tests.show', item.id)} className={item.id === test.id ? 'font-semibold' : 'underline'}>
                                        {formatDateTime(item.tested_at)}
                                    </Link>
                                    <span className="flex gap-1">
                                        <LabStatusBadge status={item.status} />
                                        {item.outcome && <LabStatusBadge status={item.outcome} />}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    </section>
                )}
            </div>

            <ConfirmDialog
                open={rejecting}
                onOpenChange={setRejecting}
                title="Kembalikan hasil ini?"
                description="Hasil tidak dipakai dan petugas perlu menginput ulang (mis. sampel bermasalah)."
                confirmLabel="Kembalikan"
                requireReason
                onConfirm={(reason) => router.post(route('lab.tests.reject', test.id), { reason }, { onFinish: () => setRejecting(false) })}
            />
        </AppLayout>
    );
}
