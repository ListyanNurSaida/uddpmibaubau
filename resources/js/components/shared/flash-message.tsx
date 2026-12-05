import { type SharedData } from '@/types';
import { usePage } from '@inertiajs/react';
import { CircleAlert, CircleCheck, X } from 'lucide-react';
import { useEffect, useState } from 'react';

/** Menampilkan pesan sukses/gagal dari session flash server. */
export default function FlashMessage() {
    const { flash } = usePage<SharedData>().props;
    const [visible, setVisible] = useState(true);

    useEffect(() => {
        setVisible(true);

        if (flash?.success) {
            const timer = window.setTimeout(() => setVisible(false), 5000);

            return () => window.clearTimeout(timer);
        }
    }, [flash]);

    const message = flash?.error ?? flash?.success;

    if (!message || !visible) {
        return null;
    }

    const isError = Boolean(flash?.error);

    return (
        <div
            role={isError ? 'alert' : 'status'}
            className={`fixed right-4 bottom-4 z-50 flex max-w-sm items-start gap-3 rounded-xl border p-4 text-sm shadow-lg ${
                isError
                    ? 'border-red-200 bg-red-50 text-red-800 dark:border-red-900 dark:bg-red-950 dark:text-red-200'
                    : 'border-green-200 bg-green-50 text-green-800 dark:border-green-900 dark:bg-green-950 dark:text-green-200'
            }`}
        >
            {isError ? <CircleAlert className="mt-0.5 size-4 shrink-0" /> : <CircleCheck className="mt-0.5 size-4 shrink-0" />}
            <p className="flex-1">{message}</p>
            <button type="button" onClick={() => setVisible(false)} aria-label="Tutup pesan" className="opacity-70 hover:opacity-100">
                <X className="size-4" />
            </button>
        </div>
    );
}
