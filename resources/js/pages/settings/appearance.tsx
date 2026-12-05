import { Head, useForm, usePage } from '@inertiajs/react';
import { type FormEventHandler } from 'react';

import AppearanceTabs from '@/components/appearance-tabs';
import HeadingSmall from '@/components/heading-small';
import InputError from '@/components/input-error';
import NativeSelect from '@/components/shared/native-select';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { type BreadcrumbItem, type SharedData } from '@/types';

import AppLayout from '@/layouts/app-layout';
import SettingsLayout from '@/layouts/settings/layout';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Tampilan', href: '/settings/appearance' }];

export default function Appearance() {
    const { table, auth } = usePage<SharedData>().props;
    const preferred = (auth.user.preferences as { table_per_page?: number | null } | null)?.table_per_page ?? null;

    const { data, setData, put, processing, errors, recentlySuccessful } = useForm<{ table_per_page: string }>({
        table_per_page: preferred ? String(preferred) : '',
    });

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        put(route('preferences.table'), { preserveScroll: true });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Tampilan" />

            <SettingsLayout>
                <div className="space-y-6">
                    <HeadingSmall title="Tema" description="Pilih tampilan terang, gelap, atau mengikuti sistem perangkat." />
                    <AppearanceTabs />
                </div>

                <form onSubmit={submit} className="space-y-4">
                    <HeadingSmall title="Tabel" description="Jumlah baris yang ditampilkan pertama kali pada setiap tabel." />
                    <div className="grid max-w-xs gap-2">
                        <Label htmlFor="table_per_page">Jumlah baris bawaan</Label>
                        <NativeSelect
                            id="table_per_page"
                            value={data.table_per_page}
                            onChange={(event) => setData('table_per_page', event.target.value)}
                        >
                            <option value="">Ikuti pengaturan sistem ({table.global_default})</option>
                            {table.options.map((option) => (
                                <option key={option} value={option}>
                                    {option} baris
                                </option>
                            ))}
                        </NativeSelect>
                        <InputError message={errors.table_per_page} />
                    </div>
                    <div className="flex items-center gap-3">
                        <Button disabled={processing}>Simpan</Button>
                        {recentlySuccessful && <p className="text-muted-foreground text-sm">Tersimpan.</p>}
                    </div>
                </form>
            </SettingsLayout>
        </AppLayout>
    );
}
