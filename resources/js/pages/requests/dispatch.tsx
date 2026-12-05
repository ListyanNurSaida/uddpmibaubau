import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatDate, formatDateTime } from '@/lib/format';
import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, Printer, Upload } from 'lucide-react';

interface Props {
    dispatch: {
        id: number;
        dispatch_number: string;
        dispatched_at: string;
        received_by_name: string;
        transport_note: string | null;
        dispatcher: string | null;
        hospital: string | null;
        request_id: number;
        request_number: string;
        patient: string | null;
        has_evidence: boolean;
        barcode: string;
    };
    items: Array<{
        component_number: string;
        component: string;
        blood_group: string;
        volume_ml: number | null;
        expires_at: string;
        compatibility: string | null;
    }>;
    udd: { name: string; address: string | null; phone: string | null };
    can: { upload: boolean };
}

/**
 * Dokumen serah terima kantong darah (A4). Ditandatangani petugas UDD dan
 * penerima, lalu hasil pindaiannya diunggah sebagai bukti.
 */
export default function DispatchDocument({ dispatch, items, udd, can }: Props) {
    const { setData, post, processing, errors, data } = useForm({ evidence: null as File | null });

    return (
        <>
            <Head title={`Serah Terima ${dispatch.dispatch_number}`} />
            <style>{`@page { size: A4; margin: 15mm; } @media print { body { background: #fff; } }`}</style>
            <div className="flex flex-wrap items-center gap-2 p-4 print:hidden">
                <Button variant="outline" asChild>
                    <Link href={route('requests.show', dispatch.request_id)}>
                        <ArrowLeft /> Kembali ke permintaan
                    </Link>
                </Button>
                <Button onClick={() => window.print()}>
                    <Printer /> Cetak
                </Button>
                {dispatch.has_evidence ? (
                    <a
                        href={route('dispatches.evidence.show', dispatch.id)}
                        className="text-primary text-sm underline"
                        target="_blank"
                        rel="noopener"
                    >
                        Lihat bukti bertanda tangan
                    </a>
                ) : (
                    can.upload && (
                        <form
                            className="flex items-center gap-2"
                            onSubmit={(event) => {
                                event.preventDefault();
                                post(route('dispatches.evidence.store', dispatch.id), { forceFormData: true });
                            }}
                        >
                            <Input
                                type="file"
                                accept=".pdf,image/png,image/jpeg"
                                className="w-64"
                                onChange={(e) => setData('evidence', e.target.files?.[0] ?? null)}
                                aria-label="Bukti serah terima"
                            />
                            <Button type="submit" variant="outline" disabled={processing || data.evidence === null}>
                                <Upload /> Unggah bukti
                            </Button>
                            <InputError message={errors.evidence} />
                        </form>
                    )
                )}
            </div>

            <article className="mx-auto max-w-[210mm] bg-white p-8 text-[10.5pt] text-black print:max-w-none print:p-0">
                <header className="flex items-start justify-between gap-4 border-b-2 border-black pb-3">
                    <div>
                        <p className="text-[13pt] font-bold">{udd.name}</p>
                        {udd.address && <p>{udd.address}</p>}
                        {udd.phone && <p>Telp. {udd.phone}</p>}
                    </div>
                    <div className="text-right">
                        <img src={dispatch.barcode} alt="" className="ml-auto h-10" />
                    </div>
                </header>

                <h1 className="my-4 text-center text-[13pt] font-bold tracking-wide uppercase">Berita Acara Serah Terima Darah</h1>

                <table className="mb-4 w-full">
                    <tbody>
                        {[
                            ['Nomor', dispatch.dispatch_number],
                            ['Tanggal/jam', formatDateTime(dispatch.dispatched_at)],
                            ['No. permintaan', dispatch.request_number],
                            ['Rumah sakit', dispatch.hospital ?? '—'],
                            ['Referensi pasien', dispatch.patient ?? '—'],
                        ].map(([label, value]) => (
                            <tr key={label}>
                                <td className="w-40 py-0.5 align-top">{label}</td>
                                <td className="py-0.5">: {value}</td>
                            </tr>
                        ))}
                    </tbody>
                </table>

                <table className="w-full border-collapse text-[9.5pt]">
                    <thead>
                        <tr className="bg-neutral-100">
                            {['No', 'No. Produk', 'Komponen', 'Gol.', 'Vol.', 'Kedaluwarsa', 'Kompatibilitas'].map((header) => (
                                <th key={header} className="border border-black px-2 py-1 text-left">
                                    {header}
                                </th>
                            ))}
                        </tr>
                    </thead>
                    <tbody>
                        {items.map((item, index) => (
                            <tr key={item.component_number}>
                                <td className="border border-black px-2 py-1">{index + 1}</td>
                                <td className="border border-black px-2 py-1 font-mono">{item.component_number}</td>
                                <td className="border border-black px-2 py-1">{item.component}</td>
                                <td className="border border-black px-2 py-1 font-bold">{item.blood_group}</td>
                                <td className="border border-black px-2 py-1">{item.volume_ml ? `${item.volume_ml} ml` : ''}</td>
                                <td className="border border-black px-2 py-1">{formatDate(item.expires_at)}</td>
                                <td className="border border-black px-2 py-1">{item.compatibility}</td>
                            </tr>
                        ))}
                    </tbody>
                </table>
                <p className="mt-1 text-[9pt]">Jumlah: {items.length} kantong.</p>
                {dispatch.transport_note && <p className="mt-2">Catatan pengiriman: {dispatch.transport_note}</p>}

                <p className="mt-4 text-[9pt]">
                    Penerima menyatakan telah menerima kantong di atas dalam keadaan baik dan bertanggung jawab atas penyimpanan serta penanganannya
                    sesuai SOP sampai digunakan. Status penggunaan dikonfirmasi rumah sakit kepada UDD.
                </p>

                <div className="mt-10 grid grid-cols-2 gap-8 text-center">
                    <div>
                        <p>Yang menyerahkan,</p>
                        <p>Petugas {udd.name}</p>
                        <div className="h-20" />
                        <p className="font-semibold underline">{dispatch.dispatcher ?? '................................'}</p>
                    </div>
                    <div>
                        <p>Yang menerima,</p>
                        <p>{dispatch.hospital}</p>
                        <div className="h-20" />
                        <p className="font-semibold underline">{dispatch.received_by_name}</p>
                    </div>
                </div>
            </article>
        </>
    );
}
