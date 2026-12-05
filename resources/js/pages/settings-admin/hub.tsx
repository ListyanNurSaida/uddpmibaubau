import PageHeader from '@/components/shared/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { formatDateTime } from '@/lib/format';
import { type BreadcrumbItem } from '@/types';
import { Head, Link } from '@inertiajs/react';
import { ArrowRight, History, Settings2 } from 'lucide-react';

type SectionCard = {
    key: string;
    category: string;
    title: string;
    description: string;
    summary: string;
    href: string;
};

type AuditRow = {
    id: number;
    event: string;
    user: string;
    created_at: string | null;
    keys: string[];
};

interface Props {
    sections: SectionCard[];
    recentChanges: AuditRow[];
    quickLinks: {
        logistics: string | null;
        notifications: string | null;
        auditIndex: string | null;
        auditExport: string | null;
        profile: string;
    };
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Pusat Pengaturan', href: '/settings/hub' }];

export default function SettingsHub({ sections, recentChanges, quickLinks }: Props) {
    const grouped = sections.reduce<Record<string, SectionCard[]>>((acc, item) => {
        (acc[item.category] ??= []).push(item);

        return acc;
    }, {});

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Pusat Pengaturan Terpusat" />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Pusat Pengaturan Terpusat"
                    description="Akses terpusat seluruh konfigurasi sistem, identitas UDD, master data, kebijakan operasional, SEO website, ekspor, backup, API terenkripsi, dan retensi audit."
                    actions={
                        <div className="flex flex-wrap gap-2">
                            <Button variant="outline" asChild>
                                <Link href={quickLinks.profile}>Preferensi Akun Saya</Link>
                            </Button>
                            {quickLinks.auditIndex && (
                                <Button variant="outline" asChild>
                                    <Link href={quickLinks.auditIndex}>
                                        <History /> Log Audit Lengkap
                                    </Link>
                                </Button>
                            )}
                            {quickLinks.auditExport && (
                                <Button variant="outline" asChild>
                                    <a href={quickLinks.auditExport}>
                                        <History /> Ekspor Log Audit
                                    </a>
                                </Button>
                            )}
                        </div>
                    }
                />

                {Object.entries(grouped).map(([category, items]) => (
                    <section key={category} className="grid gap-3">
                        <h2 className="text-muted-foreground text-xs font-semibold tracking-wider uppercase">{category}</h2>
                        <div className="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
                            {items.map((item) => (
                                <Link
                                    key={item.key}
                                    href={item.href}
                                    className="hover:border-primary/40 flex flex-col justify-between gap-3 rounded-xl border p-4 transition-colors"
                                >
                                    <div className="grid gap-1.5">
                                        <div className="flex items-start justify-between gap-2">
                                            <span className="font-semibold">{item.title}</span>
                                            <Settings2 className="text-muted-foreground size-4 shrink-0" />
                                        </div>
                                        <p className="text-muted-foreground text-xs leading-relaxed">{item.description}</p>
                                    </div>
                                    <div className="flex items-center justify-between gap-2 border-t pt-2.5 text-xs">
                                        <span className="text-muted-foreground truncate">{item.summary}</span>
                                        <span className="text-primary inline-flex shrink-0 items-center gap-1 font-medium">
                                            Buka <ArrowRight className="size-3.5" />
                                        </span>
                                    </div>
                                </Link>
                            ))}
                        </div>
                    </section>
                ))}

                {recentChanges.length > 0 && (
                    <section className="grid gap-3 rounded-xl border p-5">
                        <div className="flex items-center justify-between gap-2">
                            <h2 className="font-semibold">Riwayat Perubahan Pengaturan Terbaru</h2>
                            <Badge variant="outline">Teraudit otomatis</Badge>
                        </div>
                        <ul className="grid gap-2 text-sm">
                            {recentChanges.map((row) => (
                                <li key={row.id} className="flex flex-wrap items-center justify-between gap-2 border-b pb-2 last:border-0">
                                    <div className="grid gap-0.5">
                                        <span className="font-mono text-xs font-medium">{row.event}</span>
                                        {row.keys.length > 0 && (
                                            <span className="text-muted-foreground text-xs">Parameter: {row.keys.join(', ')}</span>
                                        )}
                                    </div>
                                    <span className="text-muted-foreground text-xs">
                                        {row.user} · {formatDateTime(row.created_at)}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    </section>
                )}
            </div>
        </AppLayout>
    );
}
