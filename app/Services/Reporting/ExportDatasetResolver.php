<?php

namespace App\Services\Reporting;

use App\Models\Activity;
use App\Models\Asset;
use App\Models\AuditLog;
use App\Models\BloodComponent;
use App\Models\BloodRequest;
use App\Models\Donation;
use App\Models\Donor;
use App\Models\Employee;
use App\Models\Hospital;
use App\Models\IncomingLetter;
use App\Models\LogisticStockLot;
use App\Models\OutgoingLetter;
use App\Models\Target;
use App\Services\Target\TargetMetricCalculator;
use App\Support\Format;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Penyedia dataset ekspor terpusat untuk antrean ekspor besar (job queue)
 * dan ekspor seragam lintas modul (Task 15, PRD 14).
 */
class ExportDatasetResolver
{
    public function __construct(protected TargetMetricCalculator $targetCalculator) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return array{title: string, headers: list<string>, rows: list<list<mixed>>, info_lines: list<string>}
     */
    public function resolve(string $module, array $filters = []): array
    {
        $from = ! empty($filters['from']) ? Carbon::parse((string) $filters['from'])->startOfDay() : null;
        $to = ! empty($filters['to']) ? Carbon::parse((string) $filters['to'])->endOfDay() : null;
        $info = $from && $to ? ['Periode: '.Format::date($from).' s.d. '.Format::date($to)] : [];

        return match ($module) {
            'employees' => $this->employees($filters, $info),
            'donors' => $this->donors($filters, $info),
            'donations' => $this->donations($from, $to, $info),
            'blood-components' => $this->bloodComponents($filters, $info),
            'blood-requests' => $this->bloodRequests($from, $to, $info),
            'distributions' => $this->distributions($from, $to, $info),
            'incoming-letters' => $this->incomingLetters($from, $to, $info),
            'outgoing-letters' => $this->outgoingLetters($from, $to, $info),
            'logistic-stock' => $this->logisticStock($info),
            'assets' => $this->assets($info),
            'targets' => $this->targets($info),
            'activities' => $this->activities($from, $to, $info),
            'hospitals' => $this->hospitals($info),
            'audit' => $this->audit($from, $to, $filters, $info),
            default => throw new InvalidArgumentException("Modul ekspor [{$module}] tidak dikenal."),
        };
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  list<string>  $info
     * @return array{title: string, headers: list<string>, rows: list<list<mixed>>, info_lines: list<string>}
     */
    protected function employees(array $filters, array $info): array
    {
        $rows = Employee::query()
            ->with(['workUnit:id,name', 'position:id,name', 'employmentStatus:id,name'])
            ->when(! empty($filters['work_unit_id']), fn ($q) => $q->where('work_unit_id', $filters['work_unit_id']))
            ->when(! empty($filters['position_id']), fn ($q) => $q->where('position_id', $filters['position_id']))
            ->when(($filters['status'] ?? null) === 'active', fn ($q) => $q->where('is_active', true))
            ->when(($filters['status'] ?? null) === 'inactive', fn ($q) => $q->where('is_active', false))
            ->orderBy('name')
            ->get()
            ->map(fn (Employee $e) => [
                $e->employee_number,
                $e->name,
                $e->workUnit?->name ?? '-',
                $e->position?->name ?? '-',
                $e->employmentStatus?->name ?? '-',
                $e->email ?? '-',
                $e->is_active ? 'Aktif' : 'Nonaktif',
            ])
            ->all();

        return [
            'title' => 'Data Pegawai UDD',
            'headers' => ['No. Pegawai', 'Nama', 'Unit Kerja', 'Jabatan', 'Status Pegawai', 'Email', 'Keaktifan'],
            'rows' => $rows,
            'info_lines' => $info,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  list<string>  $info
     * @return array{title: string, headers: list<string>, rows: list<list<mixed>>, info_lines: list<string>}
     */
    protected function donors(array $filters, array $info): array
    {
        $rows = Donor::query()
            ->whereNull('merged_into_id')
            ->when(! empty($filters['blood_group']), fn ($q) => $q->where('blood_group', $filters['blood_group']))
            ->orderBy('name')
            ->get()
            ->map(fn (Donor $d) => [
                $d->donor_number,
                $d->name,
                $d->gender,
                trim(($d->blood_group ?? '-').(config("stock.rh.{$d->rhesus}") ?? '')),
                config("donor.categories.{$d->default_category}", $d->default_category),
                config("donor.eligibility_statuses.{$d->eligibility_status}", $d->eligibility_status),
                $d->donation_count,
            ])
            ->all();

        return [
            'title' => 'Daftar Pendonor Terdaftar',
            'headers' => ['No. Donor', 'Nama', 'JK', 'Gol. Darah', 'Kategori', 'Kelayakan', 'Jumlah Donasi'],
            'rows' => $rows,
            'info_lines' => $info,
        ];
    }

    /**
     * @param  list<string>  $info
     * @return array{title: string, headers: list<string>, rows: list<list<mixed>>, info_lines: list<string>}
     */
    protected function donations(?Carbon $from, ?Carbon $to, array $info): array
    {
        $rows = Donation::query()
            ->with('donor:id,name,blood_group,rhesus')
            ->when($from && $to, fn ($q) => $q->whereBetween('started_at', [$from, $to]))
            ->orderByDesc('started_at')
            ->get()
            ->map(fn (Donation $d) => [
                $d->donation_number,
                $d->bag_number,
                $d->donor?->name ?? '-',
                trim(($d->donor?->blood_group ?? '-').(config("stock.rh.{$d->donor?->rhesus}") ?? '')),
                config("donor.categories.{$d->category}", $d->category),
                $d->volume_ml ?? 0,
                $d->started_at?->format('d/m/Y H:i') ?? '-',
                $d->status,
            ])
            ->all();

        return [
            'title' => 'Daftar Pengambilan Darah',
            'headers' => ['No. Donasi', 'No. Kantong', 'Pendonor', 'Gol. Darah', 'Kategori', 'Volume (ml)', 'Waktu', 'Status'],
            'rows' => $rows,
            'info_lines' => $info,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  list<string>  $info
     * @return array{title: string, headers: list<string>, rows: list<list<mixed>>, info_lines: list<string>}
     */
    protected function bloodComponents(array $filters, array $info): array
    {
        $rows = BloodComponent::query()
            ->with(['componentType:id,code,name', 'storageLocation:id,name'])
            ->when(! empty($filters['abo']), fn ($q) => $q->where('abo', $filters['abo']))
            ->when(! empty($filters['status']), fn ($q) => $q->where('status', $filters['status']))
            ->orderBy('expires_at')
            ->get()
            ->map(fn (BloodComponent $c) => [
                $c->component_number,
                $c->componentType?->code ?? '-',
                trim(($c->abo ?? '-').(config("stock.rh.{$c->rh}") ?? '')),
                $c->storageLocation?->name ?? '-',
                $c->produced_at?->format('d/m/Y') ?? '-',
                $c->expires_at?->format('d/m/Y') ?? '-',
                config("stock.component_statuses.{$c->status}", $c->status),
            ])
            ->all();

        return [
            'title' => 'Daftar Komponen & Stok Darah',
            'headers' => ['No. Produk', 'Komponen', 'Gol. Darah', 'Lokasi', 'Produksi', 'Kedaluwarsa', 'Status'],
            'rows' => $rows,
            'info_lines' => $info,
        ];
    }

    /**
     * @param  list<string>  $info
     * @return array{title: string, headers: list<string>, rows: list<list<mixed>>, info_lines: list<string>}
     */
    protected function bloodRequests(?Carbon $from, ?Carbon $to, array $info): array
    {
        $rows = BloodRequest::query()
            ->with('hospital:id,name')
            ->when($from && $to, fn ($q) => $q->whereBetween('created_at', [$from, $to]))
            ->orderByDesc('created_at')
            ->get()
            ->map(fn (BloodRequest $r) => [
                $r->request_number,
                $r->hospitalLabel(),
                $r->source,
                $r->urgency,
                $r->requester_name,
                $r->created_at?->format('d/m/Y H:i') ?? '-',
                config("stock.request_statuses.{$r->status}", $r->status),
            ])
            ->all();

        return [
            'title' => 'Daftar Permintaan Darah',
            'headers' => ['No. Permintaan', 'Rumah Sakit', 'Sumber', 'Urgensi', 'Pemohon', 'Tanggal', 'Status'],
            'rows' => $rows,
            'info_lines' => $info,
        ];
    }

    /**
     * @param  list<string>  $info
     * @return array{title: string, headers: list<string>, rows: list<list<mixed>>, info_lines: list<string>}
     */
    protected function distributions(?Carbon $from, ?Carbon $to, array $info): array
    {
        $rows = DB::table('blood_request_allocations as a')
            ->join('blood_dispatches as d', 'd.id', '=', 'a.dispatch_id')
            ->join('blood_requests as r', 'r.id', '=', 'a.blood_request_id')
            ->join('blood_components as c', 'c.id', '=', 'a.blood_component_id')
            ->join('reference_items as t', 't.id', '=', 'c.component_type_id')
            ->leftJoin('hospitals as h', 'h.id', '=', 'd.hospital_id')
            ->where('a.status', 'dispatched')
            ->when($from && $to, fn ($q) => $q->whereBetween('d.dispatched_at', [$from, $to]))
            ->orderByDesc('d.dispatched_at')
            ->get(['d.dispatched_at', 'd.dispatch_number', 'r.request_number', 'h.name as hospital', 'c.component_number', 't.code as component', 'c.abo', 'c.rh', 'a.hospital_status'])
            ->map(fn ($row) => [
                Carbon::parse($row->dispatched_at)->format('d/m/Y H:i'),
                $row->dispatch_number,
                $row->request_number,
                $row->hospital ?? '-',
                $row->component_number,
                $row->component,
                $row->abo.(config("stock.rh.{$row->rh}") ?? ''),
                config("stock.hospital_statuses.{$row->hospital_status}", $row->hospital_status ?? 'Belum dikonfirmasi'),
            ])
            ->all();

        return [
            'title' => 'Laporan Distribusi Darah',
            'headers' => ['Tanggal Kirim', 'No. Serah Terima', 'No. Permintaan', 'Rumah Sakit', 'No. Produk', 'Komponen', 'Gol. Darah', 'Status RS'],
            'rows' => $rows,
            'info_lines' => $info,
        ];
    }

    /**
     * @param  list<string>  $info
     * @return array{title: string, headers: list<string>, rows: list<list<mixed>>, info_lines: list<string>}
     */
    protected function incomingLetters(?Carbon $from, ?Carbon $to, array $info): array
    {
        $rows = IncomingLetter::query()
            ->with('category:id,name')
            ->when($from && $to, fn ($q) => $q->whereBetween('received_at', [$from->toDateString(), $to->toDateString()]))
            ->orderByDesc('received_at')
            ->get()
            ->map(fn (IncomingLetter $l) => [
                $l->agenda_number,
                $l->original_number ?? '-',
                $l->received_at?->format('d/m/Y') ?? '-',
                $l->sender,
                $l->subject,
                $l->category?->name ?? '-',
                $l->status,
            ])
            ->all();

        return [
            'title' => 'Register Surat Masuk',
            'headers' => ['No. Agenda', 'No. Asli', 'Tanggal Terima', 'Pengirim', 'Perihal', 'Kategori', 'Status'],
            'rows' => $rows,
            'info_lines' => $info,
        ];
    }

    /**
     * @param  list<string>  $info
     * @return array{title: string, headers: list<string>, rows: list<list<mixed>>, info_lines: list<string>}
     */
    protected function outgoingLetters(?Carbon $from, ?Carbon $to, array $info): array
    {
        $rows = OutgoingLetter::query()
            ->with('category:id,name')
            ->when($from && $to, fn ($q) => $q->whereBetween('created_at', [$from, $to]))
            ->orderByDesc('id')
            ->get()
            ->map(fn (OutgoingLetter $l) => [
                $l->letter_number ?? $l->draft_number,
                $l->recipient,
                $l->subject,
                $l->category?->name ?? '-',
                $l->issued_at?->format('d/m/Y') ?? '-',
                $l->status,
            ])
            ->all();

        return [
            'title' => 'Register Surat Keluar',
            'headers' => ['No. Surat / Draf', 'Tujuan', 'Perihal', 'Kategori', 'Tanggal Terbit', 'Status'],
            'rows' => $rows,
            'info_lines' => $info,
        ];
    }

    /**
     * @param  list<string>  $info
     * @return array{title: string, headers: list<string>, rows: list<list<mixed>>, info_lines: list<string>}
     */
    protected function logisticStock(array $info): array
    {
        $rows = LogisticStockLot::query()
            ->with(['item:id,code,name,min_stock', 'warehouse:id,name'])
            ->where('quantity', '>', 0)
            ->orderBy('logistic_item_id')
            ->get()
            ->map(fn (LogisticStockLot $lot) => [
                $lot->item?->code ?? '-',
                $lot->item?->name ?? '-',
                $lot->warehouse?->name ?? '-',
                $lot->batch_no ?: '-',
                $lot->expiry_date?->format('d/m/Y') ?? '-',
                (float) $lot->quantity,
                (float) ($lot->item?->min_stock ?? 0),
            ])
            ->all();

        return [
            'title' => 'Saldo Stok Logistik per Lot',
            'headers' => ['Kode Barang', 'Nama Barang', 'Gudang', 'Batch', 'Kedaluwarsa', 'Saldo', 'Stok Min'],
            'rows' => $rows,
            'info_lines' => $info,
        ];
    }

    /**
     * @param  list<string>  $info
     * @return array{title: string, headers: list<string>, rows: list<list<mixed>>, info_lines: list<string>}
     */
    protected function assets(array $info): array
    {
        $rows = Asset::query()
            ->with(['category:id,name', 'warehouse:id,name', 'workUnit:id,name'])
            ->orderBy('code')
            ->get()
            ->map(fn (Asset $a) => [
                $a->code,
                $a->name,
                $a->category?->name ?? '-',
                $a->warehouse?->name ?? $a->workUnit?->name ?? '-',
                $a->condition,
                $a->status,
            ])
            ->all();

        return [
            'title' => 'Register Aset UDD',
            'headers' => ['Kode Aset', 'Nama Aset', 'Kategori', 'Lokasi', 'Kondisi', 'Status'],
            'rows' => $rows,
            'info_lines' => $info,
        ];
    }

    /**
     * @param  list<string>  $info
     * @return array{title: string, headers: list<string>, rows: list<list<mixed>>, info_lines: list<string>}
     */
    protected function targets(array $info): array
    {
        $rows = Target::query()
            ->with(['period', 'scopeWorkUnit', 'scopeCategory'])
            ->orderByDesc('created_at')
            ->get()
            ->map(function (Target $t): array {
                $ev = $this->targetCalculator->evaluate($t);

                return [
                    $ev['period_name'],
                    $ev['metric_label'],
                    $ev['title'],
                    $ev['target_value'],
                    $ev['actual_value'],
                    $ev['achievement_pct'].'%',
                    $ev['status_label'],
                ];
            })
            ->all();

        return [
            'title' => 'Laporan Target & Pencapaian',
            'headers' => ['Periode', 'Indikator', 'Judul Target', 'Target', 'Realisasi', 'Capaian', 'Status'],
            'rows' => $rows,
            'info_lines' => $info,
        ];
    }

    /**
     * @param  list<string>  $info
     * @return array{title: string, headers: list<string>, rows: list<list<mixed>>, info_lines: list<string>}
     */
    protected function activities(?Carbon $from, ?Carbon $to, array $info): array
    {
        $rows = Activity::query()
            ->with(['category:id,name', 'responsibleEmployee:id,name'])
            ->when($from && $to, fn ($q) => $q->whereBetween('starts_at', [$from, $to]))
            ->orderByDesc('starts_at')
            ->get()
            ->map(fn (Activity $a) => [
                $a->code,
                $a->title,
                $a->category?->name ?? '-',
                $a->starts_at?->format('d/m/Y H:i') ?? '-',
                $a->location_name,
                $a->responsibleLabel(),
                $a->actual_bags ?? 0,
                config("targets.activity_statuses.{$a->status}", $a->status),
            ])
            ->all();

        return [
            'title' => 'Laporan Kegiatan & Realisasi',
            'headers' => ['Kode', 'Judul', 'Kategori', 'Tanggal', 'Lokasi', 'Penanggung Jawab', 'Realisasi Kantong', 'Status'],
            'rows' => $rows,
            'info_lines' => $info,
        ];
    }

    /**
     * @param  list<string>  $info
     * @return array{title: string, headers: list<string>, rows: list<list<mixed>>, info_lines: list<string>}
     */
    protected function hospitals(array $info): array
    {
        $rows = Hospital::query()
            ->orderBy('name')
            ->get()
            ->map(fn (Hospital $h) => [
                $h->code,
                $h->name,
                config("master-data.facility_types.{$h->facility_type}", $h->facility_type ?? '-'),
                $h->city ?? '-',
                $h->phone ?? '-',
                $h->is_active ? 'Aktif' : 'Nonaktif',
            ])
            ->all();

        return [
            'title' => 'Master Rumah Sakit & Faskes',
            'headers' => ['Kode', 'Nama Faskes', 'Jenis', 'Kota', 'Telepon', 'Status'],
            'rows' => $rows,
            'info_lines' => $info,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  list<string>  $info
     * @return array{title: string, headers: list<string>, rows: list<list<mixed>>, info_lines: list<string>}
     */
    protected function audit(?Carbon $from, ?Carbon $to, array $filters, array $info): array
    {
        $rows = AuditLog::query()
            ->with('user:id,name')
            ->when($from && $to, fn ($q) => $q->whereBetween('created_at', [$from, $to]))
            ->when(! empty($filters['event']), fn ($q) => $q->where('event', 'like', '%'.addcslashes((string) $filters['event'], '%_\\').'%'))
            ->orderByDesc('id')
            ->limit(2000)
            ->get()
            ->map(fn (AuditLog $log) => [
                $log->created_at?->format('d/m/Y H:i:s') ?? '-',
                $log->event,
                $log->user?->name ?? 'Sistem',
                $log->auditable_type ? class_basename($log->auditable_type).'#'.$log->auditable_id : '-',
                $log->reason ?? '-',
                $log->ip_address ?? '-',
            ])
            ->all();

        return [
            'title' => 'Log Audit Sistem',
            'headers' => ['Waktu', 'Event', 'Pengguna', 'Subjek', 'Alasan', 'IP'],
            'rows' => $rows,
            'info_lines' => $info,
        ];
    }
}
