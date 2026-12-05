import InputError from '@/components/input-error';
import ConfirmDialog from '@/components/shared/confirm-dialog';
import PageHeader from '@/components/shared/page-header';
import StatusBadge from '@/components/shared/status-badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { formatDateTime } from '@/lib/format';
import { type BreadcrumbItem } from '@/types';
import { Head, router, useForm } from '@inertiajs/react';
import { Copy, KeyRound, LoaderCircle, Power, UserPlus } from 'lucide-react';
import { type FormEventHandler, useState } from 'react';

type Account = { id: number; name: string; email: string; is_active: boolean; last_login_at: string | null };

interface Props {
    hospital: { id: number; code: string; name: string; is_active: boolean };
    accounts: Account[];
    newPassword: { email: string; password: string } | null;
}

export default function HospitalAccounts({ hospital, accounts, newPassword }: Props) {
    const [pending, setPending] = useState<{ type: 'reset' | 'toggle'; account: Account } | null>(null);
    const [processing, setProcessing] = useState(false);
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Rumah Sakit & Faskes', href: '/settings/hospitals' },
        { title: `Akun portal ${hospital.code}`, href: `/settings/hospitals/${hospital.id}/accounts` },
    ];
    const { data, setData, post, processing: creating, errors, reset } = useForm({ name: '', email: '' });

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        post(route('settings.hospitals.accounts.store', hospital.id), { preserveScroll: true, onSuccess: () => reset() });
    };

    const runPending = () => {
        if (!pending) {
            return;
        }

        const name = pending.type === 'reset' ? 'settings.hospitals.accounts.reset' : 'settings.hospitals.accounts.toggle';
        router.post(
            route(name, [hospital.id, pending.account.id]),
            {},
            { preserveScroll: true, onStart: () => setProcessing(true), onFinish: () => setProcessing(false), onSuccess: () => setPending(null) },
        );
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Akun Portal — ${hospital.name}`} />
            <div className="flex max-w-4xl flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title={`Akun Portal — ${hospital.name}`}
                    description="Akun portal hanya dapat melihat dan mengajukan permintaan untuk rumah sakit ini, serta mengonfirmasi penerimaan/penggunaan kantong. Tidak ada akses ke data internal UDD."
                />
                {!hospital.is_active && (
                    <p className="rounded-lg border border-amber-300 bg-amber-50 px-4 py-2 text-sm text-amber-900 dark:bg-amber-950 dark:text-amber-200">
                        Rumah sakit nonaktif: akun portal tidak dapat masuk ke portal.
                    </p>
                )}

                {newPassword && (
                    <div className="grid gap-2 rounded-xl border border-emerald-300 bg-emerald-50 p-4 text-sm dark:bg-emerald-950/40">
                        <p className="font-semibold">Kata sandi sementara untuk {newPassword.email}</p>
                        <div className="flex flex-wrap items-center gap-2">
                            <code className="rounded bg-white px-2 py-1 font-mono text-base dark:bg-neutral-900">{newPassword.password}</code>
                            <Button size="sm" variant="outline" onClick={() => navigator.clipboard?.writeText(newPassword.password)}>
                                <Copy /> Salin
                            </Button>
                        </div>
                        <p className="text-muted-foreground text-xs">
                            Hanya tampil sekali. Sampaikan melalui saluran resmi dan minta pengguna menggantinya setelah masuk.
                        </p>
                    </div>
                )}

                <form onSubmit={submit} className="grid gap-3 rounded-xl border p-5 md:grid-cols-[1fr_1fr_auto] md:items-end">
                    <div className="grid gap-1.5">
                        <Label htmlFor="acc-name">Nama petugas RS</Label>
                        <Input id="acc-name" value={data.name} onChange={(e) => setData('name', e.target.value)} />
                        <InputError message={errors.name} />
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="acc-email">Email</Label>
                        <Input id="acc-email" type="email" value={data.email} onChange={(e) => setData('email', e.target.value)} />
                        <InputError message={errors.email} />
                    </div>
                    <Button type="submit" disabled={creating}>
                        {creating ? <LoaderCircle className="animate-spin" /> : <UserPlus />} Buat akun
                    </Button>
                </form>

                <section className="grid gap-2">
                    <h2 className="font-semibold">Akun terdaftar</h2>
                    {accounts.length === 0 ? (
                        <p className="text-muted-foreground text-sm">Belum ada akun portal untuk rumah sakit ini.</p>
                    ) : (
                        <ul className="divide-y rounded-xl border text-sm">
                            {accounts.map((account) => (
                                <li key={account.id} className="flex flex-wrap items-center gap-3 px-4 py-3">
                                    <div className="grid flex-1 gap-0.5">
                                        <span className="font-medium">{account.name}</span>
                                        <span className="text-muted-foreground text-xs">
                                            {account.email} · login terakhir{' '}
                                            {account.last_login_at ? formatDateTime(account.last_login_at) : 'belum pernah'}
                                        </span>
                                    </div>
                                    <StatusBadge label={account.is_active ? 'Aktif' : 'Nonaktif'} tone={account.is_active ? 'success' : 'neutral'} />
                                    <Button size="sm" variant="ghost" onClick={() => setPending({ type: 'reset', account })}>
                                        <KeyRound /> Reset sandi
                                    </Button>
                                    <Button size="sm" variant="ghost" onClick={() => setPending({ type: 'toggle', account })}>
                                        <Power /> {account.is_active ? 'Nonaktifkan' : 'Aktifkan'}
                                    </Button>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>
            </div>
            <ConfirmDialog
                open={pending !== null}
                onOpenChange={(open) => !open && setPending(null)}
                title={
                    pending?.type === 'reset'
                        ? `Reset kata sandi ${pending.account.name}?`
                        : `${pending?.account.is_active ? 'Nonaktifkan' : 'Aktifkan'} akun ${pending?.account.name ?? ''}?`
                }
                description={
                    pending?.type === 'reset'
                        ? 'Kata sandi sementara baru dibuat dan semua sesi aktif akun ini diakhiri.'
                        : pending?.account.is_active
                          ? 'Akun tidak dapat masuk dan sesi aktif diakhiri.'
                          : 'Akun dapat masuk kembali ke portal.'
                }
                destructive={pending?.type === 'toggle' && pending.account.is_active}
                processing={processing}
                onConfirm={runPending}
            />
        </AppLayout>
    );
}
