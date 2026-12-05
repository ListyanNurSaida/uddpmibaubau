import { Button } from '@/components/ui/button';
import { formatDate } from '@/lib/format';
import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, Printer } from 'lucide-react';
import { useState } from 'react';

type Content = {
    subject: string;
    recipient: string;
    recipient_address: string | null;
    basis: string | null;
    body: string;
    attachment_note: string | null;
    carbon_copy: string | null;
    category: string | null;
    signatory: { name: string; position_title: string; identity_number: string | null } | null;
};

interface Props {
    letter: {
        id: number;
        number: string | null;
        status: string;
        draft: boolean;
        cancelled: boolean;
        letter_date: string | null;
        content: Content;
        signature_url: string | null;
        signature_size: 'small' | 'medium' | 'large';
        confidentiality_label: string;
        parent_number: string | null;
    };
    udd: {
        name: string;
        address: string | null;
        city: string | null;
        province: string | null;
        phone: string | null;
        email: string | null;
        website: string | null;
        logo_url: string | null;
        letterhead_url: string | null;
    };
}

const SIGNATURE_PRESETS: Array<{ key: 'small' | 'medium' | 'large'; label: string; px: number }> = [
    { key: 'small', label: 'Kecil', px: 72 },
    { key: 'medium', label: 'Sedang', px: 105 },
    { key: 'large', label: 'Besar', px: 145 },
];

const SIGNATURE_HEIGHT_BY_KEY: Record<'small' | 'medium' | 'large', number> = {
    small: 72,
    medium: 105,
    large: 145,
};

/**
 * Tata letak surat A4 dengan kop. Menampilkan tanda tangan digital per surat bila
 * dibubuhkan saat persetujuan, atau ruang tanda tangan basah bila kosong.
 */
export default function LetterPrint({ letter, udd }: Props) {
    const content = letter.content;
    const paragraphs = content.body.split(/\n{2,}/);
    const storageKey = `letter:${letter.id}:sig-height`;
    const [sigHeight, setSigHeight] = useState<number>(() => {
        try {
            const saved = window.localStorage.getItem(storageKey);
            const parsed = saved ? Number(saved) : NaN;
            if (Number.isFinite(parsed) && parsed >= 48 && parsed <= 240) {
                return parsed;
            }
        } catch {
            // Abaikan bila localStorage dibatasi browser.
        }

        return SIGNATURE_HEIGHT_BY_KEY[letter.signature_size] ?? SIGNATURE_HEIGHT_BY_KEY.medium;
    });

    const updateSigHeight = (next: number) => {
        setSigHeight(next);
        try {
            window.localStorage.setItem(storageKey, String(next));
        } catch {
            // Abaikan error storage.
        }
    };

    return (
        <>
            <Head title={letter.number ?? `Draf surat #${letter.id}`} />
            <style>{`@page { size: A4; margin: 20mm 20mm 20mm 25mm; } @media print { body { background: #fff; } }`}</style>
            <div className="flex flex-wrap items-center gap-3 border-b bg-white px-4 py-3 print:hidden">
                <Button variant="outline" asChild>
                    <Link href={route('letters.outgoing.show', letter.id)}>
                        <ArrowLeft /> Kembali
                    </Link>
                </Button>
                <Button onClick={() => window.print()}>
                    <Printer /> Cetak / simpan PDF
                </Button>
                {letter.signature_url && (
                    <div className="flex flex-wrap items-center gap-2 rounded-lg border bg-slate-50 px-3 py-1.5 text-xs">
                        <span className="font-medium text-slate-700">Ukuran TTD:</span>
                        <div className="flex items-center gap-1">
                            {SIGNATURE_PRESETS.map((preset) => (
                                <button
                                    key={preset.key}
                                    type="button"
                                    onClick={() => updateSigHeight(preset.px)}
                                    className={`rounded border px-2 py-0.5 transition ${
                                        sigHeight === preset.px
                                            ? 'border-primary bg-primary text-primary-foreground font-medium'
                                            : 'border-slate-300 bg-white text-slate-700 hover:bg-slate-100'
                                    }`}
                                >
                                    {preset.label}
                                </button>
                            ))}
                        </div>
                        <input
                            type="range"
                            min={48}
                            max={240}
                            step={4}
                            value={sigHeight}
                            aria-label="Ukuran tanda tangan"
                            onChange={(e) => updateSigHeight(Number(e.target.value))}
                            className="accent-primary h-1.5 w-28 cursor-pointer"
                        />
                        <span className="w-12 text-right font-mono text-slate-600 tabular-nums">{sigHeight}px</span>
                    </div>
                )}
                {letter.draft && <span className="text-sm text-amber-700">Pratinjau draf — belum bernomor dan belum sah.</span>}
            </div>

            <article className="relative mx-auto max-w-[210mm] bg-white p-10 font-serif text-[12pt] leading-relaxed text-black print:max-w-none print:p-0">
                {(letter.draft || letter.cancelled) && (
                    <div className="pointer-events-none absolute inset-0 flex items-center justify-center" aria-hidden="true">
                        <span className="-rotate-30 text-[90pt] font-bold text-black/10">{letter.cancelled ? 'BATAL' : 'DRAF'}</span>
                    </div>
                )}

                {udd.letterhead_url ? (
                    <img src={udd.letterhead_url} alt={`Kop ${udd.name}`} className="mb-4 w-full" />
                ) : (
                    <header className="mb-5 flex items-center gap-4 border-b-[3px] border-double border-black pb-3">
                        {udd.logo_url && <img src={udd.logo_url} alt="" className="size-20 object-contain" />}
                        <div className="flex-1 text-center font-sans">
                            <p className="text-[11pt] font-semibold uppercase">Palang Merah Indonesia</p>
                            <p className="text-[15pt] font-bold uppercase">{udd.name}</p>
                            <p className="text-[9.5pt]">{[udd.address, udd.city, udd.province].filter(Boolean).join(', ')}</p>
                            <p className="text-[9.5pt]">{[udd.phone && `Telp. ${udd.phone}`, udd.email, udd.website].filter(Boolean).join(' · ')}</p>
                        </div>
                    </header>
                )}

                <div className="mb-4 flex justify-between gap-6">
                    <table className="text-[12pt]">
                        <tbody>
                            <tr>
                                <td className="w-24 align-top">Nomor</td>
                                <td className="align-top">: {letter.number ?? '…………………'}</td>
                            </tr>
                            <tr>
                                <td className="align-top">Sifat</td>
                                <td className="align-top">: {letter.confidentiality_label}</td>
                            </tr>
                            <tr>
                                <td className="align-top">Lampiran</td>
                                <td className="align-top">: {content.attachment_note || '-'}</td>
                            </tr>
                            <tr>
                                <td className="align-top">Perihal</td>
                                <td className="align-top font-semibold">: {content.subject}</td>
                            </tr>
                        </tbody>
                    </table>
                    <p className="shrink-0 text-right">
                        {udd.city ?? ''}, {letter.letter_date ? formatDate(letter.letter_date) : '……………'}
                    </p>
                </div>

                {letter.parent_number && <p className="mb-3 text-[11pt] italic">Ralat atas surat nomor {letter.parent_number}.</p>}

                <div className="mb-5">
                    <p>Kepada</p>
                    <p className="whitespace-pre-line">{content.recipient}</p>
                    {content.recipient_address && <p className="whitespace-pre-line">{content.recipient_address}</p>}
                    <p>di tempat</p>
                </div>

                {content.basis && (
                    <div className="mb-4 flex gap-3">
                        <span className="shrink-0">Dasar :</span>
                        <p className="whitespace-pre-line">{content.basis}</p>
                    </div>
                )}

                <div className="grid gap-3 text-justify">
                    {paragraphs.map((paragraph, index) => (
                        <p key={index} className="whitespace-pre-line">
                            {paragraph}
                        </p>
                    ))}
                </div>

                <div className="mt-10 ml-auto w-72 text-center">
                    <p>{content.signatory?.position_title ?? 'Penandatangan'},</p>
                    <div className="my-2 flex min-h-24 items-center justify-center">
                        {letter.signature_url && (
                            <img
                                src={letter.signature_url}
                                alt={`Tanda tangan ${content.signatory?.name ?? ''}`}
                                style={{ height: `${sigHeight}px` }}
                                className="mx-auto w-full object-contain"
                            />
                        )}
                    </div>
                    <p className="font-semibold underline">{content.signatory?.name ?? '………………………'}</p>
                    {content.signatory?.identity_number && <p className="text-[11pt]">NIP/NIK. {content.signatory.identity_number}</p>}
                </div>

                {content.carbon_copy && (
                    <div className="mt-8 text-[11pt]">
                        <p>Tembusan:</p>
                        <ol className="list-decimal pl-6">
                            {content.carbon_copy
                                .split(/\n/)
                                .filter((line) => line.trim() !== '')
                                .map((line, index) => (
                                    <li key={index}>{line.replace(/^\d+[.)]\s*/, '')}</li>
                                ))}
                        </ol>
                    </div>
                )}
            </article>
        </>
    );
}
