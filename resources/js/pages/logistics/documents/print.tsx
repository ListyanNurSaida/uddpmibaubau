import { type DocumentLine, type DocumentRow, lotLabel, type Movement, qty } from '@/components/logistics/logistics-ui';
import { Button } from '@/components/ui/button';
import { formatCurrency, formatDate, formatDateTime } from '@/lib/format';
import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, Printer } from 'lucide-react';

type Detail = DocumentRow & {
    type_label_long: string;
    reference_number: string | null;
    invoice_number: string | null;
    reason_label: string | null;
    needed_by: string | null;
    notes: string | null;
    approver: string | null;
    approved_at: string | null;
    poster: string | null;
    posted_at: string | null;
    recipient_name: string | null;
    received_at: string | null;
    cancel_reason: string | null;
    parent: { number: string; type_label: string } | null;
};

interface Props {
    document: Detail;
    lines: DocumentLine[];
    movements: Movement[];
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

const titles: Record<string, string> = {
    purchase_request: 'Permintaan Pengadaan Barang',
    purchase_order: 'Pesanan Pembelian (Purchase Order)',
    goods_receipt: 'Bukti Penerimaan Barang',
    issue_request: 'Bukti Pengeluaran & Serah Terima Barang',
    transfer: 'Bukti Mutasi Barang Antar-Gudang',
    vendor_return: 'Bukti Retur Barang ke Vendor',
    unit_return: 'Bukti Penerimaan Retur dari Unit',
    writeoff: 'Berita Acara Barang Rusak/Hilang/Kedaluwarsa',
    opname: 'Berita Acara Stock Opname',
};

const signatures: Record<string, string[]> = {
    purchase_request: ['Pemohon', 'Menyetujui'],
    purchase_order: ['Dibuat oleh', 'Vendor'],
    goods_receipt: ['Pengirim/vendor', 'Petugas penerima', 'Pemeriksa'],
    issue_request: ['Petugas gudang', 'Penerima', 'Menyetujui'],
    transfer: ['Gudang asal', 'Gudang tujuan'],
    vendor_return: ['Petugas gudang', 'Vendor'],
    unit_return: ['Unit pengembali', 'Petugas gudang'],
    writeoff: ['Petugas gudang', 'Mengesahkan'],
    opname: ['Petugas penghitung', 'Saksi', 'Mengesahkan'],
};

export default function DocumentPrint({ document, lines, movements, udd }: Props) {
    const type = document.type;
    const usesMovements = movements.length > 0 && ['issue_request', 'transfer', 'vendor_return', 'writeoff'].includes(type);
    const priced = ['purchase_request', 'purchase_order'].includes(type);
    const draft = ['draft', 'submitted', 'inspection', 'counting'].includes(document.status);
    const voided = ['cancelled', 'reversed', 'rejected'].includes(document.status);

    return (
        <>
            <Head title={`Cetak ${document.number}`} />
            <style>{`@page { size: A4; margin: 15mm 15mm 15mm 20mm; } @media print { body { background: #fff; } }`}</style>
            <div className="flex flex-wrap items-center gap-2 p-4 print:hidden">
                <Button variant="outline" asChild>
                    <Link href={route('logistics.documents.show', document.id)}>
                        <ArrowLeft /> Kembali
                    </Link>
                </Button>
                <Button onClick={() => window.print()}>
                    <Printer /> Cetak / simpan PDF
                </Button>
            </div>

            <article className="relative mx-auto max-w-[210mm] bg-white p-10 text-[10.5pt] leading-snug text-black print:max-w-none print:p-0">
                {(draft || voided) && (
                    <div className="pointer-events-none absolute inset-0 flex items-center justify-center" aria-hidden="true">
                        <span className="-rotate-30 text-[72pt] font-bold text-black/10">{voided ? 'BATAL' : 'BELUM FINAL'}</span>
                    </div>
                )}

                {udd.letterhead_url ? (
                    <img src={udd.letterhead_url} alt={`Kop ${udd.name}`} className="mb-4 w-full" />
                ) : (
                    <header className="mb-4 flex items-center gap-4 border-b-[3px] border-double border-black pb-3">
                        {udd.logo_url && <img src={udd.logo_url} alt="" className="size-16 object-contain" />}
                        <div className="flex-1 text-center">
                            <p className="text-[10pt] font-semibold uppercase">Palang Merah Indonesia</p>
                            <p className="text-[14pt] font-bold uppercase">{udd.name}</p>
                            <p className="text-[9pt]">{[udd.address, udd.city, udd.province].filter(Boolean).join(', ')}</p>
                            <p className="text-[9pt]">{[udd.phone && `Telp. ${udd.phone}`, udd.email, udd.website].filter(Boolean).join(' · ')}</p>
                        </div>
                    </header>
                )}

                <h1 className="mb-1 text-center text-[13pt] font-bold uppercase">{titles[type]}</h1>
                <p className="mb-4 text-center font-mono">Nomor: {document.number}</p>

                <table className="mb-4 w-full">
                    <tbody>
                        <Meta label="Tanggal" value={formatDate(document.document_date)} />
                        <Meta
                            label="Status"
                            value={document.status_label + (document.receipt_result_label ? ` — ${document.receipt_result_label}` : '')}
                        />
                        {document.vendor && <Meta label="Vendor" value={document.vendor} />}
                        {document.warehouse && <Meta label={type === 'transfer' ? 'Gudang asal' : 'Gudang'} value={document.warehouse} />}
                        {document.target_warehouse && <Meta label="Gudang tujuan" value={document.target_warehouse} />}
                        {document.work_unit && <Meta label="Unit" value={document.work_unit} />}
                        {document.requester && <Meta label="Pemohon" value={document.requester} />}
                        {document.reference_number && <Meta label="No. surat jalan/referensi" value={document.reference_number} />}
                        {document.invoice_number && <Meta label="No. faktur" value={document.invoice_number} />}
                        {document.reason_label && <Meta label="Jenis kejadian" value={document.reason_label} />}
                        {document.parent && <Meta label="Dasar" value={`${document.parent.type_label} ${document.parent.number}`} />}
                        {document.purpose && <Meta label="Keperluan/keterangan" value={document.purpose} />}
                        {document.emergency && (
                            <Meta
                                label="Pengeluaran darurat"
                                value={
                                    document.approved_at ? `Disahkan ${document.approver}, ${formatDateTime(document.approved_at)}` : 'Belum disahkan'
                                }
                            />
                        )}
                    </tbody>
                </table>

                <table className="w-full border-collapse text-[9.5pt]">
                    <thead>
                        <tr>
                            <Th>No</Th>
                            <Th>Kode</Th>
                            <Th>Nama barang</Th>
                            <Th>Batch / ED / SN</Th>
                            {type === 'opname' ? (
                                <>
                                    <Th right>Sistem</Th>
                                    <Th right>Fisik</Th>
                                    <Th right>Selisih</Th>
                                </>
                            ) : type === 'goods_receipt' ? (
                                <>
                                    <Th right>Datang</Th>
                                    <Th right>Diterima</Th>
                                    <Th right>Ditolak</Th>
                                </>
                            ) : (
                                <Th right>Jumlah</Th>
                            )}
                            <Th>Satuan</Th>
                            {priced && <Th right>Harga</Th>}
                            {priced && <Th right>Subtotal</Th>}
                            <Th>Keterangan</Th>
                        </tr>
                    </thead>
                    <tbody>
                        {usesMovements
                            ? movements
                                  .filter((movement) => type !== 'transfer' || movement.quantity < 0)
                                  .map((movement, index) => (
                                      <tr key={movement.id}>
                                          <Td>{index + 1}</Td>
                                          <Td>{movement.item_code}</Td>
                                          <Td>{movement.item_name}</Td>
                                          <Td>{movement.lot}</Td>
                                          <Td right>{qty(Math.abs(movement.quantity))}</Td>
                                          <Td>{movement.unit}</Td>
                                          <Td>{movement.note}</Td>
                                      </tr>
                                  ))
                            : lines.map((line, index) => (
                                  <tr key={line.id}>
                                      <Td>{index + 1}</Td>
                                      <Td>{line.item_code}</Td>
                                      <Td>{line.item_name}</Td>
                                      <Td>{lotLabel(line) || '—'}</Td>
                                      {type === 'opname' ? (
                                          <>
                                              <Td right>{qty(line.system_quantity)}</Td>
                                              <Td right>{qty(line.accepted_quantity)}</Td>
                                              <Td right>
                                                  {qty(line.accepted_quantity === null ? null : line.accepted_quantity - (line.system_quantity ?? 0))}
                                              </Td>
                                          </>
                                      ) : type === 'goods_receipt' ? (
                                          <>
                                              <Td right>{qty(line.quantity)}</Td>
                                              <Td right>{qty(line.accepted_quantity)}</Td>
                                              <Td right>{qty(line.rejected_quantity)}</Td>
                                          </>
                                      ) : (
                                          <Td right>
                                              {qty(
                                                  type === 'issue_request'
                                                      ? (line.accepted_quantity ?? line.approved_quantity ?? line.quantity)
                                                      : line.quantity,
                                              )}
                                          </Td>
                                      )}
                                      <Td>{line.unit}</Td>
                                      {priced && <Td right>{line.unit_price === null ? '—' : formatCurrency(line.unit_price)}</Td>}
                                      {priced && <Td right>{line.line_total === null ? '—' : formatCurrency(line.line_total)}</Td>}
                                      <Td>{[line.condition_label, line.reject_reason, line.note].filter(Boolean).join('; ')}</Td>
                                  </tr>
                              ))}
                    </tbody>
                    {priced && document.total_amount && (
                        <tfoot>
                            <tr>
                                <td colSpan={7} className="border border-black px-1.5 py-1 text-right font-semibold">
                                    Total
                                </td>
                                <td className="border border-black px-1.5 py-1 text-right font-semibold">
                                    {formatCurrency(Number(document.total_amount))}
                                </td>
                                <td className="border border-black" />
                            </tr>
                        </tfoot>
                    )}
                </table>

                {document.notes && <p className="mt-3">Catatan: {document.notes}</p>}

                <div className="mt-10 grid gap-6" style={{ gridTemplateColumns: `repeat(${signatures[type].length}, minmax(0, 1fr))` }}>
                    {signatures[type].map((label) => (
                        <div key={label} className="text-center">
                            <p>{label},</p>
                            <div className="h-20" />
                            <p>(..............................)</p>
                        </div>
                    ))}
                </div>
                <p className="mt-8 text-[8pt] text-black/60">
                    Dicetak dari SIMUDD {formatDateTime(new Date())}. Dokumen sah setelah ditandatangani para pihak.
                </p>
            </article>
        </>
    );
}

function Meta({ label, value }: { label: string; value: string }) {
    return (
        <tr>
            <td className="w-48 py-0.5 align-top">{label}</td>
            <td className="py-0.5 align-top">: {value}</td>
        </tr>
    );
}

function Th({ children, right }: { children: React.ReactNode; right?: boolean }) {
    return <th className={`border border-black px-1.5 py-1 font-semibold ${right ? 'text-right' : 'text-left'}`}>{children}</th>;
}

function Td({ children, right }: { children?: React.ReactNode; right?: boolean }) {
    return <td className={`border border-black px-1.5 py-1 align-top ${right ? 'text-right font-mono' : ''}`}>{children}</td>;
}
