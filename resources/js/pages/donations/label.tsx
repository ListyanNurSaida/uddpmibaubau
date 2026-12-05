import { Button } from '@/components/ui/button';
import { formatDateTime } from '@/lib/format';
import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, Printer } from 'lucide-react';
import { useEffect } from 'react';

interface Props {
    label: {
        bag_number: string;
        donation_number: string;
        collected_at: string;
        bag_type: string | null;
        bag_barcode: string;
        donation_barcode: string;
        udd: string;
    };
    donationId: number;
    copies: number;
}

/**
 * Label identifikasi kantong & tabung sampel (Code 128). Ukuran sekitar 70×35 mm;
 * sesuaikan dengan printer label. Golongan darah sengaja tidak dicetak sebelum
 * dikonfirmasi laboratorium; label produk resmi mengikuti SOP pelabelan.
 */
export default function DonationLabel({ label, donationId, copies }: Props) {
    useEffect(() => {
        const timer = window.setTimeout(() => window.print(), 400);

        return () => window.clearTimeout(timer);
    }, []);

    return (
        <>
            <Head title={`Label ${label.bag_number}`} />
            <style>{`@page { size: 70mm 35mm; margin: 0; } @media print { body { background: #fff; } }`}</style>
            <div className="flex items-center gap-2 p-4 print:hidden">
                <Button variant="outline" asChild>
                    <Link href={route('donations.show', donationId)}>
                        <ArrowLeft /> Kembali
                    </Link>
                </Button>
                <Button onClick={() => window.print()}>
                    <Printer /> Cetak {copies} label
                </Button>
                <p className="text-muted-foreground text-sm">Atur ukuran kertas printer label ke 70 × 35 mm.</p>
            </div>
            <div className="flex flex-wrap gap-4 p-4 print:block print:gap-0 print:p-0">
                {Array.from({ length: copies }).map((_, index) => (
                    <div
                        key={index}
                        className="flex h-[35mm] w-[70mm] flex-col justify-between overflow-hidden border border-dashed bg-white p-[2mm] text-black print:break-after-page print:border-0"
                    >
                        <div className="flex items-center justify-between text-[7pt] leading-none">
                            <span className="font-bold">{label.udd}</span>
                            <span>{formatDateTime(label.collected_at)}</span>
                        </div>
                        <img src={label.bag_barcode} alt="" className="h-[14mm] w-full object-fill" />
                        <div className="text-center font-mono text-[10pt] leading-none font-bold tracking-wider">{label.bag_number}</div>
                        <div className="flex items-end justify-between gap-1">
                            <img src={label.donation_barcode} alt="" className="h-[5mm] w-[38mm] object-fill" />
                            <div className="text-right text-[6pt] leading-tight">
                                <div className="font-mono">{label.donation_number}</div>
                                <div>{label.bag_type ?? ''}</div>
                            </div>
                        </div>
                    </div>
                ))}
            </div>
        </>
    );
}
