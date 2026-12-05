import { type SharedData } from '@/types';
import { usePage } from '@inertiajs/react';

/**
 * Cek permission untuk menampilkan/menyembunyikan elemen UI.
 * Hanya untuk tampilan — otorisasi sebenarnya selalu di server.
 */
export function useCan() {
    const { auth } = usePage<SharedData>().props;
    const permissions = auth.permissions ?? [];

    return (permission: string) => permissions.includes('*') || permissions.includes(permission);
}
